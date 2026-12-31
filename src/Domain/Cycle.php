<?php
/**
 * One occurrence of a schedule.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Domain;

/**
 * The cutoff is an instant. The other dates are civil dates without a time.
 */
final class Cycle {

	/**
	 * Constructor.
	 *
	 * @param \DateTimeImmutable $cutoff          Cutoff instant, in the schedule timezone.
	 * @param string             $production_date Y-m-d.
	 * @param string             $dispatch_date   Y-m-d.
	 * @param string|null        $delivery_date   Y-m-d, or null when the merchant states no delivery date.
	 */
	public function __construct(
		public readonly \DateTimeImmutable $cutoff,
		public readonly string $production_date,
		public readonly string $dispatch_date,
		public readonly ?string $delivery_date
	) {}

	/**
	 * Identity within a calendar. Equal dates give the same batch even after an edit;
	 * different dates never reuse a batch that already has promises attached.
	 */
	public function key(): string {
		return implode(
			'_',
			array(
				$this->cutoff_utc()->format( 'Ymd\THi' ),
				str_replace( '-', '', $this->production_date ),
				str_replace( '-', '', $this->dispatch_date ),
				null === $this->delivery_date ? '0' : str_replace( '-', '', $this->delivery_date ),
			)
		);
	}

	/**
	 * Cutoff in UTC.
	 */
	public function cutoff_utc(): \DateTimeImmutable {
		return $this->cutoff->setTimezone( new \DateTimeZone( 'UTC' ) );
	}
}
