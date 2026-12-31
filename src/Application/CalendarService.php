<?php
/**
 * Calendar changes.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Application;

use BatchTempo\Free\Domain\Schedule;
use BatchTempo\Free\Infrastructure\Calendar;
use BatchTempo\Free\Infrastructure\CalendarRepository;
use BatchTempo\Free\Infrastructure\EventLog;
use BatchTempo\Free\Infrastructure\OrderLifecycleSubscriber;

/**
 * Validates and saves calendars. Used by the admin page and the REST API.
 */
final class CalendarService {

	/**
	 * Constructor.
	 *
	 * @param CalendarRepository $calendars Calendars.
	 * @param BatchPlanner       $planner   Planner.
	 * @param EventLog           $events    Audit log.
	 */
	public function __construct(
		private readonly CalendarRepository $calendars,
		private readonly BatchPlanner $planner,
		private readonly EventLog $events
	) {}

	/**
	 * Saves the calendar. It always uses the store timezone. Existing orders keep their dates.
	 *
	 * @param array<string,mixed> $raw     Schedule fields.
	 * @param bool                $enabled Whether it assigns new orders.
	 * @param Calendar|null       $current Calendar to change. By default, the store-wide one.
	 * @param string|null         $name    Name of an additional calendar. With no $current, a new one is created.
	 * @return Calendar|\WP_Error Error data lists messages by field.
	 */
	public function save( array $raw, bool $enabled, ?Calendar $current = null, ?string $name = null ): Calendar|\WP_Error {
		$raw['timezone'] = wp_timezone_string();
		$errors          = Schedule::validate( $raw );
		if ( $errors ) {
			return new \WP_Error(
				'batchtempo_invalid_calendar',
				__( 'The calendar was not saved. Check the marked fields.', 'batchtempo' ),
				array(
					'status' => 400,
					'fields' => array_map( array( $this, 'message' ), $errors ),
				)
			);
		}
		$previous = $current ?? ( null === $name ? $this->calendars->base() : null );
		if ( null !== $name && ! $this->calendars->base() ) {
			return new \WP_Error(
				'batchtempo_no_base_calendar',
				__( 'Save the general calendar first.', 'batchtempo' ),
				array(
					'status' => 409,
					'fields' => array(),
				)
			);
		}
		$calendar = $this->calendars->save( $previous, Schedule::from_array( $raw ), $name ?? $previous->name ?? 'Base', $enabled );
		if ( $enabled && ! get_option( OrderLifecycleSubscriber::ACTIVE_SINCE ) ) {
			update_option( OrderLifecycleSubscriber::ACTIVE_SINCE, time(), false );
		}
		$this->planner->flush();
		$this->events->add(
			'calendar_saved',
			array(
				'calendar' => $calendar->id,
				'revision' => array( $previous?->revision, $calendar->revision ),
				'enabled'  => array( $previous?->enabled, $enabled ),
				'schedule' => $calendar->schedule->to_array(),
			)
		);
		return $calendar;
	}

	/**
	 * Message for an error code.
	 *
	 * @param string $code Code from Schedule::validate().
	 */
	private function message( string $code ): string {
		return match ( $code ) {
			'invalid_date' => __( 'Enter a valid date.', 'batchtempo' ),
			'anchor_weekday_mismatch' => __( 'The first cutoff date must fall on the cutoff day you chose.', 'batchtempo' ),
			'invalid_interval' => __( 'Choose every week or every two weeks.', 'batchtempo' ),
			'invalid_weekday' => __( 'Choose a day of the week.', 'batchtempo' ),
			'invalid_time' => __( 'Enter a time between 00:00 and 23:59.', 'batchtempo' ),
			'invalid_lead' => __( 'Enter a whole number of days from 0 to 365.', 'batchtempo' ),
			'invalid_timezone' => __( 'The store timezone is not valid. Check it in Settings > General.', 'batchtempo' ),
			default => __( 'Enter a whole number of days from 0 to 90.', 'batchtempo' ),
		};
	}
}
