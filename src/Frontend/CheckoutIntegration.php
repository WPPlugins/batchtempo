<?php
/**
 * Cart and checkout.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Frontend;

use BatchTempo\Free\Application\DateNotAccepted;
use BatchTempo\Free\Application\Demand;
use BatchTempo\Free\Application\NoBatchAvailable;
use BatchTempo\Free\Application\Promise;
use BatchTempo\Free\Domain\Cycle;
use BatchTempo\Free\Services;

/**
 * Shows dates in the cart and checkout, classic and Blocks, and asks again if a date changes.
 *
 * The session keeps the date shown for each line. It is set when a line is added, when the cart or
 * checkout page loads, and when a checkout is rejected with the new date. Background refreshes do
 * not touch it, so a date can never change unnoticed while the page is open.
 */
final class CheckoutIntegration {

	public const SESSION_KEY = 'batchtempo_quotes';

	/**
	 * Whether this request is the final checkout submission.
	 *
	 * @var bool
	 */
	private bool $submitting = false;

	/**
	 * What the cart asks from each calendar.
	 *
	 * @var array<int,array{calendar:\BatchTempo\Free\Infrastructure\Calendar,demand:Demand}>
	 */
	private array $demands = array();

	/**
	 * Cart contents that $demands belongs to.
	 *
	 * @var string
	 */
	private string $demands_key = '';

	/**
	 * Constructor.
	 *
	 * @param Services $services Services.
	 */
	public function __construct( private readonly Services $services ) {}

