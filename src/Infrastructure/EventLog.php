<?php
/**
 * Audit log.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Infrastructure;

/**
 * Append-only audit log. Never store names, addresses or free text about customers.
 */
final class EventLog {

	/**
	 * Adds an event.
	 *
	 * @param string              $action   Action code.
	 * @param array<string,mixed> $details  Change, without personal data.
	 * @param int                 $batch_id Batch ID.
	 * @param int                 $order_id Order ID.
	 * @param bool                $is_auto  Whether the plugin acts on its own, whoever is logged in.
	 */
	public function add( string $action, array $details = array(), int $batch_id = 0, int $order_id = 0, bool $is_auto = false ): void {
		global $wpdb;
		$wpdb->insert(
			Schema::table( 'events' ),
			array(
				'batch_id'   => $batch_id,
				'order_id'   => $order_id,
				// A shopper checking out is not an actor worth recording.
				'actor_id'   => ! $is_auto && current_user_can( 'edit_batchtempo_batches' ) ? get_current_user_id() : 0,
				'action'     => $action,
				'details'    => (string) wp_json_encode( $details ),
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
			)
		);
	}

	/**
	 * Page of events of a batch, newest first.
	 *
	 * @param int $batch_id Batch ID.
	 * @param int $paged    Page.
	 * @param int $per_page Page size.
	 * @return array{items:list<array<string,string>>,total:int}
	 */
	public function for_batch( int $batch_id, int $paged = 1, int $per_page = 30 ): array {
		global $wpdb;
		$table = Schema::table( 'events' );
		return array(
			'items' => $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE batch_id = %d ORDER BY id DESC LIMIT %d OFFSET %d', $table, $batch_id, $per_page, ( max( 1, $paged ) - 1 ) * $per_page ), ARRAY_A ),
			'total' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE batch_id = %d', $table, $batch_id ) ),
		);
	}

	/**
	 * Deletes old events in small steps.
	 *
	 * @param int $days Retention. 0 keeps everything.
	 */
	public function prune( int $days ): void {
		global $wpdb;
		if ( $days > 0 ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s ORDER BY id LIMIT 500', Schema::table( 'events' ), gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
		}
	}
}
