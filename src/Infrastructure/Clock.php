<?php
/**
 * Clock.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Infrastructure;

/**
 * Gives one instant per request, so that a checkout validated before the cutoff
 * is not assigned after it.
 */
final class Clock {

	/**
	 * Frozen instant.
	 *
	 * @var \DateTimeImmutable|null
	 */
	private ?\DateTimeImmutable $frozen = null;

	/** Instant of this request, in UTC. */
	public function request_now(): \DateTimeImmutable {
		$this->frozen ??= $this->now();
		return $this->frozen;
	}

	/** Current instant, in UTC. */
	public function now(): \DateTimeImmutable {
		/**
		 * Filters the current instant. Intended for tests.
		 *
		 * @param \DateTimeImmutable $now Current instant in UTC.
		 */
		$now = apply_filters( 'batchtempo_now', new \DateTimeImmutable( 'now', new \DateTimeZone( 'UTC' ) ) );
		return $now instanceof \DateTimeImmutable ? $now : new \DateTimeImmutable( 'now', new \DateTimeZone( 'UTC' ) );
	}

	/** Drops the frozen instant. For long-running processes. */
	public function reset(): void {
		$this->frozen = null;
	}
}
