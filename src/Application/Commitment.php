<?php
/**
 * Dates promised on an order line.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Application;

use BatchTempo\Free\Domain\Schedule;
use BatchTempo\Free\Infrastructure\Batch;

/**
 * Snapshot stored in the order item. It never changes when the calendar is edited.
 */
final class Commitment {

	public const META          = '_batchtempo_commitment';
	public const ORIGINAL_META = '_batchtempo_original_commitment';

	/**
	 * Snapshot of a batch.
	 *
	 * @param Batch              $batch Batch.
	 * @param \DateTimeImmutable $now   Instant of the promise.
	 * @return array<string,int|string|null>
	 */
	public static function from_batch( Batch $batch, \DateTimeImmutable $now ): array {
		return array(
			'version'         => 1,
			'batch_id'        => $batch->id,
			'batch_uuid'      => $batch->uuid,
			'cutoff_utc'      => $batch->cycle->cutoff_utc()->format( 'Y-m-d\TH:i:s\Z' ),
			'timezone'        => $batch->timezone,
			'production_date' => $batch->cycle->production_date,
			'dispatch_date'   => $batch->cycle->dispatch_date,
			'delivery_date'   => $batch->cycle->delivery_date,
			'revision'        => $batch->revision,
			'assigned_at'     => $now->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' ),
		);
	}

	/**
	 * Snapshot of an order line, or null if missing or damaged.
	 *
	 * @param \WC_Order_Item $item Order line.
	 * @param string         $key  Meta key.
	 * @return array<string,int|string|null>|null
	 */
	public static function get( \WC_Order_Item $item, string $key = self::META ): ?array {
		$data = $item->get_meta( $key );
		if ( ! is_array( $data ) || empty( $data['batch_uuid'] ) || ! is_string( $data['batch_uuid'] ) || ! Schedule::parse_date( $data['dispatch_date'] ?? null ) ) {
			return null;
		}
		$data['delivery_date'] = Schedule::parse_date( $data['delivery_date'] ?? null ) ? $data['delivery_date'] : null;
		return $data;
	}
}
