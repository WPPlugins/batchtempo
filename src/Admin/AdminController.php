<?php
/**
 * Admin pages.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Admin;

use BatchTempo\Free\Domain\BatchStatus;
use BatchTempo\Free\Infrastructure\Settings;
use BatchTempo\Free\Services;

/**
 * WooCommerce > BatchTempo: routing and form handling. Markup lives in Pages.
 */
final class AdminController {

	public const PAGE = 'batchtempo';

	/** Where to read about Pro. A plain link: no tracking, nothing is loaded from it. */
	public const PRO_URL = 'https://albgonzalez.com/wordpress/batchtempo';

	/**
	 * Constructor.
	 *
	 * @param Services $services Services.
	 */
	public function __construct( private readonly Services $services ) {}

	/** Adds the hooks. */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( BATCHTEMPO_FILE ), array( $this, 'plugin_links' ) );
		foreach ( array( 'calendar', 'settings', 'status', 'reschedule', 'review' ) as $form ) {
			add_action( 'admin_post_batchtempo_' . $form, array( $this, 'handle_' . $form ) );
		}
	}

	/** Adds the page. */
	public function menu(): void {
		add_submenu_page( 'woocommerce', __( 'Production batches', 'batchtempo' ), 'BatchTempo', 'view_batchtempo_batches', self::PAGE, array( $this, 'render' ) );
	}

	/**
	 * Loads the stylesheet on this page only.
	 *
	 * @param string $hook Screen.
	 */
	public function enqueue( $hook ): void {
		if ( str_ends_with( (string) $hook, '_page_' . self::PAGE ) ) {
			wp_enqueue_style( 'batchtempo-admin', plugins_url( 'assets/css/admin.css', BATCHTEMPO_FILE ), array(), BATCHTEMPO_VERSION );
		}
	}

	/**
	 * Link in the plugin list.
	 *
	 * @param array<int|string,string> $links Links.
	 * @return array<int|string,string>
	 */
	public function plugin_links( $links ) {
		if ( current_user_can( 'manage_batchtempo' ) ) {
			array_unshift( $links, sprintf( '<a href="%1$s">%2$s</a>', esc_url( self::url( array( 'tab' => 'calendar' ) ) ), esc_html__( 'Configure calendar', 'batchtempo' ) ) );
		}
		return $links;
	}

	/** Shows the requested view. */
	public function render(): void {
		if ( ! current_user_can( 'view_batchtempo_batches' ) ) {
			return;
		}
		$this->services->maintenance->close_past_cutoff( $this->services->clock->request_now() );
		$pages = new Pages( $this->services );
		$tab   = self::query( 'tab' );
		echo '<div class="wrap batchtempo">';
		/**
		 * Filters whether an add-on has printed the requested view.
		 *
		 * @since 1.1.0
		 *
		 * @param bool   $done  Default false.
		 * @param string $tab   Requested tab.
		 * @param Pages  $pages Shared markup.
		 */
		if ( apply_filters( 'batchtempo_render_tab', false, $tab, $pages ) ) {
			echo '</div>';
			return;
		}
		if ( absint( self::query( 'batch' ) ) ) {
			$pages->batch( absint( self::query( 'batch' ) ), self::query( 'section' ), max( 1, absint( self::query( 'paged' ) ) ) );
		} elseif ( absint( self::query( 'order' ) ) ) {
			$pages->order( absint( self::query( 'order' ) ) );
		} elseif ( 'calendar' === $tab && current_user_can( 'manage_batchtempo' ) ) {
			$pages->calendar();
		} elseif ( 'settings' === $tab && current_user_can( 'manage_batchtempo' ) ) {
			$pages->settings();
		} elseif ( 'pro' === $tab && self::shows_pro() ) {
			$pages->pro();
		} elseif ( 'batches' === $tab ) {
			$pages->batches();
		} else {
			$pages->home();
		}
		echo '</div>';
	}

	/** Whether this person sees information about Pro. The add-on turns it off when it is active. */
	public static function shows_pro(): bool {
		/**
		 * Filters whether the BatchTempo pages mention Pro.
		 *
		 * @param bool $show Default true.
		 */
		return current_user_can( 'manage_batchtempo' ) && (bool) apply_filters( 'batchtempo_show_pro_info', true );
	}

	/** Saves the calendar. */
	public function handle_calendar(): void {
		self::authorize( 'calendar', 'manage_batchtempo' );
		$raw = array();
		foreach ( array( 'anchor_date', 'interval_weeks', 'cutoff_weekday', 'cutoff_time', 'production_offset', 'dispatch_offset', 'delivery_offset', 'min_lead_days' ) as $field ) {
			$raw[ $field ] = self::posted( $field );
		}
		$result = $this->services->calendar_service->save( $raw, (bool) self::posted( 'enabled' ) );
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			self::finish(
				array( 'tab' => 'calendar' ),
				'error',
				$result->get_error_message(),
				array(
					'values' => $raw + array( 'enabled' => self::posted( 'enabled' ) ),
					'fields' => $data['fields'],
				)
			);
		}
		self::finish( array( 'tab' => 'calendar' ), 'success', __( 'Calendar saved. Existing orders keep their dates.', 'batchtempo' ) );
	}

	/** Saves the settings. */
	public function handle_settings(): void {
		self::authorize( 'settings', 'manage_batchtempo' );
		$raw = array();
		foreach ( array_keys( Settings::DEFAULTS ) as $field ) {
			$raw[ $field ] = self::posted( $field );
		}
		update_option( Settings::OPTION, Settings::sanitize( $raw ), true );
		$bad = array_filter( array( $raw['delivery_text'], $raw['dispatch_text'] ), static fn( string $text ): bool => '' !== $text && ! str_contains( $text, '{date}' ) );
		if ( $bad ) {
			self::finish( array( 'tab' => 'settings' ), 'warning', __( 'Settings saved, but a text has no {date}, so the store shows the default text instead.', 'batchtempo' ) );
		}
		self::finish( array( 'tab' => 'settings' ), 'success', __( 'Settings saved.', 'batchtempo' ) );
	}

	/** Changes a batch status. */
	public function handle_status(): void {
		$batch_id = absint( self::posted( 'batch' ) );
		self::authorize( 'status_' . $batch_id, 'edit_batchtempo_batches' );
		$to     = BatchStatus::tryFrom( self::posted( 'status' ) );
		$result = $to ? $this->services->transitions->transition( $batch_id, $to, $this->services->clock->request_now() ) : new \WP_Error( 'batchtempo_invalid_status', __( 'Unknown status.', 'batchtempo' ) );
		if ( is_wp_error( $result ) ) {
			self::finish( array( 'batch' => $batch_id ), 'error', $result->get_error_message() );
		}
		/* translators: %s: batch status. */
		self::finish( array( 'batch' => $batch_id ), 'success', sprintf( __( 'Batch status: %s.', 'batchtempo' ), Labels::status( $to ) ) );
	}

	/** Moves an order line. */
	public function handle_reschedule(): void {
		$order_id = absint( self::posted( 'order' ) );
		$item_id  = absint( self::posted( 'item' ) );
		self::authorize( 'reschedule_' . $item_id, 'edit_batchtempo_batches', $order_id );
		$order = wc_get_order( $order_id );
		$item  = $order instanceof \WC_Order ? $order->get_item( $item_id ) : false;
		$back  = array( 'order' => $order_id );
		if ( ! $item instanceof \WC_Order_Item_Product ) {
			self::finish( $back, 'error', __( 'The order line does not exist.', 'batchtempo' ) );
		}
		if ( '' === self::posted( 'confirm' ) ) {
			self::finish( $back, 'error', __( 'Nothing changed. Tick the confirmation box to change the date.', 'batchtempo' ) );
		}
		$batch = $this->services->assignment->reschedule( $order, $item, self::posted( 'cycle_key' ), $this->services->clock->request_now() );
		if ( is_wp_error( $batch ) ) {
			self::finish( $back, 'error', $batch->get_error_message() );
		}
		/* translators: 1: product name, 2: batch reference. */
		$message = sprintf( __( '"%1$s" is now in batch %2$s.', 'batchtempo' ), $item->get_name(), $batch->reference() );
		/**
		 * Filters the text about telling the customer, after a line moves.
		 *
		 * @since 1.1.0
		 *
		 * @param string    $text  Text.
		 * @param \WC_Order $order Order.
		 */
		$notice = (string) apply_filters( 'batchtempo_reschedule_notice', __( 'The customer was not notified.', 'batchtempo' ), $order );
		self::finish( $back, 'success', $message . ' ' . $notice );
	}

	/** Records the decision about a change after production started. */
	public function handle_review(): void {
		$order_id = absint( self::posted( 'order' ) );
		$item_id  = absint( self::posted( 'item' ) );
		self::authorize( 'review_' . $item_id, 'edit_batchtempo_batches', $order_id );
		$order    = wc_get_order( $order_id );
		$decision = 'apply' === self::posted( 'decision' ) ? 'apply' : 'keep';
		$done     = $order instanceof \WC_Order && $this->services->assignment->resolve_review( $order, $item_id, $decision );
		$back     = array(
			'batch'   => absint( self::posted( 'batch' ) ),
			'section' => 'orders',
		);
		self::finish( $back, $done ? 'success' : 'error', $done ? __( 'Decision saved.', 'batchtempo' ) : __( 'This line no longer needs a decision.', 'batchtempo' ) );
	}

	/**
	 * Address of this page.
	 *
	 * @param array<string,int|string> $args Arguments.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array( 'page' => self::PAGE ) + $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Status with text, never colour alone. Escaped.
	 *
	 * @param BatchStatus $status Status.
	 */
	public static function status_badge( BatchStatus $status ): string {
		return sprintf( '<span class="batchtempo-status batchtempo-status--%1$s">%2$s</span>', esc_attr( str_replace( '_', '-', $status->value ) ), esc_html( Labels::status( $status ) ) );
	}

	/**
	 * Result of the last form, shown once.
	 *
	 * @return array{type:string,message:string,data:array<string,mixed>}|null
	 */
	public static function take_flash(): ?array {
		$key   = 'batchtempo_flash_' . get_current_user_id();
		$flash = get_transient( $key );
		if ( ! is_array( $flash ) ) {
			return null;
		}
		delete_transient( $key );
		return $flash;
	}

	/**
	 * Stops unless the nonce and permissions are right.
	 *
	 * @param string $form     Form name.
	 * @param string $cap      Capability.
	 * @param int    $order_id Order that will change, if any.
	 */
	public static function authorize( string $form, string $cap, int $order_id = 0 ): void {
		check_admin_referer( 'batchtempo_' . $form );
		if ( ! current_user_can( $cap ) || ( $order_id && ! current_user_can( 'edit_shop_order', $order_id ) ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'batchtempo' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Stores the result and returns to the page.
	 *
	 * @param array<string,int|string> $args    Page arguments.
	 * @param string                   $type    success, warning or error.
	 * @param string                   $message Message.
	 * @param array<string,mixed>      $data    Values to show again.
	 */
	public static function finish( array $args, string $type, string $message, array $data = array() ): never {
		set_transient(
			'batchtempo_flash_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
				'data'    => $data,
			),
			MINUTE_IN_SECONDS
		);
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	/**
	 * Posted text. Only called after authorize(), or to build its nonce name.
	 *
	 * @param string $name Field.
	 */
	public static function posted( string $name ): string {
		return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Text from the address. Read-only, so it needs no nonce.
	 *
	 * @param string $name Name.
	 */
	public static function query( string $name ): string {
		return isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}
}
