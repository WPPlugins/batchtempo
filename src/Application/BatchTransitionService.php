<?php
/**
 * Changes batch statuses.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Application;

use BatchTempo\Free\Domain\BatchStatus;
use BatchTempo\Free\Infrastructure\AssignmentRepository;
use BatchTempo\Free\Infrastructure\BatchRepository;
use BatchTempo\Free\Infrastructure\EventLog;

/**
 * Validated and audited transitions. Orders are never changed here.
 */
final class BatchTransitionService {

	/**
	 * Constructor.
	 *
	 * @param BatchRepository      $batches     Batches.
	 * @param AssignmentRepository $assignments Assignments.
	 * @param BatchPlanner         $planner     Planner.
	 * @param EventLog             $events      Audit log.
	 */
	public function __construct(
		private readonly BatchRepository $batches,
		private readonly AssignmentRepository $assignments,
		private readonly BatchPlanner $planner,
		private readonly EventLog $events
	) {}

	/**
	 * Moves a batch to another status. Repeating the call has no effect. The caller checks permissions.
	 *
	 * @param int                $batch_id Batch ID.
	 * @param BatchStatus        $to       New status.
	 * @param \DateTimeImmutable $now      Instant.
	 * @param bool               $is_auto  Whether the plugin acts on its own.
	 * @return true|\WP_Error
	 */
	public function transition( int $batch_id, BatchStatus $to, \DateTimeImmutable $now, bool $is_auto = false ): bool|\WP_Error {
		$batch = $this->batches->find( $batch_id );
		if ( ! $batch ) {
			return new \WP_Error( 'batchtempo_batch_not_found', __( 'The batch does not exist.', 'batchtempo' ), array( 'status' => 404 ) );
		}
		if ( $batch->status === $to ) {
			return true;
		}
		if ( ! in_array( $to, $batch->status->next(), true ) ) {
			return new \WP_Error( 'batchtempo_invalid_transition', __( 'The batch cannot change to that status.', 'batchtempo' ), array( 'status' => 409 ) );
		}
		if ( BatchStatus::Open === $to && $now >= $batch->cycle->cutoff ) {
			return new \WP_Error( 'batchtempo_cutoff_passed', __( 'The cutoff has passed, so the batch cannot be reopened.', 'batchtempo' ), array( 'status' => 409 ) );
		}
		if ( ! $this->batches->change_status( $batch_id, $batch->status, $to ) ) {
			return new \WP_Error( 'batchtempo_batch_changed', __( 'Someone else has just changed this batch. Reload the page.', 'batchtempo' ), array( 'status' => 409 ) );
		}
		if ( BatchStatus::Cancelled === $to ) {
			$this->assignments->flag_batch( $batch_id, 'batch_cancelled' );
		}
		$this->planner->flush();
		$this->events->add(
			'status_changed',
			array(
				'from' => $batch->status->value,
				'to'   => $to->value,
			),
			$batch_id,
			0,
			$is_auto
		);

		/**
		 * Fires after a batch changes status.
		 *
		 * @since 0.1.0
		 *
		 * @param int         $batch_id Batch ID.
		 * @param BatchStatus $to       New status.
		 * @param BatchStatus $from     Previous status.
		 */
		do_action( 'batchtempo_batch_status_changed', $batch_id, $to, $batch->status );
		return true;
	}
}
