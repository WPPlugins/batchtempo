<?php
/**
 * Dates in placed orders.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Frontend;

use BatchTempo\Free\Application\Commitment;

/**
 * Shows the stored dates in emails, the thank you page, My account and the payment page.
 */
final class OrderDates {

	/** Adds the hooks. */
	public function register(): void {
		add_action( 'woocommerce_order_item_meta_end', array( $this, 'render' ), 10, 4 );
	}

	/**
	 * Date under an order line. It comes from the order, never from the current calendar.
	 *
	 * @param int            $item_id    Order line ID.
	 * @param \WC_Order_Item $item       Order line.
	 * @param mixed          $order      Order.
	 * @param bool           $plain_text Whether it is a plain text email.
	 */
	public function render( $item_id, $item, $order = null, $plain_text = false ): void {
		$commitment = $item instanceof \WC_Order_Item ? Commitment::get( $item ) : null;
		if ( ! $commitment ) {
			return;
		}
		$label = DateText::label( $commitment['delivery_date'] );
		$value = DateText::value( (string) $commitment['dispatch_date'], $commitment['delivery_date'] );
		if ( $plain_text ) {
			echo "\n" . esc_html( $label . ': ' . $value );
		} else {
			printf( '<div class="batchtempo-order-date"><strong>%1$s:</strong> %2$s</div>', esc_html( $label ), esc_html( $value ) );
		}
	}
}
