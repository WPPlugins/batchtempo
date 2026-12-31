<?php
/**
 * Assigns order lines to batches.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Application;

use BatchTempo\Free\Domain\BatchStatus;
use BatchTempo\Free\Infrastructure\AssignmentRepository;
use BatchTempo\Free\Infrastructure\Batch;
use BatchTempo\Free\Infrastructure\BatchRepository;
use BatchTempo\Free\Infrastructure\Calendar;
use BatchTempo\Free\Infrastructure\CalendarRepository;
use BatchTempo\Free\Infrastructure\EventLog;

/**
 * Every method can be repeated without creating duplicates.
 */
final class BatchAssignmentService {

	public const PENDING   = 'pending';
	public const CONFIRMED = 'confirmed';
	public const RELEASED  = 'released';

	/** How long an order keeps looking for a batch while others take the places. */
	private const RESERVE_SECONDS = 10;

	/**
	 * Constructor.
	 *
	 * @param EligibilityResolver  $eligibility Eligibility.
	 * @param BatchPlanner         $planner     Planner.
	 * @param CalendarRepository   $calendars   Calendars.
	 * @param BatchRepository      $batches     Batches.
	 * @param AssignmentRepository $assignments Assignments.
	 * @param EventLog             $events      Audit log.
	 */
	public function __construct(
		private readonly EligibilityResolver $eligibility,
		private readonly BatchPlanner $planner,
		private readonly CalendarRepository $calendars,
		private readonly BatchRepository $batches,
		private readonly AssignmentRepository $assignments,
		private readonly EventLog $events
	) {}

	/**
	 * Assigns the eligible lines of an order.
	 *
	 * @param \WC_Order          $order    Order, already saved.
	 * @param \DateTimeImmutable $now      Order instant.
	 * @param bool               $refresh  Recalculate lines that already have a batch. Only for an unpaid order
	 *                                     whose shopper has just confirmed the dates again.
	 * @param list<string>|null  $accepted Cycle keys the shopper accepted, or null to skip the check.
	 * @throws NoBatchAvailable When an eligible line has no batch. Nothing is written.
	 * @throws DateNotAccepted  When a date differs from the accepted ones. Nothing is written.
	 */
	public function assign_order( \WC_Order $order, \DateTimeImmutable $now, bool $refresh = false, ?array $accepted = null ): void {
		$plan   = $this->plan( $order, $now, $refresh, $accepted );
		$cycles = array_values( array_filter( array_column( $plan, 2 ) ) );
		foreach ( $refresh ? array() : $order->get_items() as $item ) {
			$cycles[] = $this->cycle_of( $item );
		}
		$cycles = array_values( array_filter( $cycles ) );

		foreach ( $plan as list( $item, $calendar, $cycle ) ) {
			$current = Commitment::get( $item );
			if ( ! $calendar || ! $cycle ) {
				if ( $current ) {
					$item->delete_meta_data( Commitment::META );
					$item->save();
				}
				continue;
			}
			$batch   = $this->batches->find_or_create( $calendar, $cycle, $this->planner->initial_status( $calendar, $cycle, $now ) );
			$promise = Promise::dates( $batch->cycle, $cycles );
			if ( $current && $current['batch_uuid'] === $batch->uuid && array_intersect_key( $current, $promise ) !== $promise ) {
				$this->commit( $item, $batch, $now, $cycles );
			}
			if ( ! $current || $current['batch_uuid'] !== $batch->uuid ) {
				$this->commit( $item, $batch, $now, $cycles );
				$this->events->add(
					'assigned',
					array(
						'item' => $item->get_id(),
						'from' => $current['batch_uuid'] ?? null,
						'qty'  => (float) $item->get_quantity(),
					),
					$batch->id,
					$order->get_id()
				);
			}
			$this->index( $order, $item, $batch );
		}
		$this->sync_order( $order );

		/**
		 * Fires after the lines of an order have their batches.
		 *
		 * @since 0.1.0
		 *
		 * @param \WC_Order $order Order.
		 */
		do_action( 'batchtempo_order_assigned', $order );
	}

