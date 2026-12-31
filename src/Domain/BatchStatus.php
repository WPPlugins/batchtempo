<?php
/**
 * Batch statuses.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Domain;

/**
 * Batch lifecycle. It is independent from the order status.
 */
enum BatchStatus: string {
	case Planned      = 'planned';
	case Open         = 'open';
	case Closed       = 'closed';
	case InProduction = 'in_production';
	case Ready        = 'ready';
	case Dispatched   = 'dispatched';
	case Cancelled    = 'cancelled';

	/**
	 * Allowed next statuses.
	 *
	 * @return list<self>
	 */
	public function next(): array {
		return match ( $this ) {
			self::Planned      => array( self::Open, self::Closed, self::Cancelled ),
			self::Open         => array( self::Closed, self::Cancelled ),
			self::Closed       => array( self::Open, self::InProduction, self::Cancelled ),
			self::InProduction => array( self::Ready, self::Cancelled ),
			self::Ready        => array( self::Dispatched ),
			self::Dispatched, self::Cancelled => array(),
		};
	}

	/** Whether new orders may enter. */
	public function accepts_orders(): bool {
		return self::Planned === $this || self::Open === $this;
	}

	/** Whether units can still be adjusted without a human decision. */
	public function is_adjustable(): bool {
		return $this->accepts_orders() || self::Closed === $this;
	}
}
