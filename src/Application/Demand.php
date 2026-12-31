<?php
/**
 * What an order or cart asks from a batch.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Application;

/**
 * Units of one calendar that must go together into one batch.
 */
final class Demand {

	/**
	 * Constructor.
	 *
	 * @param float $units    Units.
	 * @param int   $order_id Order, or 0 for a cart or a product page.
	 * @param int[] $item_ids Order lines being placed. Empty for a cart.
	 */
	public function __construct(
		public readonly float $units = 1.0,
		public readonly int $order_id = 0,
		public readonly array $item_ids = array()
	) {}
}
