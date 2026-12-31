<?php
/**
 * Decides which products use batches, and with which calendar.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Application;

use BatchTempo\Free\Infrastructure\Calendar;
use BatchTempo\Free\Infrastructure\CalendarRepository;

/**
 * Product eligibility.
 */
final class EligibilityResolver {

	public const EXCLUDED_META = '_batchtempo_excluded';

	/**
	 * Constructor.
	 *
	 * @param CalendarRepository $calendars Calendars.
	 */
	public function __construct( private readonly CalendarRepository $calendars ) {}

	/**
	 * Calendar that applies to a product, or null when it does not use batches.
	 *
	 * @param \WC_Product $product Product or variation.
	 */
	public function calendar_for( \WC_Product $product ): ?Calendar {
		if ( ! $this->is_eligible( $product ) ) {
			return null;
		}
		$base = $this->calendars->base();
		/**
		 * Filters the ID of the calendar used for a product.
		 *
		 * @since 0.1.0
		 *
		 * @param int         $calendar_id Calendar ID. 0 means none.
		 * @param \WC_Product $product     Product or variation.
		 */
		$id       = absint( apply_filters( 'batchtempo_product_calendar_id', $base ? $base->id : 0, $product ) );
		$calendar = $base && $id === $base->id ? $base : ( $id ? $this->calendars->find( $id ) : null );
		return $calendar && $calendar->enabled ? $calendar : null;
	}

	/**
	 * Whether a product can use batches: physical and not excluded.
	 *
	 * @param \WC_Product $product Product or variation.
	 */
	public function is_eligible( \WC_Product $product ): bool {
		$eligible = ! $product->is_virtual() && ! $product->is_downloadable() && ! $product->is_type( array( 'external', 'grouped' ) );
		if ( $eligible ) {
			$holder   = $product->is_type( 'variation' ) ? wc_get_product( $product->get_parent_id() ) : $product;
			$eligible = $holder && 'yes' !== $holder->get_meta( self::EXCLUDED_META );
		}
		/**
		 * Filters whether a product uses production batches.
		 *
		 * @since 0.1.0
		 *
		 * @param bool        $eligible Whether it is eligible.
		 * @param \WC_Product $product  Product or variation.
		 */
		return (bool) apply_filters( 'batchtempo_product_is_eligible', (bool) $eligible, $product );
	}
}
