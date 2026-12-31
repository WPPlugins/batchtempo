<?php
/**
 * Order events.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Infrastructure;

use BatchTempo\Free\Application\BatchAssignmentService;
use BatchTempo\Free\Application\NoBatchAvailable;

/**
 * Keeps batches in line with WooCommerce orders.
 */
final class OrderLifecycleSubscriber {

	/** Orders older than this are never assigned automatically. */
	public const ACTIVE_SINCE = 'batchtempo_active_since';

	/**
	 * Constructor.
	 *
	 * @param BatchAssignmentService $service Assignments.
	 * @param EventLog               $events  Audit log.
	 * @param Clock                  $clock   Clock.
	 */
	public function __construct(
		private readonly BatchAssignmentService $service,
		private readonly EventLog $events,
		private readonly Clock $clock
	) {}

	/** Adds the hooks. */
	public function register(): void {
		add_action( 'woocommerce_order_status_changed', array( $this, 'on_status_changed' ), 10, 4 );
		add_action( 'woocommerce_order_refunded', array( $this, 'sync' ) );
		add_action( 'woocommerce_refund_deleted', array( $this, 'on_refund_deleted' ), 10, 2 );
		add_action( 'woocommerce_saved_order_items', array( $this, 'sync' ) );
		add_action( 'woocommerce_ajax_order_items_removed', array( $this, 'on_items_removed' ), 10, 4 );
		add_action( 'woocommerce_trash_order', array( $this, 'sync' ) );
		add_action( 'woocommerce_untrash_order', array( $this, 'sync' ) );
		add_action( 'woocommerce_delete_order', array( $this, 'on_deleted' ) );
		add_action( 'woocommerce_rest_insert_shop_order_object', array( $this, 'on_rest_order' ), 10, 3 );
	}

	/**
	 * Synchronises an order.
	 *
	 * @param int $order_id Order ID.
	 */
	public function sync( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( $order instanceof \WC_Order ) {
			$this->service->sync_order( $order );
		}
	}

	/**
	 * Status change. Also covers payment methods that create orders without the standard checkout hooks.
	 *
	 * @param int       $order_id Order ID.
	 * @param string    $from     Previous status.
	 * @param string    $to       New status.
	 * @param \WC_Order $order    Order.
	 */
	public function on_status_changed( $order_id, $from, $to, $order ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		if ( in_array( $to, array( 'processing', 'on-hold', 'completed' ), true ) && $this->can_assign( $order ) ) {
			$this->assign_or_log( $order );
		} else {
			$this->service->sync_order( $order );
		}
	}

	/**
	 * Refund deleted.
	 *
	 * @param int $refund_id Refund ID.
	 * @param int $order_id  Order ID.
	 */
	public function on_refund_deleted( $refund_id, $order_id ): void {
		$this->sync( $order_id );
	}

	/**
	 * Lines removed from the order screen. Only the order is reliable here: WooCommerce passes just the last line.
	 *
	 * @param int   $item_id Item ID.
	 * @param mixed $item    Item.
	 * @param mixed $changed Stock changes.
	 * @param mixed $order   Order.
	 */
	public function on_items_removed( $item_id, $item, $changed, $order ): void {
		if ( $order instanceof \WC_Order ) {
			$this->sync( $order->get_id() );
		}
	}

	/**
	 * Order deleted for good.
	 *
	 * @param int $order_id Order ID.
	 */
	public function on_deleted( $order_id ): void {
		$this->service->release_order( (int) $order_id );
	}

	/**
	 * Order created or edited through the WooCommerce REST API.
	 *
	 * @param mixed $order    Order.
	 * @param mixed $request  Request.
	 * @param bool  $creating Whether it is new.
	 */
	public function on_rest_order( $order, $request, $creating ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$fresh = wc_get_order( $order->get_id() );
		if ( ! $fresh instanceof \WC_Order ) {
			return;
		}
		if ( $creating && ! $fresh->has_status( array( 'cancelled', 'refunded', 'failed', 'checkout-draft', 'auto-draft' ) ) ) {
			$this->assign_or_log( $fresh );
		} else {
			$this->service->sync_order( $fresh );
		}
	}

	/**
	 * Assigns without stopping the caller: the order already exists, so a missing batch is recorded.
	 *
	 * @param \WC_Order $order Order.
	 */
	private function assign_or_log( \WC_Order $order ): void {
		try {
			$this->service->assign_order( $order, $this->clock->request_now() );
		} catch ( NoBatchAvailable $e ) {
			$this->service->sync_order( $order );
			$this->events->add( 'no_batch_available', array(), 0, $order->get_id() );
		}
	}

	/**
	 * Whether an order can be assigned without a person: placed by a shopper, after the calendar was first enabled.
	 *
	 * @param \WC_Order $order Order.
	 */
	public function can_assign( \WC_Order $order ): bool {
		if ( ! in_array( $order->get_created_via(), array( 'checkout', 'store-api' ), true ) ) {
			return false;
		}
		$since   = (int) get_option( self::ACTIVE_SINCE, 0 );
		$created = $order->get_date_created();
		return $since > 0 && $created && $created->getTimestamp() >= $since;
	}
}
