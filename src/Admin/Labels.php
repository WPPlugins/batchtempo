<?php
/**
 * Admin wording.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Admin;

use BatchTempo\Free\Domain\BatchStatus;

/**
 * Translated names of codes.
 */
final class Labels {

	/**
	 * Batch status.
	 *
	 * @param BatchStatus $status Status.
	 */
	public static function status( BatchStatus $status ): string {
		return match ( $status ) {
			BatchStatus::Planned      => _x( 'Planned', 'batch status', 'batchtempo' ),
			BatchStatus::Open         => _x( 'Open', 'batch status', 'batchtempo' ),
			BatchStatus::Closed       => _x( 'Closed', 'batch status', 'batchtempo' ),
			BatchStatus::InProduction => _x( 'In production', 'batch status', 'batchtempo' ),
			BatchStatus::Ready        => _x( 'Ready', 'batch status', 'batchtempo' ),
			BatchStatus::Dispatched   => _x( 'Dispatched', 'batch status', 'batchtempo' ),
			BatchStatus::Cancelled    => _x( 'Cancelled', 'batch status', 'batchtempo' ),
		};
	}

	/**
	 * Button that leads to a status, and what it will do.
	 *
	 * @param BatchStatus $status Target status.
	 * @return array{0:string,1:string}
	 */
	public static function transition( BatchStatus $status ): array {
		return match ( $status ) {
			BatchStatus::Planned, BatchStatus::Open => array( __( 'Open batch', 'batchtempo' ), __( 'New orders can join this batch until its cutoff.', 'batchtempo' ) ),
			BatchStatus::Closed       => array( __( 'Close batch', 'batchtempo' ), __( 'New orders will go to the next batch. Orders already here keep their dates.', 'batchtempo' ) ),
			BatchStatus::InProduction => array( __( 'Mark as in production', 'batchtempo' ), __( 'From now on, cancellations and refunds will not reduce the units on their own. Each one will wait for your decision.', 'batchtempo' ) ),
			BatchStatus::Ready        => array( __( 'Mark as ready', 'batchtempo' ), __( 'The batch is finished and waiting for dispatch. Order statuses do not change.', 'batchtempo' ) ),
			BatchStatus::Dispatched   => array( __( 'Mark as dispatched', 'batchtempo' ), __( 'This is the last step and cannot be undone. Order statuses do not change.', 'batchtempo' ) ),
			BatchStatus::Cancelled    => array( __( 'Cancel batch', 'batchtempo' ), __( 'This cannot be undone. Orders are not cancelled: move each one to another batch. Customers are not notified.', 'batchtempo' ) ),
		};
	}

	/**
	 * Assignment status.
	 *
	 * @param string $status Status.
	 */
	public static function assignment( string $status ): string {
		return match ( $status ) {
			'confirmed' => _x( 'Confirmed', 'order line status in a batch', 'batchtempo' ),
			'pending'   => _x( 'Awaiting payment', 'order line status in a batch', 'batchtempo' ),
			default     => _x( 'Released', 'order line status in a batch', 'batchtempo' ),
		};
	}

	/**
	 * Review reason.
	 *
	 * @param string $reason Reason code.
	 */
	public static function review( string $reason ): string {
		return match ( $reason ) {
			'reduced_in_production' => __( 'Cancelled or refunded after production started.', 'batchtempo' ),
			'changed_in_production' => __( 'Quantity changed after production started.', 'batchtempo' ),
			'joined_in_production'  => __( 'Paid or added after production started.', 'batchtempo' ),
			'batch_cancelled'       => __( 'The batch was cancelled. Move this line to another one.', 'batchtempo' ),
			default                 => '',
		};
	}

	/**
	 * Audit action.
	 *
	 * @param string $action Action code.
	 */
	public static function event( string $action ): string {
		return match ( $action ) {
			'assigned'          => __( 'Line assigned at checkout', 'batchtempo' ),
			'assigned_manually' => __( 'Line assigned by hand', 'batchtempo' ),
			'moved_in'          => __( 'Line moved here', 'batchtempo' ),
			'moved_out'         => __( 'Line moved to another batch', 'batchtempo' ),
			'units_synced'      => __( 'Units updated from the order', 'batchtempo' ),
			'review_needed'     => __( 'Change needs a decision', 'batchtempo' ),
			'review_applied'    => __( 'Change accepted', 'batchtempo' ),
			'review_kept'       => __( 'Units kept as they were', 'batchtempo' ),
			'repaired'          => __( 'Missing record restored', 'batchtempo' ),
			'status_changed'    => __( 'Batch status changed', 'batchtempo' ),
			default             => $action,
		};
	}

	/**
	 * Quantity without needless decimals.
	 *
	 * @param string|float $qty Quantity.
	 */
	public static function qty( string|float $qty ): string {
		$qty = (float) $qty;
		return number_format_i18n( $qty, floor( $qty ) === $qty ? 0 : 2 );
	}
}
