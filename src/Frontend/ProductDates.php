<?php
/**
 * Dates on product pages.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Frontend;

use BatchTempo\Free\Services;

/**
 * Product message, shortcode and block.
 */
final class ProductDates {

	/**
	 * Constructor.
	 *
	 * @param Services $services Services.
	 */
	public function __construct( private readonly Services $services ) {}

	/** Adds the hooks. */
	public function register(): void {
		add_action( 'init', array( $this, 'register_assets' ) );
		add_action( 'woocommerce_before_add_to_cart_form', array( $this, 'render_on_product' ) );
		add_filter( 'woocommerce_available_variation', array( $this, 'add_variation_text' ), 10, 3 );
		add_shortcode( 'batchtempo_next_date', array( $this, 'shortcode' ) );
	}

	/** Registers assets and the block. */
	public function register_assets(): void {
		wp_register_style( 'batchtempo-store', plugins_url( 'assets/css/store.css', BATCHTEMPO_FILE ), array(), BATCHTEMPO_VERSION );
		wp_register_script( 'batchtempo-product', plugins_url( 'assets/js/product.js', BATCHTEMPO_FILE ), array(), BATCHTEMPO_VERSION, array( 'in_footer' => true ) );
		wp_register_script( 'batchtempo-block-editor', plugins_url( 'assets/js/block-editor.js', BATCHTEMPO_FILE ), array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ), BATCHTEMPO_VERSION, true );
		wp_set_script_translations( 'batchtempo-block-editor', 'batchtempo', BATCHTEMPO_DIR . 'languages' );
		register_block_type(
			BATCHTEMPO_DIR . 'assets/block',
			array( 'render_callback' => array( $this, 'render_block' ) )
		);
	}

	/** Message next to the add to cart form. */
	public function render_on_product(): void {
		global $product;
		if ( $product instanceof \WC_Product && \BatchTempo\Free\Infrastructure\Settings::all()['show_on_product'] ) {
			echo $this->html( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in html().
		}
	}

	/**
	 * Shortcode [batchtempo_next_date product_id="12"]. Uses the current product by default.
	 *
	 * @param array<string,string>|string $atts Attributes.
	 */
	public function shortcode( $atts ): string {
		$atts = shortcode_atts( array( 'product_id' => 0 ), is_array( $atts ) ? $atts : array(), 'batchtempo_next_date' );
		return $this->html_for_id( absint( $atts['product_id'] ) );
	}

	/**
	 * Block output.
	 *
	 * @param array<string,mixed> $attributes Attributes.
	 * @param string              $content    Content.
	 * @param \WP_Block           $block      Block.
	 */
	public function render_block( $attributes, $content, $block ): string {
		$id   = absint( $attributes['productId'] ?? 0 );
		$html = $this->html_for_id( $id ? $id : absint( $block->context['postId'] ?? 0 ) );
		return '' === $html ? '' : '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
	}

	/**
	 * Adds the message of each variation, since a virtual one has no batch.
	 *
	 * @param array<string,mixed>   $data      Data sent to the browser.
	 * @param \WC_Product           $product   Parent product.
	 * @param \WC_Product_Variation $variation Variation.
	 * @return array<string,mixed>
	 */
	public function add_variation_text( $data, $product, $variation ) {
		$state = $this->state( $variation );
		if ( is_array( $data ) ) {
			$data['batchtempo_text'] = $state['text'];
		}
		return $data;
	}

	/**
	 * Public availability of a product.
	 *
	 * @param \WC_Product $product Product.
	 * @return array{applies:bool,text:string,dispatch_date:?string,delivery_date:?string,valid_until:?int}
	 */
	public function state( \WC_Product $product ): array {
		$state    = array(
			'applies'       => false,
			'text'          => '',
			'dispatch_date' => null,
			'delivery_date' => null,
			'valid_until'   => null,
		);
		$calendar = $this->services->eligibility->calendar_for( $product );
		if ( ! $calendar ) {
			return $state;
		}
		$state['applies'] = true;
		$cycle            = $this->services->planner->next( $calendar, $this->services->clock->request_now() );
		if ( ! $cycle ) {
			$state['text'] = __( 'No batch is available for this product right now.', 'batchtempo' );
			return $state;
		}
		$state['text']          = DateText::sentence( $cycle->dispatch_date, $cycle->delivery_date );
		$state['dispatch_date'] = $cycle->dispatch_date;
		$state['delivery_date'] = $cycle->delivery_date;
		$state['valid_until']   = $this->valid_until( $calendar, $cycle );
		return $state;
	}

	/**
	 * Last moment at which the text is right. With a minimum lead time it can change at midnight.
	 *
	 * @param \BatchTempo\Free\Infrastructure\Calendar $calendar Calendar.
	 * @param \BatchTempo\Free\Domain\Cycle            $cycle    Cycle shown.
	 */
	private function valid_until( $calendar, $cycle ): int {
		$until = $cycle->cutoff->getTimestamp();
		if ( $calendar->schedule->min_lead_days > 0 ) {
			$midnight = $this->services->clock->request_now()->setTimezone( new \DateTimeZone( $calendar->schedule->timezone ) )->modify( 'tomorrow' );
			$until    = min( $until, $midnight->getTimestamp() );
		}
		return $until;
	}

	/**
	 * HTML for a product ID. Only published products.
	 *
	 * @param int $id Product ID, or 0 for the current one.
	 */
	private function html_for_id( int $id ): string {
		$product = wc_get_product( $id ? $id : get_the_ID() );
		return $product instanceof \WC_Product && 'publish' === $product->get_status() ? $this->html( $product ) : '';
	}

	/**
	 * Escaped message. The script refreshes it if a cached page outlives the cutoff.
	 *
	 * @param \WC_Product $product Product.
	 */
	private function html( \WC_Product $product ): string {
		$state = $this->state( $product );
		if ( ! $state['applies'] ) {
			return '';
		}
		wp_enqueue_style( 'batchtempo-store' );
		wp_enqueue_script( 'batchtempo-product' );
		return sprintf(
			'<p class="batchtempo-date" data-batchtempo-until="%1$s" data-batchtempo-url="%2$s" aria-live="polite">%3$s</p>',
			esc_attr( (string) $state['valid_until'] ),
			esc_url( rest_url( 'batchtempo/v1/availability/' . $product->get_id() ) ),
			esc_html( $state['text'] )
		);
	}
}
