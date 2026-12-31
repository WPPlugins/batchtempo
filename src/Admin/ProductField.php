<?php
/**
 * Product option.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Admin;

use BatchTempo\Free\Application\EligibilityResolver;

/**
 * Checkbox that excludes a product from batches.
 */
final class ProductField {

	/** Adds the hooks. */
	public function register(): void {
		add_action( 'woocommerce_product_options_shipping', array( $this, 'render' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save' ) );
	}

	/** Checkbox in the Shipping tab. */
	public function render(): void {
		global $product_object;
		woocommerce_wp_checkbox(
			array(
				'id'          => EligibilityResolver::EXCLUDED_META,
				'label'       => __( 'Production batches', 'batchtempo' ),
				'description' => __( 'Do not assign this product to a batch', 'batchtempo' ),
				'value'       => $product_object instanceof \WC_Product ? $product_object->get_meta( EligibilityResolver::EXCLUDED_META ) : '',
			)
		);
	}

	/**
	 * Saves the checkbox. WooCommerce has already checked the nonce and the permission.
	 *
	 * @param \WC_Product $product Product.
	 */
	public function save( $product ): void {
		if ( isset( $_POST[ EligibilityResolver::EXCLUDED_META ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$product->update_meta_data( EligibilityResolver::EXCLUDED_META, 'yes' );
		} else {
			$product->delete_meta_data( EligibilityResolver::EXCLUDED_META );
		}
	}
}