	/** Adds the hooks. */
	public function register(): void {
		add_filter( 'woocommerce_get_item_data', array( $this, 'add_item_data' ), 10, 2 );
		add_action( 'woocommerce_cart_totals_after_order_total', array( $this, 'render_summary_row' ) );
		add_action( 'woocommerce_review_order_after_order_total', array( $this, 'render_summary_row' ) );
		add_action( 'woocommerce_blocks_loaded', array( $this, 'extend_store_api' ) );
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			$this->extend_store_api();
		}
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );

		add_action( 'woocommerce_add_to_cart', array( $this, 'quote_added_line' ) );
		add_action( 'template_redirect', array( $this, 'quote_page_load' ) );

		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_classic' ), 20, 2 );
		add_filter( 'rest_request_before_callbacks', array( $this, 'detect_block_submission' ), 10, 3 );
		add_action( 'woocommerce_store_api_cart_errors', array( $this, 'validate_blocks' ), 20 );

		add_action( 'woocommerce_checkout_order_processed', array( $this, 'assign_classic' ), 5, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'assign' ), 5 );
	}

	/**
	 * Date under each cart line.
	 *
	 * @param array<int,array<string,mixed>> $data      Item data.
	 * @param array<string,mixed>            $cart_item Cart line.
	 * @return array<int,array<string,mixed>>
	 */
	public function add_item_data( $data, $cart_item ) {
		$cycle = $this->plan( $cart_item );
		if ( $cycle instanceof Cycle && is_array( $data ) ) {
			$dates  = Promise::dates( $cycle, $this->cycles() );
			$data[] = array(
				'key'     => DateText::label( $dates['delivery_date'] ),
				'value'   => DateText::value( $dates['dispatch_date'], $dates['delivery_date'] ),
				'raw_key' => 'batchtempo_date',
			);
		}
		return $data;
	}

	/**
	 * Latest date in the cart.
	 *
	 * @return array{label:string,value:string}|null
	 */
	public function summary(): ?array {
		$last         = null;
		$has_delivery = true;
		foreach ( WC()->cart ? WC()->cart->get_cart() : array() as $cart_item ) {
			$cycle = $this->plan( $cart_item );
			if ( $cycle instanceof Cycle ) {
				$dates        = Promise::dates( $cycle, $this->cycles() );
				$has_delivery = $has_delivery && null !== $dates['delivery_date'];
				$last         = max( (string) $last, $dates['delivery_date'] ?? $dates['dispatch_date'] );
			}
		}
		return $last ? array(
			'label' => $has_delivery ? __( 'Last planned delivery', 'batchtempo' ) : __( 'Last planned dispatch', 'batchtempo' ),
			'value' => DateText::date( $last ),
		) : null;
	}

	/** Row in the classic totals tables. */
	public function render_summary_row(): void {
		$summary = $this->summary();
		if ( $summary ) {
			printf( '<tr class="batchtempo-summary"><th scope="row">%1$s</th><td data-title="%2$s">%3$s</td></tr>', esc_html( $summary['label'] ), esc_attr( $summary['label'] ), esc_html( $summary['value'] ) );
		}
	}

	/** Gives the summary to the Cart and Checkout blocks. */
	public function extend_store_api(): void {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER,
				'namespace'       => 'batchtempo',
				'data_callback'   => function (): array {
					return $this->summary() ?? array(
						'label' => '',
						'value' => '',
					);
				},
				'schema_callback' => static function (): array {
					return array(
						'label' => array(
							'description' => __( 'Label of the last planned date.', 'batchtempo' ),
							'type'        => 'string',
							'readonly'    => true,
						),
						'value' => array(
							'description' => __( 'Last planned date in the cart.', 'batchtempo' ),
							'type'        => 'string',
							'readonly'    => true,
						),
					);
				},
				'schema_type'     => ARRAY_A,
			)
		);
	}

	/** Loads the summary of the blocks, only where they are used. */
	public function enqueue(): void {
		if ( has_block( 'woocommerce/cart' ) || has_block( 'woocommerce/checkout' ) ) {
			wp_enqueue_script( 'batchtempo-blocks', plugins_url( 'assets/js/blocks-summary.js', BATCHTEMPO_FILE ), array( 'wp-plugins', 'wp-element', 'wc-blocks-checkout' ), BATCHTEMPO_VERSION, true );
			wp_enqueue_style( 'batchtempo-store' );
		}
	}

	/**
	 * Records the date of a line when it is added.
	 *
	 * @param string $cart_item_key Cart line key.
	 */
	public function quote_added_line( $cart_item_key ): void {
		$cart_item = WC()->cart ? WC()->cart->get_cart_item( $cart_item_key ) : array();
		if ( $cart_item && WC()->session ) {
			$quotes                            = $this->quotes();
			$quotes[ (string) $cart_item_key ] = $this->plan_key( $cart_item );
			WC()->session->set( self::SESSION_KEY, $quotes );
		}
	}

	/** Records all dates when the cart or checkout page is opened. */
	public function quote_page_load(): void {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( $_SERVER['REQUEST_METHOD'] ) : '';
		if ( 'get' === $method && ( is_cart() || is_checkout() ) && ! is_wc_endpoint_url() && WC()->cart && WC()->session && ! WC()->cart->is_empty() ) {
			if ( is_checkout() ) {
				/**
				 * Fires when a shopper opens the checkout, before the dates are read.
				 *
				 * @since 1.1.0
				 *
				 * @param list<array{calendar:\BatchTempo\Free\Infrastructure\Calendar,demand:Demand}> $needs What the cart asks from each calendar.
				 */
				do_action( 'batchtempo_checkout_opened', array_values( $this->demands() ) );
			}
			WC()->session->set( self::SESSION_KEY, $this->current_quotes() );
		}
	}

	/**
	 * Classic checkout: checks the dates before the order is created.
	 *
	 * @param array<string,mixed> $data   Posted data.
	 * @param \WP_Error           $errors Errors.
	 */
	public function validate_classic( $data, $errors ): void {
		if ( ! empty( $data['woocommerce_checkout_update_totals'] ) ) {
			return;
		}
		$this->submitting = true;
		foreach ( $this->changes() as $code => $message ) {
			$errors->add( $code, $message );
		}
	}

	/**
	 * Notes that the running REST request places an order. The Checkout block also validates the cart on partial updates.
	 *
	 * @param mixed            $response Response.
	 * @param mixed            $handler  Handler.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public function detect_block_submission( $response, $handler, $request ) {
		if ( $request instanceof \WP_REST_Request && preg_match( '#^/wc/store(/v\d+)?/checkout/?$#', $request->get_route() ) ) {
			// The block sends partial updates as POST with a method override, which get_method() already resolves.
			$this->submitting = 'POST' === $request->get_method();
		}
		return $response;
	}

	/**
	 * Checkout block: checks the dates before the order is created.
	 *
	 * @param \WP_Error $errors Errors.
	 */
	public function validate_blocks( $errors ): void {
		if ( $this->submitting ) {
			foreach ( $this->changes() as $code => $message ) {
				$errors->add( $code, $message );
			}
		}
	}

	/**
	 * Classic checkout: order created, not yet paid.
	 *
	 * @param int                 $order_id Order ID.
	 * @param array<string,mixed> $data     Posted data.
	 * @param \WC_Order           $order    Order.
	 */
	public function assign_classic( $order_id, $data, $order ): void {
		$this->assign( $order );
	}

	/**
	 * Fixes the dates in the order. An exception here stops the checkout before any payment.
	 *
	 * @param \WC_Order $order Order.
	 * @throws \Exception When a line has no batch or its date is not the accepted one.
	 */
	public function assign( $order ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		if ( ! $this->submitting && ! $this->services->lifecycle->can_assign( $order ) ) {
			return;
		}
		// Without a checkout form this is another channel, or the payment of an order that already exists.
		// Its dates were promised before, so only lines without a date get one.
		$accepted = $this->submitting ? array_values( array_filter( $this->quotes() ) ) : null;
		try {
			$this->services->assignment->assign_order( $order, $this->services->clock->request_now(), $this->submitting, $accepted );
		} catch ( NoBatchAvailable $e ) {
			throw new \Exception( esc_html( $this->unavailable_message( $e->getMessage() ) ) );
		} catch ( DateNotAccepted $e ) {
			// The message must carry the new dates: the Checkout block does not refresh its summary after this error.
			$messages = $this->changes(); // Already escaped.
			throw new \Exception( $messages ? implode( ' ', $messages ) : esc_html__( 'A planned date has just changed. Check the dates of your order and confirm it again.', 'batchtempo' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
	}

	/**
	 * Compares the dates shown with the current ones, and records the current ones as shown.
	 *
	 * @return array<string,string> Error code => message.
	 */
	private function changes(): array {
		$messages = array();
		$quotes   = $this->quotes();
		foreach ( WC()->cart->get_cart() as $key => $cart_item ) {
			$cycle = $this->plan( $cart_item );
			$name  = wp_strip_all_tags( $cart_item['data']->get_name() );
			if ( false === $cycle ) {
				$messages[ 'batchtempo_unavailable_' . $key ] = esc_html( $this->unavailable_message( $name, $cart_item['data'] ) );
			} elseif ( $cycle && ( $quotes[ $key ] ?? '' ) !== $cycle->key() ) {
				$dates = Promise::dates( $cycle, $this->cycles() );
				$messages[ 'batchtempo_date_changed_' . $key ] = esc_html(
					sprintf(
						/* translators: 1: product name, 2: "Planned delivery" or "Planned dispatch", 3: date. */
						__( 'The date for "%1$s" has changed. %2$s: %3$s. Place the order again to accept it.', 'batchtempo' ),
						$name,
						DateText::label( $dates['delivery_date'] ),
						DateText::value( $dates['dispatch_date'], $dates['delivery_date'] )
					)
				);
			}
		}
		if ( $messages ) {
			WC()->session->set( self::SESSION_KEY, $this->current_quotes() );
		}
		return $messages;
	}

	/**
	 * Message for a product without a batch.
	 *
	 * @param string           $name    Product name.
	 * @param \WC_Product|null $product Product, if it is still in the cart.
	 */
	private function unavailable_message( string $name, ?\WC_Product $product = null ): string {
		/* translators: %s: product name. */
		$message  = sprintf( __( 'No batch is available for "%s" right now. Remove it from the cart to continue.', 'batchtempo' ), $name );
		$calendar = $product ? $this->services->eligibility->calendar_for( $product ) : null;
		if ( ! $calendar ) {
			return $message;
		}
		/**
		 * Filters the message of a product that no batch can take.
		 *
		 * @since 1.1.0
		 *
		 * @param string                                  $message  Plain text.
		 * @param string                                  $name     Product name.
		 * @param \BatchTempo\Free\Infrastructure\Calendar $calendar Calendar.
		 * @param Demand                                  $demand   What the cart asks from that calendar.
		 */
		return (string) apply_filters( 'batchtempo_unavailable_message', $message, $name, $calendar, $this->demands()[ $calendar->id ]['demand'] ?? new Demand() );
	}

	/**
	 * Cycle of a cart line: null if it does not use batches, false if none is available.
	 *
	 * @param array<string,mixed> $cart_item Cart line.
	 */
	private function plan( $cart_item ): Cycle|false|null {
		$product  = $cart_item['data'] ?? null;
		$calendar = $product instanceof \WC_Product ? $this->services->eligibility->calendar_for( $product ) : null;
		if ( ! $calendar ) {
			return null;
		}
		$demand = $this->demands()[ $calendar->id ]['demand'] ?? new Demand( (float) ( $cart_item['quantity'] ?? 1 ) );
		return $this->services->planner->next( $calendar, $this->services->clock->request_now(), $demand ) ?? false;
	}

	/**
	 * What the cart asks from each calendar. Lines of the same calendar go together.
	 *
	 * @return array<int,array{calendar:\BatchTempo\Free\Infrastructure\Calendar,demand:Demand}>
	 */
	private function demands(): array {
		$cart = WC()->cart ? WC()->cart->get_cart() : array();
		$key  = (string) wp_json_encode( array_map( static fn( array $line ): array => array( $line['product_id'], $line['variation_id'], $line['quantity'] ), $cart ) );
		if ( $key !== $this->demands_key ) {
			$found = array();
			foreach ( $cart as $line ) {
				$calendar = $line['data'] instanceof \WC_Product ? $this->services->eligibility->calendar_for( $line['data'] ) : null;
				if ( $calendar ) {
					$found[ $calendar->id ] = array(
						'calendar' => $calendar,
						'demand'   => new Demand( ( $found[ $calendar->id ]['demand']->units ?? 0.0 ) + (float) $line['quantity'] ),
					);
				}
			}
			$this->demands     = $found;
			$this->demands_key = $key;
		}
		return $this->demands;
	}

	/**
	 * Batch dates of every cart line.
	 *
	 * @return list<Cycle>
	 */
	private function cycles(): array {
		$cycles = array();
		foreach ( $this->demands() as $need ) {
			$cycles[] = $this->services->planner->next( $need['calendar'], $this->services->clock->request_now(), $need['demand'] );
		}
		return array_values( array_filter( $cycles ) );
	}

	/**
	 * Cycle key of a cart line, or an empty string.
	 *
	 * @param array<string,mixed> $cart_item Cart line.
	 */
	private function plan_key( $cart_item ): string {
		$cycle = $this->plan( $cart_item );
		return $cycle ? $cycle->key() : '';
	}

	/**
	 * Current dates of the whole cart.
	 *
	 * @return array<string,string>
	 */
	private function current_quotes(): array {
		return array_map( array( $this, 'plan_key' ), WC()->cart->get_cart() );
	}

	/**
	 * Dates already shown.
	 *
	 * @return array<string,string>
	 */
	private function quotes(): array {
		$quotes = WC()->session ? WC()->session->get( self::SESSION_KEY, array() ) : array();
		return is_array( $quotes ) ? $quotes : array();
	}
}
