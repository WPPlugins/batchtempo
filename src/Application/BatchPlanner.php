<?php
/**
 * Chooses the batch for an order.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Application;

use BatchTempo\Free\Domain\BatchStatus;
use BatchTempo\Free\Domain\Cycle;
use BatchTempo\Free\Domain\ScheduleCalculator;
use BatchTempo\Free\Infrastructure\BatchRepository;
use BatchTempo\Free\Infrastructure\Calendar;

/**
 * Combines the calculated cycles with batches that the merchant closed or cancelled.
 */
final class BatchPlanner {

	/**
	 * Results of this request.
	 *
	 * @var array<string,Cycle|null>
	 */
	private array $cache = array();

	/**
	 * Constructor.
	 *
	 * @param ScheduleCalculator $calculator Calculator.
	 * @param BatchRepository    $batches    Batches.
	 */
	public function __construct(
		private readonly ScheduleCalculator $calculator,
		private readonly BatchRepository $batches
	) {}

	/**
	 * Next cycle that takes orders, or null if there is none within the horizon.
	 *
	 * @param Calendar           $calendar Calendar.
	 * @param \DateTimeImmutable $now      Instant.
	 * @param Demand|null        $demand   What must fit in the batch. One unit by default.
	 */
	public function next( Calendar $calendar, \DateTimeImmutable $now, ?Demand $demand = null ): ?Cycle {
		$demand  ??= new Demand();
		$cache_key = $calendar->id . '|' . $calendar->revision . '|' . $now->format( 'U.u' ) . '|' . wp_json_encode( $demand );
		if ( ! array_key_exists( $cache_key, $this->cache ) ) {
			$this->cache[ $cache_key ] = $this->available( $calendar, $now, 1, $demand )[0] ?? null;
		}
		return $this->cache[ $cache_key ];
	}

	/**
	 * Next cycles that take orders.
	 *
	 * @param Calendar           $calendar Calendar.
	 * @param \DateTimeImmutable $now      Instant.
	 * @param int                $count    How many.
	 * @param Demand|null        $demand   What must fit in the batch. One unit by default.
	 * @return list<Cycle>
	 */
	public function available( Calendar $calendar, \DateTimeImmutable $now, int $count, ?Demand $demand = null ): array {
		$demand ??= new Demand();
		$blocked = $this->batches->blocked_keys( $calendar->id, $now );
		$found   = array();
		foreach ( $this->cycles( $calendar, $now ) as $cycle ) {
			if ( isset( $blocked[ $cycle->key() ] ) || ! $this->has_room( $calendar, $cycle, $demand ) ) {
				continue;
			}
			$found[] = $cycle;
			if ( count( $found ) >= $count ) {
				break;
			}
		}
		return $found;
	}

	/**
	 * Current cycle by its dates, even if it has no room left.
	 *
	 * @param Calendar           $calendar Calendar.
	 * @param \DateTimeImmutable $now      Instant.
	 */
	public function current( Calendar $calendar, \DateTimeImmutable $now ): ?Cycle {
		return $this->next( $calendar, $now, new Demand( 0.0 ) );
	}

	/**
	 * Cycles of a calendar still open at an instant, soonest first.
	 *
	 * @param Calendar           $calendar Calendar.
	 * @param \DateTimeImmutable $now      Instant.
	 * @return \Generator<int,Cycle>
	 */
	public function cycles( Calendar $calendar, \DateTimeImmutable $now ): \Generator {
		$default = $this->calculator->upcoming( $calendar->schedule, $now );
		/**
		 * Filters the upcoming cycles of a calendar.
		 *
		 * @since 1.1.0
		 *
		 * @param iterable<Cycle>    $cycles   Cycles, soonest first. The list must end.
		 * @param Calendar           $calendar Calendar.
		 * @param \DateTimeImmutable $now      Instant.
		 */
		$cycles = apply_filters( 'batchtempo_calendar_cycles', $default, $calendar, $now );
		foreach ( is_iterable( $cycles ) ? $cycles : $default as $cycle ) {
			if ( $cycle instanceof Cycle && $now < $cycle->cutoff ) {
				yield $cycle;
			}
		}
	}

	/**
	 * Whether what is asked fits in the batch of a cycle.
	 *
	 * @param Calendar $calendar Calendar.
	 * @param Cycle    $cycle    Cycle.
	 * @param Demand   $demand   What must fit.
	 */
	public function has_room( Calendar $calendar, Cycle $cycle, Demand $demand ): bool {
		if ( $demand->units <= 0 ) {
			return true;
		}
		/**
		 * Filters whether a batch can take more. There is no limit by default.
		 *
		 * @since 1.1.0
		 *
		 * @param bool     $has_room Default true.
		 * @param Calendar $calendar Calendar.
		 * @param Cycle    $cycle    Cycle.
		 * @param Demand   $demand   What must fit.
		 */
		return (bool) apply_filters( 'batchtempo_cycle_has_room', true, $calendar, $cycle, $demand );
	}

	/**
	 * Status of a batch when created: open if it is the current cycle, planned if it is a later one.
	 *
	 * @param Calendar           $calendar Calendar.
	 * @param Cycle              $cycle    Cycle.
	 * @param \DateTimeImmutable $now      Instant.
	 */
	public function initial_status( Calendar $calendar, Cycle $cycle, \DateTimeImmutable $now ): BatchStatus {
		$next = $this->current( $calendar, $now );
		return $next && $next->key() === $cycle->key() ? BatchStatus::Open : BatchStatus::Planned;
	}

	/** Forgets cached results after a batch changes. */
	public function flush(): void {
		$this->cache = array();
	}
}
