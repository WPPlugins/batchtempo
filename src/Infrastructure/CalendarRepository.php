<?php
/**
 * Calendar storage.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Infrastructure;

use BatchTempo\Free\Domain\Schedule;

/**
 * Reads and writes calendars. The base calendar is the one with the lowest ID.
 */
final class CalendarRepository {

	/**
	 * Per-request cache.
	 *
	 * @var array<int,Calendar|null>
	 */
	private array $cache = array();

	/** The store-wide calendar. */
	public function base(): ?Calendar {
		if ( ! array_key_exists( 0, $this->cache ) ) {
			global $wpdb;
			$row            = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id ASC LIMIT 1', Schema::table( 'calendars' ) ), ARRAY_A );
			$this->cache[0] = $this->hydrate( $row );
		}
		return $this->cache[0];
	}

	/**
	 * Calendar by ID.
	 *
	 * @param int $id Calendar ID.
	 */
	public function find( int $id ): ?Calendar {
		if ( ! array_key_exists( $id, $this->cache ) ) {
			global $wpdb;
			$row                = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'calendars' ), $id ), ARRAY_A );
			$this->cache[ $id ] = $this->hydrate( $row );
		}
		return $this->cache[ $id ];
	}

	/**
	 * Every calendar, the base one first.
	 *
	 * @return list<Calendar>
	 */
	public function all(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id ASC', Schema::table( 'calendars' ) ), ARRAY_A );
		return array_values( array_filter( array_map( array( $this, 'hydrate' ), $rows ) ) );
	}

	/**
	 * Whether a calendar is the store-wide one.
	 *
	 * @param Calendar $calendar Calendar.
	 */
	public function is_base( Calendar $calendar ): bool {
		return $this->base()?->id === $calendar->id;
	}

	/**
	 * Creates or updates a calendar.
	 *
	 * @param Calendar|null $current Calendar to update, or null for a new one.
	 * @param Schedule      $schedule Schedule.
	 * @param string        $name     Name.
	 * @param bool          $enabled  Whether it assigns new orders.
	 * @throws \RuntimeException When the row cannot be written.
	 */
	public function save( ?Calendar $current, Schedule $schedule, string $name, bool $enabled ): Calendar {
		global $wpdb;
		$now      = gmdate( 'Y-m-d H:i:s' );
		$revision = 1;
		if ( $current ) {
			$revision = $current->revision + ( $current->schedule->to_array() === $schedule->to_array() ? 0 : 1 );
		}
		$data = array(
			'name'       => $name,
			'timezone'   => $schedule->timezone,
			'schedule'   => wp_json_encode( $schedule->to_array() ),
			'revision'   => $revision,
			'enabled'    => (int) $enabled,
			'updated_at' => $now,
		);
		if ( $current ) {
			$ok = $wpdb->update( Schema::table( 'calendars' ), $data, array( 'id' => $current->id ) );
			$id = $current->id;
		} else {
			$ok = $wpdb->insert( Schema::table( 'calendars' ), $data + array( 'created_at' => $now ) );
			$id = (int) $wpdb->insert_id;
		}
		if ( false === $ok ) {
			throw new \RuntimeException( 'Calendar could not be saved.' );
		}
		$this->cache = array();
		return new Calendar( $id, $name, $schedule, $revision, $enabled );
	}

	/**
	 * Row to object. A damaged row counts as no calendar.
	 *
	 * @param array<string,mixed>|null $row Row.
	 */
	private function hydrate( ?array $row ): ?Calendar {
		if ( ! $row ) {
			return null;
		}
		$data = json_decode( (string) $row['schedule'], true );
		if ( ! is_array( $data ) || Schedule::validate( $data ) ) {
			return null;
		}
		return new Calendar( (int) $row['id'], (string) $row['name'], Schedule::from_array( $data ), (int) $row['revision'], (bool) $row['enabled'] );
	}
}
