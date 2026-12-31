<?php
/**
 * Dates shown to the shopper.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Application;

use BatchTempo\Free\Domain\Cycle;
use BatchTempo\Free\Domain\Schedule;

/**
 * The cart and the order take their dates from here, so they always agree.
 */
final class Promise {

	/**
	 * Dates of a line. By default, those of its own batch.
	 *
	 * @param Cycle   $cycle  Batch dates of the line.
	 * @param Cycle[] $cycles Batch dates of every line in the cart or order.
	 * @return array{dispatch_date:string,delivery_date:?string}
	 */
	public static function dates( Cycle $cycle, array $cycles ): array {
		$own = array(
			'dispatch_date' => $cycle->dispatch_date,
			'delivery_date' => $cycle->delivery_date,
		);
		/**
		 * Filters the dates promised for a line. They must not be earlier than those of its batch.
		 *
		 * @since 1.1.0
		 *
		 * @param array<string,string|null> $dates  dispatch_date and delivery_date, Y-m-d.
		 * @param Cycle                     $cycle  Batch dates of the line.
		 * @param list<Cycle>               $cycles Batch dates of every line.
		 */
		$dates = apply_filters( 'batchtempo_promised_dates', $own, $cycle, $cycles );
		if ( ! is_array( $dates ) || ! Schedule::parse_date( $dates['dispatch_date'] ?? null ) || $dates['dispatch_date'] < $cycle->dispatch_date ) {
			return $own;
		}
		return array(
			'dispatch_date' => $dates['dispatch_date'],
			'delivery_date' => Schedule::parse_date( $dates['delivery_date'] ?? null ) ? $dates['delivery_date'] : null,
		);
	}
}
