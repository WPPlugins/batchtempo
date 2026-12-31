<?php
/**
 * Assignment storage.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Infrastructure;

/**
 * Index of order lines per batch. One row per order line, enforced by a unique key.
 */
final class AssignmentRepository {

	/**
	 * Inserts or replaces the row of an order line.
	 *
	 * @param array{batch_id:int,order_id:int,order_item_id:int,product_id:int,variation_id:int,qty:float,status:string} $row Values.
	 * @throws \RuntimeException When the row cannot be written.
	 */
	public function upsert( array $row ): void {
		global $wpdb;
		$now = gmdate( 'Y-m-d H:i:s' );
		$ok  = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO %i (batch_id, order_id, order_item_id, product_id, variation_id, qty, status, review_reason, review_ack, created_at, updated_at)
				VALUES (%d, %d, %d, %d, %d, %f, %s, '', '', %s, %s)
				ON DUPLICATE KEY UPDATE batch_id = VALUES(batch_id), product_id = VALUES(product_id), variation_id = VALUES(variation_id), qty = VALUES(qty), status = VALUES(status), review_reason = '', review_ack = '', updated_at = VALUES(updated_at)",
				Schema::table( 'assignments' ),
				$row['batch_id'],
				$row['order_id'],
				$row['order_item_id'],
				$row['product_id'],
				$row['variation_id'],
				$row['qty'],
				$row['status'],
				$now,
				$now
			)
		);
		if ( false === $ok ) {
			throw new \RuntimeException( 'Assignment could not be saved.' );
		}
	}

	/**
	 * Updates some columns of a row.
	 *
	 * @param int                            $id   Row ID.
	 * @param array<string,string|int|float> $data Columns.
	 */
	public function update( int $id, array $data ): void {
		global $wpdb;
		$wpdb->update( Schema::table( 'assignments' ), $data + array( 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $id ) );
	}

	/**
	 * Row of an order line.
	 *
	 * @param int $item_id Order item ID.
	 * @return array<string,string>|null
	 */
	public function find_by_item( int $item_id ): ?array {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE order_item_id = %d', Schema::table( 'assignments' ), $item_id ), ARRAY_A );
	}

	/**
	 * Rows of an order.
	 *
	 * @param int $order_id Order ID.
	 * @return list<array<string,string>>
	 */
	public function for_order( int $order_id ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE order_id = %d ORDER BY id', Schema::table( 'assignments' ), $order_id ), ARRAY_A );
	}

	/**
	 * Page of rows of a batch. Rows to review come first.
	 *
	 * @param int $batch_id Batch ID.
	 * @param int $paged    Page.
	 * @param int $per_page Page size.
	 * @return array{items:list<array<string,string>>,total:int}
	 */
	public function for_batch( int $batch_id, int $paged = 1, int $per_page = 20 ): array {
		global $wpdb;
		$table = Schema::table( 'assignments' );
		return array(
			'items' => $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE batch_id = %d ORDER BY ( review_reason = '' ), order_id, id LIMIT %d OFFSET %d", $table, $batch_id, $per_page, ( max( 1, $paged ) - 1 ) * $per_page ), ARRAY_A ),
			'total' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE batch_id = %d', $table, $batch_id ) ),
		);
	}

	/**
	 * Units per product in a batch.
	 *
	 * @param int $batch_id Batch ID.
	 * @return list<array{product_id:string,variation_id:string,confirmed:string,pending:string}>
	 */
	public function products( int $batch_id ): array {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT product_id, variation_id, SUM( IF( status = 'confirmed', qty, 0 ) ) AS confirmed, SUM( IF( status = 'pending', qty, 0 ) ) AS pending FROM %i WHERE batch_id = %d AND status <> 'released' GROUP BY product_id, variation_id ORDER BY confirmed DESC, product_id, variation_id",
				Schema::table( 'assignments' ),
				$batch_id
			),
			ARRAY_A
		);
	}

	/**
	 * IDs of orders with a line in a batch.
	 *
	 * @param int $batch_id Batch ID.
	 * @return list<int>
	 */
	public function order_ids( int $batch_id ): array {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT order_id FROM %i WHERE batch_id = %d AND ( status <> 'released' OR review_reason <> '' )", Schema::table( 'assignments' ), $batch_id ) ) );
	}

	/**
	 * Flags every active row of a batch for review.
	 *
	 * @param int    $batch_id Batch ID.
	 * @param string $reason   Reason code.
	 */
	public function flag_batch( int $batch_id, string $reason ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET review_reason = %s, updated_at = %s WHERE batch_id = %d AND status <> 'released'", Schema::table( 'assignments' ), $reason, gmdate( 'Y-m-d H:i:s' ), $batch_id ) );
	}
}
