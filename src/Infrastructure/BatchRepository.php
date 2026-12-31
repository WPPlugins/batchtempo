<?php
/**
 * Batch storage.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Infrastructure;

use BatchTempo\Free\Domain\BatchStatus;
use BatchTempo\Free\Domain\Cycle;

/**
 * Reads and writes batches.
 */
final class BatchRepository {

	/**
	 * Returns the batch of a cycle, creating it if needed. The unique key makes it safe when two orders race.
	 *
	 * @param Calendar    $calendar Calendar.
	 * @param Cycle       $cycle    Cycle.
	 * @param BatchStatus $status   Status when created.
	 * @throws \RuntimeException When the row cannot be written.
	 */
	public function find_or_create( Calendar $calendar, Cycle $cycle, BatchStatus $status ): Batch {
		global $wpdb;
		$existing = $this->find_by_cycle( $calendar->id, $cycle->key() );
		if ( $existing ) {
			return $existing;
		}
		$now = gmdate( 'Y-m-d H:i:s' );
		// NULLIF keeps an empty delivery date as NULL.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO %i (uuid, calendar_id, cycle_key, revision, timezone, cutoff_utc, production_date, dispatch_date, delivery_date, status, created_at, updated_at)
				VALUES (%s, %d, %s, %d, %s, %s, %s, %s, NULLIF(%s, ''), %s, %s, %s)",
				Schema::table( 'batches' ),
				wp_generate_uuid4(),
				$calendar->id,
				$cycle->key(),
				$calendar->revision,
				$calendar->schedule->timezone,
				$cycle->cutoff_utc()->format( 'Y-m-d H:i:s' ),
				$cycle->production_date,
				$cycle->dispatch_date,
				(string) $cycle->delivery_date,
				$status->value,
				$now,
				$now
			)
		);
		$batch = $this->find_by_cycle( $calendar->id, $cycle->key() );
		if ( ! $batch ) {
			throw new \RuntimeException( 'Batch could not be created.' );
		}
		return $batch;
	}

	/**
	 * Batch by calendar and cycle.
	 *
	 * @param int    $calendar_id Calendar ID.
	 * @param string $key         Cycle key.
	 */
	public function find_by_cycle( int $calendar_id, string $key ): ?Batch {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE calendar_id = %d AND cycle_key = %s', Schema::table( 'batches' ), $calendar_id, $key ), ARRAY_A );
		return $row ? Batch::from_row( $row ) : null;
	}

	/**
	 * Batch by ID.
	 *
	 * @param int $id Batch ID.
	 */
	public function find( int $id ): ?Batch {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'batches' ), $id ), ARRAY_A );
		return $row ? Batch::from_row( $row ) : null;
	}

	/**
	 * Batch by UUID.
	 *
	 * @param string $uuid UUID.
	 */
	public function find_by_uuid( string $uuid ): ?Batch {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE uuid = %s', Schema::table( 'batches' ), $uuid ), ARRAY_A );
		return $row ? Batch::from_row( $row ) : null;
	}

	/**
	 * Keys of future cycles that no longer take orders, for instance closed early or cancelled.
	 *
	 * @param int                $calendar_id Calendar ID.
	 * @param \DateTimeImmutable $now         Instant.
	 * @return array<string,true>
	 */
	public function blocked_keys( int $calendar_id, \DateTimeImmutable $now ): array {
		global $wpdb;
		$keys = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT cycle_key FROM %i WHERE calendar_id = %d AND cutoff_utc > %s AND status NOT IN ('planned', 'open')",
				Schema::table( 'batches' ),
				$calendar_id,
				$now->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' )
			)
		);
		return array_fill_keys( $keys, true );
	}

	/**
	 * Changes the status only if it is still the expected one.
	 *
	 * @param int         $id   Batch ID.
	 * @param BatchStatus $from Expected status.
	 * @param BatchStatus $to   New status.
	 */
	public function change_status( int $id, BatchStatus $from, BatchStatus $to ): bool {
		global $wpdb;
		return 1 === $wpdb->query(
			$wpdb->prepare( 'UPDATE %i SET status = %s, updated_at = %s WHERE id = %d AND status = %s', Schema::table( 'batches' ), $to->value, gmdate( 'Y-m-d H:i:s' ), $id, $from->value )
		);
	}

	/**
	 * Batches still taking orders although their cutoff has passed.
	 *
	 * @param \DateTimeImmutable $now   Instant.
	 * @param int                $limit Maximum rows.
	 * @return list<Batch>
	 */
	public function past_cutoff( \DateTimeImmutable $now, int $limit = 50 ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM %i WHERE status IN ('planned', 'open') AND cutoff_utc <= %s ORDER BY cutoff_utc LIMIT %d", Schema::table( 'batches' ), $now->format( 'Y-m-d H:i:s' ), $limit ),
			ARRAY_A
		);
		return array_map( Batch::from_row( ... ), $rows );
	}

	/**
	 * Page of batches with unit and order counts.
	 *
	 * @param array{status?:string,calendar?:int,from?:string,to?:string,paged?:int,per_page?:int,order?:string} $args Filters.
	 * @return array{items:list<array{batch:Batch,units:string,orders:int,reviews:int}>,total:int}
	 */
	public function search( array $args = array() ): array {
		global $wpdb;
		$status   = BatchStatus::tryFrom( (string) ( $args['status'] ?? '' ) )->value ?? '';
		$calendar = (int) ( $args['calendar'] ?? 0 );
		$from     = \BatchTempo\Free\Domain\Schedule::parse_date( $args['from'] ?? '' ) ? $args['from'] : '1000-01-01';
		$to       = \BatchTempo\Free\Domain\Schedule::parse_date( $args['to'] ?? '' ) ? $args['to'] : '9999-12-31';
		$per_page = min( 100, max( 1, (int) ( $args['per_page'] ?? 20 ) ) );
		$offset   = ( max( 1, (int) ( $args['paged'] ?? 1 ) ) - 1 ) * $per_page;
		$table    = Schema::table( 'batches' );
		$total    = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE ( %s = '' OR status = %s ) AND ( %d = 0 OR calendar_id = %d ) AND dispatch_date BETWEEN %s AND %s", $table, $status, $status, $calendar, $calendar, $from, $to )
		);
		$prepared = 'asc' === ( $args['order'] ?? 'desc' )
			? $wpdb->prepare( "SELECT * FROM %i WHERE ( %s = '' OR status = %s ) AND ( %d = 0 OR calendar_id = %d ) AND dispatch_date BETWEEN %s AND %s ORDER BY cutoff_utc ASC, id ASC LIMIT %d OFFSET %d", $table, $status, $status, $calendar, $calendar, $from, $to, $per_page, $offset )
			: $wpdb->prepare( "SELECT * FROM %i WHERE ( %s = '' OR status = %s ) AND ( %d = 0 OR calendar_id = %d ) AND dispatch_date BETWEEN %s AND %s ORDER BY cutoff_utc DESC, id DESC LIMIT %d OFFSET %d", $table, $status, $status, $calendar, $calendar, $from, $to, $per_page, $offset );
		$rows     = $wpdb->get_results( $prepared, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared just above.
		$items    = array();
		foreach ( $rows as $row ) {
			$items[] = array( 'batch' => Batch::from_row( $row ) ) + $this->totals( (int) $row['id'] );
		}
		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * Unit, order and review counts of a batch.
	 *
	 * @param int $batch_id Batch ID.
	 * @return array{units:string,orders:int,reviews:int}
	 */
	public function totals( int $batch_id ): array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COALESCE( SUM( IF( status <> 'released', qty, 0 ) ), 0 ) AS units, COUNT( DISTINCT IF( status <> 'released', order_id, NULL ) ) AS orders, COALESCE( SUM( review_reason <> '' ), 0 ) AS reviews FROM %i WHERE batch_id = %d",
				Schema::table( 'assignments' ),
				$batch_id
			),
			ARRAY_A
		);
		return array(
			'units'   => (string) ( $row['units'] ?? '0' ),
			'orders'  => (int) ( $row['orders'] ?? 0 ),
			'reviews' => (int) ( $row['reviews'] ?? 0 ),
		);
	}
}
