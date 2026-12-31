<?php
/**
 * Stored calendar.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Infrastructure;

use BatchTempo\Free\Domain\Schedule;

/**
 * A schedule with its identity and revision.
 */
final class Calendar {

	/**
	 * Constructor.
	 *
	 * @param int      $id       Row ID.
	 * @param string   $name     Name.
	 * @param Schedule $schedule Schedule.
	 * @param int      $revision Increases when the schedule changes.
	 * @param bool     $enabled  Whether it assigns new orders.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $name,
		public readonly Schedule $schedule,
		public readonly int $revision,
		public readonly bool $enabled
	) {}
}
