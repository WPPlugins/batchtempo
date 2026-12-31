<?php
/**
 * Scheduled maintenance.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Infrastructure;

use BatchTempo\Free\Application\BatchAssignmentService;
use BatchTempo\Free\Application\BatchPlanner;
use BatchTempo\Free\Application\BatchTransitionService;
use BatchTempo\Free\Domain\BatchStatus;

/**
 * Hourly job. Nothing depends on it running on time: the cutoff is always checked against the clock.
 */
final class Maintenance {

	public const HOOK   = 'batchtempo_maintenance';
	public const GROUP  = 'batchtempo';
	public const CURSOR = 'batchtempo_repair_cursor';

	/**
	 * Constructor.
	 *
	 * @param CalendarRepository     $calendars   Calendars.
	 * @param BatchRepository        $batches     Batches.
	 * @param BatchPlanner           $planner     Planner.
	 * @param BatchTransitionService $transitions Transitions.
	 * @param BatchAssignmentService $service     Assignments.
	 * @param EventLog               $events      Audit log.
	 * @param Clock                  $clock       Clock.
	 */
	public function __construct(
		private readonly CalendarRepository $calendars,
		private readonly BatchRepository $batches,
		private readonly BatchPlanner $planner,
		private readonly BatchTransitionService $transitions,
		private readonly BatchAssignmentService $service,
		private readonly EventLog $events,
		private readonly Clock $clock
	) {}

	/** Adds the hooks. */
	public function register(): void {
		add_action( self::HOOK, array( $this, 'run' ) );
		add_action(
			'action_scheduler_init',
			static function (): void {
				if ( is_admin() && ! as_has_scheduled_action( self::HOOK, array(), self::GROUP ) ) {
					as_schedule_recurring_action( time() + MINUTE_IN_SECONDS, HOUR_IN_SECONDS, self::HOOK, array(), self::GROUP, true );
				}
			}
		);
	}

	/** Runs every step. Safe to run twice. */
	public function run(): void {
		$now = $this->clock->now();
		$this->close_past_cutoff( $now );
		foreach ( $this->calendars->all() as $calendar ) {
			$next    = $calendar->enabled ? $this->planner->current( $calendar, $now ) : null;
			$current = $next ? $this->batches->find_by_cycle( $calendar->id, $next->key() ) : null;
			if ( $current && BatchStatus::Planned === $current->status ) {
				$this->transitions->transition( $current->id, BatchStatus::Open, $now, true );
			}
		}
		$this->repair();
		$this->events->prune( Settings::all()['event_retention_days'] );
	}

	/**
	 * Closes batches whose cutoff has passed. Also runs when the batch list opens, so it never shows a stale status.
	 *
	 * @param \DateTimeImmutable $now Instant.
	 */
	public function close_past_cutoff( \DateTimeImmutable $now ): void {
		foreach ( $this->batches->past_cutoff( $now ) as $batch ) {
			$this->transitions->transition( $batch->id, BatchStatus::Closed, $now, true );
		}
	}

	/** Checks recently changed orders for missing index rows, 50 per run. */
	private function repair(): void {
		$page   = max( 1, (int) get_option( self::CURSOR, 1 ) );
		$orders = wc_get_orders(
			array(
				'type'          => 'shop_order',
				'limit'         => 50,
				'paged'         => $page,
				'orderby'       => 'ID',
				'order'         => 'ASC',
				'date_modified' => '>' . ( time() - 3 * DAY_IN_SECONDS ),
			)
		);
		foreach ( $orders as $order ) {
			if ( $order instanceof \WC_Order ) {
				$this->service->repair_order( $order );
				$this->service->sync_order( $order );
			}
		}
		update_option( self::CURSOR, count( $orders ) < 50 ? 1 : $page + 1, false );
	}
}
