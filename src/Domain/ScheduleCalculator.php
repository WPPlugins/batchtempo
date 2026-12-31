<?php
/**
 * Deterministic cycle calculation.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Domain;

/**
 * Same schedule and instant always give the same cycles.
 */
final class ScheduleCalculator {

	/** Search limit, so an impossible rule ends in "no batch" and not in a loop. */
	public const HORIZON_CYCLES = 110;

	/**
	 * Yields the cycles still open at an instant, soonest first.
	 *
	 * @param Schedule           $schedule Schedule.
	 * @param \DateTimeImmutable $now      Order instant.
	 * @return \Generator<int,Cycle>
	 */
	public function upcoming( Schedule $schedule, \DateTimeImmutable $now ): \Generator {
		$local    = $now->setTimezone( new \DateTimeZone( $schedule->timezone ) );
		$today    = Schedule::parse_date( $local->format( 'Y-m-d' ) );
		$anchor   = Schedule::parse_date( $schedule->anchor_date );
		$period   = 7 * $schedule->interval_weeks;
		$elapsed  = (int) $anchor->diff( $today )->format( '%r%a' );
		$first    = max( 0, intdiv( $elapsed, $period ) );
		$min_date = $today->modify( "+{$schedule->min_lead_days} days" )->format( 'Y-m-d' );
		$last     = $first + self::HORIZON_CYCLES;
		for ( $n = $first; $n < $last; $n++ ) {
			$cycle = $this->cycle( $schedule, $n );
			if ( $now < $cycle->cutoff && $cycle->dispatch_date >= $min_date ) {
				yield $cycle;
			}
		}
	}

	/**
	 * First open cycles.
	 *
	 * @param Schedule           $schedule Schedule.
	 * @param \DateTimeImmutable $now      Instant.
	 * @param int                $count    How many.
	 * @return list<Cycle>
	 */
	public function preview( Schedule $schedule, \DateTimeImmutable $now, int $count = 4 ): array {
		$cycles = array();
		foreach ( $this->upcoming( $schedule, $now ) as $cycle ) {
			$cycles[] = $cycle;
			if ( count( $cycles ) >= $count ) {
				break;
			}
		}
		return $cycles;
	}

	/**
	 * Cycle number $n, where 0 is the anchor.
	 *
	 * @param Schedule $schedule Schedule.
	 * @param int      $n        Cycle number.
	 */
	public function cycle( Schedule $schedule, int $n ): Cycle {
		return $this->cycle_on( $schedule, Schedule::parse_date( $schedule->anchor_date )->modify( '+' . ( $n * 7 * $schedule->interval_weeks ) . ' days' ) );
	}

	/**
	 * Cycle whose cutoff is on a given day.
	 *
	 * @param Schedule           $schedule    Schedule: time, offsets and timezone.
	 * @param \DateTimeImmutable $cutoff_date Civil date, from Schedule::parse_date().
	 */
	public function cycle_on( Schedule $schedule, \DateTimeImmutable $cutoff_date ): Cycle {
		// Days are added to civil dates, and the local time applied last, so DST never shifts the cutoff hour.
		$production = $cutoff_date->modify( "+{$schedule->production_offset} days" );
		$dispatch   = $production->modify( "+{$schedule->dispatch_offset} days" );
		$delivery   = null === $schedule->delivery_offset ? null : $dispatch->modify( "+{$schedule->delivery_offset} days" )->format( 'Y-m-d' );
		return new Cycle(
			$this->local_instant( $cutoff_date->format( 'Y-m-d' ) . ' ' . $schedule->cutoff_time . ':00', new \DateTimeZone( $schedule->timezone ) ),
			$production->format( 'Y-m-d' ),
			$dispatch->format( 'Y-m-d' ),
			$delivery
		);
	}

	/**
	 * Instant of a local time. A time that happens twice when clocks go back resolves to the first one,
	 * whatever the PHP version does. A time skipped when clocks go forward moves on by the size of the gap.
	 *
	 * @param string        $local    Local date and time, Y-m-d H:i:s.
	 * @param \DateTimeZone $timezone Timezone.
	 */
	public function local_instant( string $local, \DateTimeZone $timezone ): \DateTimeImmutable {
		$instant = new \DateTimeImmutable( $local, $timezone );
		foreach ( array( 7200, 3600, 1800 ) as $shift ) {
			$earlier = $instant->setTimestamp( $instant->getTimestamp() - $shift );
			if ( $earlier->format( 'Y-m-d H:i:s' ) === $local ) {
				return $earlier;
			}
		}
		return $instant;
	}
}
