<?php
/**
 * Plugin start.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free;

use BatchTempo\Free\Infrastructure\Maintenance;
use BatchTempo\Free\Infrastructure\Schema;

/**
 * Builds the services and connects them to WordPress.
 */
final class Plugin {

	/**
	 * Shared services.
	 *
	 * @var Services|null
	 */
	private static ?Services $services = null;

	/** Shared services, created on first use. */
	public static function services(): Services {
		self::$services ??= new Services();
		return self::$services;
	}

	/** Runs on plugins_loaded. */
	public static function boot(): void {
		if ( ! self::has_woocommerce() ) {
			add_action( 'admin_notices', array( self::class, 'woocommerce_notice' ) );
			return;
		}
		add_action( 'init', array( Schema::class, 'maybe_migrate' ), 1 );
		if ( ! Schema::is_ready() && ! is_admin() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return; // The tables appear on this request's init; start with the next one.
		}
		$services = self::services();
		$services->lifecycle->register();
		$services->maintenance->register();
		( new Frontend\ProductDates( $services ) )->register();
		( new Frontend\CheckoutIntegration( $services ) )->register();
		( new Frontend\OrderDates() )->register();
		( new RestController( $services ) )->register();
		if ( is_admin() ) {
			( new Admin\AdminController( $services ) )->register();
			( new Admin\OrderScreen( $services ) )->register();
			( new Admin\ProductField() )->register();
			( new Admin\Privacy() )->register();
		}
		/**
		 * Fires when BatchTempo is ready. Add-ons start here, after checking BATCHTEMPO_API_VERSION.
		 *
		 * @since 1.1.0
		 *
		 * @param Services $services Services.
		 */
		do_action( 'batchtempo_loaded', $services );
	}

	/**
	 * Activation.
	 *
	 * @param bool $network_wide Whether it is a network activation.
	 */
	public static function activate( $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			wp_die(
				esc_html__( 'BatchTempo keeps separate batches for each store. Activate it on each site instead of the whole network.', 'batchtempo' ),
				'',
				array( 'back_link' => true )
			);
		}
		Schema::migrate();
	}

	/** Deactivation. Stops the job and keeps all data. */
	public static function deactivate(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( Maintenance::HOOK, array(), Maintenance::GROUP );
		}
	}

	/** Explains the missing requirement, only to people who can fix it. */
	public static function woocommerce_notice(): void {
		if ( current_user_can( 'activate_plugins' ) ) {
			/* translators: %s: minimum WooCommerce version. */
			$message = sprintf( __( 'BatchTempo needs WooCommerce %s or later to schedule batches. Your batch data is safe.', 'batchtempo' ), BATCHTEMPO_MIN_WC );
			printf( '<div class="notice notice-warning is-dismissible"><p>%s</p></div>', esc_html( $message ) );
		}
	}

	/** Whether a compatible WooCommerce is active. */
	private static function has_woocommerce(): bool {
		return defined( 'WC_VERSION' ) && version_compare( WC_VERSION, BATCHTEMPO_MIN_WC, '>=' );
	}
}
