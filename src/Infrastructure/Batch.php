<?php
/**
 * Stored batch.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Infrastructure;

use BatchTempo\Free\Domain\BatchStatus;
use BatchTempo\Free\Domain\Cycle;

/**
 * Read model of a batch row.
 */
final class Batch {

	/**
	 * Constructor.
	 *
	 * @param int         $id          Row ID.
	 * @param string      $uuid        Public identifier.
	 * @param int         $calendar_id Calendar ID.
	 * @param int         $revision    Calendar revision that created it.
	 * @param string      $timezone    Timezone of the cutoff.
	 * @param Cycle       $cycle       Dates.
	 * @param string      $cycle_key   Identity within the calendar.
	 * @param BatchStatus $status      Status.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $uuid,
		public readonly int $calendar_id,
		public readonly int $revision,
		public readonly string $timezone,
		public readonly Cycle $cycle,
		public readonly string $cycle_key,
		public readonly BatchStatus $status
	) {}

	/**
	 * From a database row.
	 *
	 * @param array<string,mixed> $row Row.
	 */
	public static function from_row( array $row ): self {
		$cutoff = new \DateTimeImmutable( (string) $row['cutoff_utc'], new \DateTimeZone( 'UTC' ) );
		return new self(
			(int) $row['id'],
			(string) $row['uuid'],
			(int) $row['calendar_id'],
			(int) $row['revision'],
			(string) $row['timezone'],
			new Cycle( $cutoff->setTimezone( new \DateTimeZone( (string) $row['timezone'] ) ), (string) $row['production_date'], (string) $row['dispatch_date'], $row['delivery_date'] ? (string) $row['delivery_date'] : null ),
			(string) $row['cycle_key'],
			BatchStatus::from( (string) $row['status'] )
		);
	}

	/** Short human reference, e.g. "L-12". */
	public function reference(): string {
		return 'L-' . $this->id;
	}
}
