<?php
/**
 * WooCommerce order screens.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Admin;

use BatchTempo\Free\Application\Commitment;
use BatchTempo\Free\Frontend\DateText;
use BatchTempo\Free\Services;

/**
 * Batch column, batch filter and a panel in the order. Works with HPOS on or off.
 */
final class OrderScreen {

	private const FILTER = 'batchtempo_batch';

	/**
	 * Constructor.
	 *
	 * @param Services $services Services.
	 */
	public function __construct( private readonly Services $services ) {}

	/** Adds the hooks. */
	public function register(): void {
		// HPOS list.
		add_filter( 'woocommerce_shop_order_list_table_columns', array( $this, 'add_column' ) );
		add_action( 'woocommerce_shop_order_list_table_custom_column', array( $this, 'render_column' ), 10, 2 );
		add_action( 'woocommerce_order_list_table_restrict_manage_orders', array( $this, 'render_filter' ) );
		add_filter( 'woocommerce_order_list_table_prepare_items_query_args', array( $this, 'filter_hpos' ) );
		// List based on posts.
		add_filter( 'manage_edit-shop_order_columns', array( $this, 'add_column' ), 20 );
		add_action( 'manage_shop_order_posts_custom_column', array( $this, 'render_column' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( $this, 'render_filter' ) );
		add_filter( 'request', array( $this, 'filter_posts' ) );

		add_action( 'add_meta_boxes', array( $this, 'add_panel' ), 20 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( $this, 'hide_meta' ) );
	}

	/**
	 * Adds the column after the status.
	 *
	 * @param array<string,string> $columns Columns.
	 * @return array<string,string>
	 */
	public function add_column( $columns ) {
		if ( ! current_user_can( 'view_batchtempo_batches' ) ) {
			return $columns;
		}
		$position = array_search( 'order_status', array_keys( $columns ), true );
		$position = false === $position ? count( $columns ) : $position + 1;
		return array_slice( $columns, 0, $position, true ) + array( 'batchtempo_batch' => __( 'Batch', 'batchtempo' ) ) + array_slice( $columns, $position, null, true );
	}

	/**
	 * Column content.
	 *
	 * @param string        $column Column.
	 * @param \WC_Order|int $order  Order or ID.
	 */
	public function render_column( $column, $order ): void {
		if ( 'batchtempo_batch' !== $column ) {
			return;
		}
		$links = array();
		foreach ( $this->services->assignments->for_order( $order instanceof \WC_Order ? $order->get_id() : (int) $order ) as $row ) {
			if ( 'released' !== $row['status'] || '' !== $row['review_reason'] ) {
				$links[ $row['batch_id'] ] = sprintf( '<a href="%1$s">L-%2$d</a>', esc_url( AdminController::url( array( 'batch' => (int) $row['batch_id'] ) ) ), (int) $row['batch_id'] );
			}
		}
		echo $links ? wp_kses_post( implode( ', ', $links ) ) : '—';
	}

	/**
	 * Filter by batch.
	 *
	 * @param string $order_type Order or post type.
	 */
	public function render_filter( $order_type ): void {
		if ( 'shop_order' !== $order_type || ! current_user_can( 'view_batchtempo_batches' ) ) {
			return;
		}
		$selected = $this->selected_batch();
		$found    = $this->services->batches->search( array( 'per_page' => 50 ) )['items'];
		if ( ! $found ) {
			return;
		}
		printf( '<label class="screen-reader-text" for="batchtempo-batch-filter">%1$s</label><select name="%2$s" id="batchtempo-batch-filter"><option value="">%3$s</option>', esc_html__( 'Filter by batch', 'batchtempo' ), esc_attr( self::FILTER ), esc_html__( 'All batches', 'batchtempo' ) );
		foreach ( $found as $item ) {
			$batch = $item['batch'];
			printf( '<option value="%1$d" %2$s>%3$s</option>', (int) $batch->id, selected( $selected, $batch->id, false ), esc_html( $batch->reference() . ' · ' . DateText::date( $batch->cycle->dispatch_date ) ) );
		}
		echo '</select>';
	}

	/**
	 * Applies the filter with HPOS.
	 *
	 * @param array<string,mixed> $args Query arguments.
	 * @return array<string,mixed>
	 */
	public function filter_hpos( $args ) {
		$ids = $this->filtered_ids( $args['id'] ?? array() );
		if ( null !== $ids ) {
			$args['id'] = $ids;
		}
		return $args;
	}

	/**
	 * Applies the filter with the list based on posts.
	 *
	 * @param array<string,mixed> $vars Query variables.
	 * @return array<string,mixed>
	 */
	public function filter_posts( $vars ) {
		if ( 'shop_order' === ( $GLOBALS['typenow'] ?? '' ) ) {
			$ids = $this->filtered_ids( $vars['post__in'] ?? array() );
			if ( null !== $ids ) {
				$vars['post__in'] = $ids;
			}
		}
		return $vars;
	}

	/** Adds the panel to the order screen. */
	public function add_panel(): void {
		if ( current_user_can( 'view_batchtempo_batches' ) ) {
			add_meta_box( 'batchtempo-order', __( 'Production batches', 'batchtempo' ), array( $this, 'render_panel' ), wc_get_page_screen_id( 'shop-order' ), 'side' );
		}
	}

	/**
	 * Panel content.
	 *
	 * @param \WP_Post|\WC_Order $post_or_order Order.
	 */
	public function render_panel( $post_or_order ): void {
		$order = $post_or_order instanceof \WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order instanceof \WC_Order || 'auto-draft' === $order->get_status() ) {
			echo '<p>' . esc_html__( 'Save the order to assign its lines to batches.', 'batchtempo' ) . '</p>';
			return;
		}
		$shown = 0;
		foreach ( $order->get_items() as $item ) {
			$commitment = Commitment::get( $item );
			if ( ! $commitment ) {
				continue;
			}
			++$shown;
			$batch = $this->services->batches->find_by_uuid( (string) $commitment['batch_uuid'] );
			printf(
				'<p><strong>%1$s</strong><br>%2$s: %3$s%4$s</p>',
				esc_html( $item->get_name() ),
				esc_html( DateText::label( $commitment['delivery_date'] ) ),
				esc_html( DateText::value( (string) $commitment['dispatch_date'], $commitment['delivery_date'] ) ),
				$batch ? sprintf( '<br><a href="%1$s">%2$s</a> · %3$s', esc_url( AdminController::url( array( 'batch' => $batch->id ) ) ), esc_html( $batch->reference() ), esc_html( Labels::status( $batch->status ) ) ) : ''
			);
		}
		if ( ! $shown ) {
			echo '<p>' . esc_html__( 'No line of this order has a batch.', 'batchtempo' ) . '</p>';
		}
		if ( current_user_can( 'edit_batchtempo_batches' ) ) {
			printf( '<p><a class="button" href="%1$s">%2$s</a></p>', esc_url( AdminController::url( array( 'order' => $order->get_id() ) ) ), esc_html__( 'Change dates', 'batchtempo' ) );
		}
	}

	/**
	 * Hides the internal data of the line.
	 *
	 * @param list<string> $keys Meta keys.
	 * @return list<string>
	 */
	public function hide_meta( $keys ) {
		return array_merge( (array) $keys, array( Commitment::META, Commitment::ORIGINAL_META ) );
	}

	/**
	 * Order IDs after the filter, or null when it is not in use.
	 *
	 * @param mixed $existing IDs from other filters.
	 * @return list<int>|null
	 */
	private function filtered_ids( mixed $existing ): ?array {
		$batch_id = $this->selected_batch();
		if ( ! $batch_id || ! current_user_can( 'view_batchtempo_batches' ) ) {
			return null;
		}
		$ids = $this->services->assignments->order_ids( $batch_id );
		if ( $existing ) {
			$ids = array_values( array_intersect( $ids, array_map( 'intval', (array) $existing ) ) );
		}
		return $ids ? $ids : array( 0 );
	}

	/** Selected batch. Read-only, so it needs no nonce. */
	private function selected_batch(): int {
		return isset( $_GET[ self::FILTER ] ) && is_string( $_GET[ self::FILTER ] ) ? absint( $_GET[ self::FILTER ] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}
}
