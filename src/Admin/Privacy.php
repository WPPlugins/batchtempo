<?php
/**
 * Privacy text.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Admin;

/**
 * Suggested text for the privacy policy guide.
 */
final class Privacy {

	/** Adds the hook. */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'add_text' ) );
	}

	/** Registers the text. */
	public function add_text(): void {
		wp_add_privacy_policy_content(
			'BatchTempo',
			'<p>' . esc_html__( 'BatchTempo stores the production batch and planned dates of each order line, linked to the order number. It keeps an audit log with the ID of the staff member who made each change. It does not store customer names, addresses or payment details, and it does not send data to other services.', 'batchtempo' ) . '</p>'
		);
	}
}