	/**
	 * Chooses the batches of an order. Lines of the same calendar go together.
	 *
	 * @param \WC_Order          $order    Order.
	 * @param \DateTimeImmutable $now      Order instant.
	 * @param bool               $refresh  Whether to include lines that already have a batch.
	 * @param list<string>|null  $accepted Cycle keys the shopper accepted, or null.
	 * @return list<array{0:\WC_Order_Item_Product,1:?Calendar,2:?\BatchTempo\Free\Domain\Cycle}>
	 * @throws NoBatchAvailable When an eligible line has no batch.
	 * @throws DateNotAccepted  When a date differs from the accepted ones.
	 */
	private function plan( \WC_Order $order, \DateTimeImmutable $now, bool $refresh, ?array $accepted ): array {
		$lines = array();
		$units = array();
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product || ( ! $refresh && Commitment::get( $item ) ) ) {
				continue;
			}
			$product  = $item->get_product();
			$calendar = $product ? $this->eligibility->calendar_for( $product ) : null;
			$lines[]  = array( $item, $calendar );
			if ( $calendar ) {
				$units[ $calendar->id ][ $item->get_id() ] = (float) $item->get_quantity();
			}
		}
		$deadline = microtime( true ) + self::RESERVE_SECONDS;
		while ( true ) {
			$plan  = array();
			$needs = array();
			foreach ( $lines as list( $item, $calendar ) ) {
				$demand = $calendar ? new Demand( array_sum( $units[ $calendar->id ] ), $order->get_id(), array_keys( $units[ $calendar->id ] ) ) : null;
				$cycle  = $calendar ? $this->planner->next( $calendar, $now, $demand ) : null;
				if ( $calendar && ! $cycle ) {
					throw new NoBatchAvailable( esc_html( $item->get_name() ) );
				}
				if ( $cycle && null !== $accepted && ! in_array( $cycle->key(), $accepted, true ) ) {
					throw new DateNotAccepted( esc_html( $item->get_name() ) );
				}
				if ( $cycle ) {
					$needs[ $calendar->id ] = array(
						'calendar' => $calendar,
						'cycle'    => $cycle,
						'demand'   => $demand,
					);
				}
				$plan[] = array( $item, $calendar, $cycle );
			}
			if ( ! $needs || $this->reserve( $order, array_values( $needs ) ) ) {
				return $plan;
			}
			// Another order has just taken the last place. Look again: each time, at least one order has gone through.
			$this->planner->flush();
			if ( microtime( true ) > $deadline ) {
				throw new NoBatchAvailable( esc_html( $lines[0][0]->get_name() ) );
			}
		}
	}

	/**
	 * Asks for the places of an order just before writing it.
	 *
	 * @param \WC_Order                  $order Order.
	 * @param list<array<string,object>> $needs Calendar, cycle and demand of each batch.
	 */
	private function reserve( \WC_Order $order, array $needs ): bool {
		/**
		 * Filters whether the batches still have room for an order. A listener that limits batches must
		 * check and reserve in one step, for all of them or none.
		 *
		 * @since 1.1.0
		 *
		 * @param bool                       $reserved Default true.
		 * @param \WC_Order                  $order    Order.
		 * @param list<array<string,object>> $needs    Calendar, cycle and demand of each batch.
		 */
		return (bool) apply_filters( 'batchtempo_reserve', true, $order, $needs );
	}

	/**
	 * Brings the units of a batch in line with the order. Every order event ends here.
	 *
	 * Paid units in a batch already in production are never changed: the line is flagged for a person to decide.
	 *
	 * @param \WC_Order $order Order.
	 */
	public function sync_order( \WC_Order $order ): void {
		foreach ( $this->assignments->for_order( $order->get_id() ) as $row ) {
			$batch = $this->batches->find( (int) $row['batch_id'] );
			if ( $batch ) {
				$this->sync_row( $row, $batch, $this->desired( $order, (int) $row['order_item_id'] ) );
			}
		}
	}

	/**
	 * Releases the lines of a permanently deleted order.
	 *
	 * @param int $order_id Order ID.
	 */
	public function release_order( int $order_id ): void {
		foreach ( $this->assignments->for_order( $order_id ) as $row ) {
			$batch = $this->batches->find( (int) $row['batch_id'] );
			if ( $batch ) {
				$this->sync_row( $row, $batch, array( self::RELEASED, 0.0 ) );
			}
		}
	}

	/**
	 * Recreates index rows from the promise stored in the order lines.
	 *
	 * @param \WC_Order $order Order.
	 * @return int Rows recreated.
	 */
	public function repair_order( \WC_Order $order ): int {
		$repaired = 0;
		foreach ( $order->get_items() as $item ) {
			$commitment = $item instanceof \WC_Order_Item_Product ? Commitment::get( $item ) : null;
			if ( ! $commitment || $this->assignments->find_by_item( $item->get_id() ) ) {
				continue;
			}
			$batch = $this->batches->find_by_uuid( (string) $commitment['batch_uuid'] );
			if ( $batch ) {
				$this->index( $order, $item, $batch );
				$this->events->add( 'repaired', array( 'item' => $item->get_id() ), $batch->id, $order->get_id() );
				++$repaired;
			}
		}
		return $repaired;
	}

	/**
	 * Batches to which a line can be moved: the next ones, and closed ones not yet in production.
	 *
	 * @param \WC_Order_Item_Product $item Order line.
	 * @param \DateTimeImmutable     $now  Instant.
	 * @return array<string,array{cycle:\BatchTempo\Free\Domain\Cycle,batch:?Batch}> Keyed by cycle key.
	 */
	public function targets( \WC_Order_Item_Product $item, \DateTimeImmutable $now ): array {
		$calendar = $this->calendar_of( $item );
		if ( ! $calendar ) {
			return array();
		}
		$targets = array();
		$demand  = new Demand( (float) $item->get_quantity(), $item->get_order_id(), array( $item->get_id() ) );
		foreach ( $this->batches->search(
			array(
				'calendar' => $calendar->id,
				'status'   => BatchStatus::Closed->value,
				'from'     => $now->setTimezone( new \DateTimeZone( $calendar->schedule->timezone ) )->format( 'Y-m-d' ),
				'order'    => 'asc',
				'per_page' => 10,
			)
		)['items'] as $found ) {
			if ( $this->planner->has_room( $calendar, $found['batch']->cycle, $demand ) ) {
				$targets[ $found['batch']->cycle_key ] = array(
					'cycle' => $found['batch']->cycle,
					'batch' => $found['batch'],
				);
			}
		}
		foreach ( $this->planner->available( $calendar, $now, 8, $demand ) as $cycle ) {
			$targets[ $cycle->key() ] = array(
				'cycle' => $cycle,
				'batch' => $this->batches->find_by_cycle( $calendar->id, $cycle->key() ),
			);
		}
		return $targets;
	}

	/**
	 * Moves a line to another batch, or assigns it for the first time. The caller checks permissions.
	 *
	 * @param \WC_Order              $order      Order.
	 * @param \WC_Order_Item_Product $item       Line of that order.
	 * @param string                 $cycle_key  Key returned by targets().
	 * @param \DateTimeImmutable     $now        Instant.
	 * @return Batch|\WP_Error New batch.
	 */
	public function reschedule( \WC_Order $order, \WC_Order_Item_Product $item, string $cycle_key, \DateTimeImmutable $now ): Batch|\WP_Error {
		if ( $item->get_order_id() !== $order->get_id() ) {
			return new \WP_Error( 'batchtempo_wrong_order', __( 'This line does not belong to the order.', 'batchtempo' ) );
		}
		$calendar = $this->calendar_of( $item );
		$target   = $this->targets( $item, $now )[ $cycle_key ] ?? null;
		if ( ! $calendar || ! $target ) {
			return new \WP_Error( 'batchtempo_batch_unavailable', __( 'That batch is no longer available. Choose another date.', 'batchtempo' ) );
		}
		$current = Commitment::get( $item );
		$source  = $current ? $this->batches->find_by_uuid( (string) $current['batch_uuid'] ) : null;
		if ( $source && BatchStatus::Dispatched === $source->status ) {
			return new \WP_Error( 'batchtempo_already_dispatched', __( 'This line was already dispatched and cannot be moved.', 'batchtempo' ) );
		}
		$need = array(
			'calendar' => $calendar,
			'cycle'    => $target['cycle'],
			'demand'   => new Demand( (float) $item->get_quantity(), $order->get_id(), array( $item->get_id() ) ),
		);
		if ( ! $this->reserve( $order, array( $need ) ) ) {
			return new \WP_Error( 'batchtempo_batch_unavailable', __( 'That batch is no longer available. Choose another date.', 'batchtempo' ) );
		}
		$batch = $target['batch'] ?? $this->batches->find_or_create( $calendar, $target['cycle'], $this->planner->initial_status( $calendar, $target['cycle'], $now ) );
		if ( $source && $source->id === $batch->id ) {
			return $batch;
		}
		if ( $current && ! $item->get_meta( Commitment::ORIGINAL_META ) ) {
			$item->update_meta_data( Commitment::ORIGINAL_META, $current );
		}
		$this->commit( $item, $batch, $now, array( $batch->cycle ) );
		$this->index( $order, $item, $batch );
		$details = array(
			'item'          => $item->get_id(),
			'from_batch'    => $source?->id,
			'to_batch'      => $batch->id,
			'from_dispatch' => $current['dispatch_date'] ?? null,
			'to_dispatch'   => $batch->cycle->dispatch_date,
			'from_status'   => $source?->status->value,
		);
		if ( $source ) {
			$this->events->add( 'moved_out', $details, $source->id, $order->get_id() );
		}
		$this->events->add( $source ? 'moved_in' : 'assigned_manually', $details, $batch->id, $order->get_id() );

		/**
		 * Fires after an order line changes batch.
		 *
		 * @since 0.1.0
		 *
		 * @param \WC_Order              $order  Order.
		 * @param \WC_Order_Item_Product $item   Order line.
		 * @param Batch                  $batch  New batch.
		 * @param Batch|null             $source Previous batch.
		 */
		do_action( 'batchtempo_item_rescheduled', $order, $item, $batch, $source );
		return $batch;
	}

	/**
	 * Closes a review: "apply" takes the current order quantity, "keep" leaves the batch as it is.
	 *
	 * @param \WC_Order $order    Order.
	 * @param int       $item_id  Order line ID.
	 * @param string    $decision "apply" or "keep".
	 */
	public function resolve_review( \WC_Order $order, int $item_id, string $decision ): bool {
		$row = $this->assignments->find_by_item( $item_id );
		if ( ! $row || (int) $row['order_id'] !== $order->get_id() || '' === $row['review_reason'] ) {
			return false;
		}
		list( $status, $qty ) = $this->desired( $order, $item_id );
		$data                 = array(
			'review_reason' => '',
			'review_ack'    => $this->fingerprint( $status, $qty ),
		);
		if ( 'apply' === $decision ) {
			$data += array(
				'status' => $status,
				'qty'    => $qty,
			);
		}
		$this->assignments->update( (int) $row['id'], $data );
		$this->events->add(
			'apply' === $decision ? 'review_applied' : 'review_kept',
			array(
				'item'   => $item_id,
				'reason' => $row['review_reason'],
				'qty'    => array( (float) $row['qty'], $qty ),
			),
			(int) $row['batch_id'],
			$order->get_id()
		);
		return true;
	}

	/**
	 * Applies the wanted state to a row, or flags it.
	 *
	 * @param array<string,string>    $row     Row.
	 * @param Batch                   $batch   Batch.
	 * @param array{0:string,1:float} $desired Status and quantity.
	 */
	private function sync_row( array $row, Batch $batch, array $desired ): void {
		list( $status, $qty ) = $desired;
		$same_qty             = abs( (float) $row['qty'] - $qty ) < 0.00005;
		if ( $row['status'] === $status && $same_qty ) {
			// The difference that caused a review is gone, for example because a refund was deleted.
			if ( in_array( $row['review_reason'], array( 'changed_in_production', 'reduced_in_production' ), true ) ) {
				$this->assignments->update( (int) $row['id'], array( 'review_reason' => '' ) );
			}
			return;
		}
		$fingerprint = $this->fingerprint( $status, $qty );
		$cancelled   = BatchStatus::Cancelled === $batch->status;
		$locked      = ! $batch->status->is_adjustable() && ! $cancelled && self::CONFIRMED === $row['status'];
		if ( $locked ) {
			$reason = $qty < (float) $row['qty'] ? 'reduced_in_production' : 'changed_in_production';
			if ( $row['review_ack'] === $fingerprint || $row['review_reason'] === $reason ) {
				return;
			}
			$this->assignments->update( (int) $row['id'], array( 'review_reason' => $reason ) );
			$action = 'review_needed';
		} else {
			$review = '';
			if ( self::RELEASED !== $status ) {
				if ( $cancelled ) {
					$review = 'batch_cancelled';
				} elseif ( ! $batch->status->is_adjustable() ) {
					$review = 'joined_in_production';
				}
			}
			$this->assignments->update(
				(int) $row['id'],
				array(
					'status'        => $status,
					'qty'           => $qty,
					'review_reason' => $review,
					'review_ack'    => '',
				)
			);
			$action = 'units_synced';
		}
		$this->events->add(
			$action,
			array(
				'item'   => (int) $row['order_item_id'],
				'status' => array( $row['status'], $status ),
				'qty'    => array( (float) $row['qty'], $qty ),
			),
			$batch->id,
			(int) $row['order_id']
		);
	}

	/**
	 * Status and quantity that an order line should have in its batch.
	 *
	 * @param \WC_Order $order   Order.
	 * @param int       $item_id Order line ID.
	 * @return array{0:string,1:float}
	 */
	private function desired( \WC_Order $order, int $item_id ): array {
		$item   = $order->get_item( $item_id );
		$qty    = $item instanceof \WC_Order_Item_Product ? max( 0.0, (float) $item->get_quantity() + (float) $order->get_qty_refunded_for_item( $item_id ) ) : 0.0;
		$status = $this->status_for( $order );
		return $qty > 0 && self::RELEASED !== $status ? array( $status, $qty ) : array( self::RELEASED, 0.0 );
	}

	/**
	 * Assignment status that corresponds to an order status.
	 *
	 * @param \WC_Order $order Order.
	 */
	private function status_for( \WC_Order $order ): string {
		$status = match ( $order->get_status() ) {
			'processing', 'on-hold', 'completed' => self::CONFIRMED,
			'cancelled', 'refunded', 'failed', 'trash', 'checkout-draft', 'auto-draft' => self::RELEASED,
			'pending' => self::PENDING,
			default => $order->is_paid() ? self::CONFIRMED : self::PENDING,
		};
		/**
		 * Filters how an order counts in its batch: "pending", "confirmed" or "released".
		 *
		 * @since 0.1.0
		 *
		 * @param string    $status Status.
		 * @param \WC_Order $order  Order.
		 */
		$filtered = apply_filters( 'batchtempo_assignment_status', $status, $order );
		return in_array( $filtered, array( self::PENDING, self::CONFIRMED, self::RELEASED ), true ) ? $filtered : $status;
	}

	/**
	 * Calendar of a line: the one of its batch, or else the one of its product.
	 *
	 * @param \WC_Order_Item_Product $item Order line.
	 */
	private function calendar_of( \WC_Order_Item_Product $item ): ?Calendar {
		$commitment = Commitment::get( $item );
		$batch      = $commitment ? $this->batches->find_by_uuid( (string) $commitment['batch_uuid'] ) : null;
		$calendar   = $batch ? $this->calendars->find( $batch->calendar_id ) : null;
		// The dates of an add-on calendar are only right while the add-on calculates them.
		if ( $calendar && ( $this->calendars->is_base( $calendar ) || has_filter( 'batchtempo_calendar_cycles' ) ) ) {
			return $calendar;
		}
		$product = $item->get_product();
		return $product ? $this->eligibility->calendar_for( $product ) : null;
	}

	/**
	 * Saves the promise in the order line.
	 *
	 * @param \WC_Order_Item_Product          $item  Order line.
	 * @param Batch                           $batch Batch.
	 * @param \DateTimeImmutable              $now   Instant.
	 * @param \BatchTempo\Free\Domain\Cycle[] $cycles Batch dates of every line of the order.
	 */
	private function commit( \WC_Order_Item_Product $item, Batch $batch, \DateTimeImmutable $now, array $cycles ): void {
		$item->update_meta_data( Commitment::META, array_merge( Commitment::from_batch( $batch, $now ), Promise::dates( $batch->cycle, $cycles ) ) );
		$item->save();
	}

	/**
	 * Batch dates of a line that already has a batch.
	 *
	 * @param \WC_Order_Item $item Order line.
	 */
	private function cycle_of( \WC_Order_Item $item ): ?\BatchTempo\Free\Domain\Cycle {
		$commitment = Commitment::get( $item );
		return $commitment ? $this->batches->find_by_uuid( (string) $commitment['batch_uuid'] )?->cycle : null;
	}

	/**
	 * Writes the index row.
	 *
	 * @param \WC_Order              $order Order.
	 * @param \WC_Order_Item_Product $item  Order line.
	 * @param Batch                  $batch Batch.
	 */
	private function index( \WC_Order $order, \WC_Order_Item_Product $item, Batch $batch ): void {
		$row = $this->assignments->find_by_item( $item->get_id() );
		if ( $row && (int) $row['batch_id'] === $batch->id ) {
			return; // sync_order() handles status and quantity.
		}
		list( $status, $qty ) = $this->desired( $order, $item->get_id() );
		$this->assignments->upsert(
			array(
				'batch_id'      => $batch->id,
				'order_id'      => $order->get_id(),
				'order_item_id' => $item->get_id(),
				'product_id'    => $item->get_product_id(),
				'variation_id'  => $item->get_variation_id(),
				'qty'           => $qty,
				'status'        => $status,
			)
		);
	}

	/**
	 * Short text that identifies a wanted state.
	 *
	 * @param string $status Status.
	 * @param float  $qty    Quantity.
	 */
	private function fingerprint( string $status, float $qty ): string {
		return $status . ':' . number_format( $qty, 4, '.', '' );
	}
}
