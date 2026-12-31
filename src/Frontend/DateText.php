<?php
/**
 * Date wording.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Frontend;

use BatchTempo\Free\Domain\Schedule;
use BatchTempo\Free\Infrastructure\Settings;

/**
 * Turns dates into text. A dispatch date is never presented as a delivery date.
 */
final class DateText {

	/**
	 * Formats a civil date in the site language.
	 *
	 * @param string|null $date Y-m-d.
	 */
	public static function date( ?string $date ): string {
		$parsed = Schedule::parse_date( $date );
		if ( ! $parsed ) {
			return '';
		}
		/* translators: PHP date format for a planned date, for example "Friday, January 8, 2027". */
		return (string) wp_date( _x( 'l, F j, Y', 'planned date format', 'batchtempo' ), $parsed->getTimestamp(), new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * Formats an instant in a timezone.
	 *
	 * @param \DateTimeImmutable $instant  Instant.
	 * @param string             $timezone Timezone.
	 */
	public static function instant( \DateTimeImmutable $instant, string $timezone ): string {
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $instant->getTimestamp(), new \DateTimeZone( $timezone ) );
	}

	/**
	 * Short label for a line.
	 *
	 * @param string|null $delivery Delivery date, if stated.
	 */
	public static function label( ?string $delivery ): string {
		return $delivery ? __( 'Planned delivery', 'batchtempo' ) : __( 'Planned dispatch', 'batchtempo' );
	}

	/**
	 * Date shown to the shopper: delivery if the merchant states one, otherwise dispatch.
	 *
	 * @param string      $dispatch Dispatch date.
	 * @param string|null $delivery Delivery date.
	 */
	public static function value( string $dispatch, ?string $delivery ): string {
		return self::date( $delivery ?? $dispatch );
	}

	/**
	 * Full sentence for the product page.
	 *
	 * @param string      $dispatch Dispatch date.
	 * @param string|null $delivery Delivery date.
	 */
	public static function sentence( string $dispatch, ?string $delivery ): string {
		$settings = Settings::all();
		$custom   = $delivery ? $settings['delivery_text'] : $settings['dispatch_text'];
		if ( '' === $custom || ! str_contains( $custom, '{date}' ) ) {
			$custom = $delivery
				/* translators: {date} is replaced with a date. Keep it unchanged. */
				? __( 'Next planned delivery: {date}', 'batchtempo' )
				/* translators: {date} is replaced with a date. Keep it unchanged. */
				: __( 'Next planned dispatch: {date}', 'batchtempo' );
		}
		return str_replace( '{date}', self::value( $dispatch, $delivery ), $custom );
	}
}
