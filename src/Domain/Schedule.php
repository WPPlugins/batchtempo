<?php
/**
 * Recurring schedule value object.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Domain;

/**
 * Validated definition of a recurring batch calendar. Contains no WordPress code.
 */
final class Schedule {

	public const MAX_OFFSET_DAYS = 90;
	public const MAX_LEAD_DAYS   = 365;

	/**
	 * Use from_array(), which validates.
	 *
	 * @param string   $anchor_date       Local date (Y-m-d) of the first real cutoff.
	 * @param int      $interval_weeks    1 or 2.
	 * @param int      $cutoff_weekday    ISO weekday, 1 (Monday) to 7 (Sunday).
	 * @param string   $cutoff_time       Local time, H:i.
	 * @param int      $production_offset Days from cutoff to production.
	 * @param int      $dispatch_offset   Days from production to dispatch.
	 * @param int|null $delivery_offset   Days from dispatch to planned delivery, or null when not stated.
	 * @param int      $min_lead_days     Minimum calendar days between order date and dispatch date.
	 * @param string   $timezone          Timezone name or offset.
	 */
	private function __construct(
		public readonly string $anchor_date,
		public readonly int $interval_weeks,
		public readonly int $cutoff_weekday,
		public readonly string $cutoff_time,
		public readonly int $production_offset,
		public readonly int $dispatch_offset,
		public readonly ?int $delivery_offset,
		public readonly int $min_lead_days,
		public readonly string $timezone
	) {}

	/**
	 * Lists invalid fields.
	 *
	 * @param array<string,mixed> $data Raw values.
	 * @return array<string,string> Field name => error code.
	 */
	public static function validate( array $data ): array {
		$errors = array();
		$anchor = self::parse_date( $data['anchor_date'] ?? null );
		if ( null === $anchor ) {
			$errors['anchor_date'] = 'invalid_date';
		}
		if ( ! in_array( self::int( $data['interval_weeks'] ?? null ), array( 1, 2 ), true ) ) {
			$errors['interval_weeks'] = 'invalid_interval';
		}
		$weekday = self::int( $data['cutoff_weekday'] ?? null );
		if ( null === $weekday || $weekday < 1 || $weekday > 7 ) {
			$errors['cutoff_weekday'] = 'invalid_weekday';
		} elseif ( null !== $anchor && (int) $anchor->format( 'N' ) !== $weekday ) {
			$errors['anchor_date'] = 'anchor_weekday_mismatch';
		}
		if ( ! is_string( $data['cutoff_time'] ?? null ) || ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/D', $data['cutoff_time'] ) ) {
			$errors['cutoff_time'] = 'invalid_time';
		}
		foreach ( array( 'production_offset', 'dispatch_offset' ) as $field ) {
			if ( ! self::in_range( $data[ $field ] ?? null, self::MAX_OFFSET_DAYS ) ) {
				$errors[ $field ] = 'invalid_offset';
			}
		}
		$delivery = $data['delivery_offset'] ?? null;
		if ( null !== $delivery && '' !== $delivery && ! self::in_range( $delivery, self::MAX_OFFSET_DAYS ) ) {
			$errors['delivery_offset'] = 'invalid_offset';
		}
		if ( ! self::in_range( $data['min_lead_days'] ?? 0, self::MAX_LEAD_DAYS ) ) {
			$errors['min_lead_days'] = 'invalid_lead';
		}
		try {
			new \DateTimeZone( is_string( $data['timezone'] ?? null ) ? $data['timezone'] : '' );
		} catch ( \Exception $e ) {
			$errors['timezone'] = 'invalid_timezone';
		}
		return $errors;
	}

	/**
	 * Builds a schedule.
	 *
	 * @param array<string,mixed> $data Raw values.
	 * @throws \InvalidArgumentException When any field is invalid.
	 */
	public static function from_array( array $data ): self {
		$errors = self::validate( $data );
		if ( $errors ) {
			throw new \InvalidArgumentException( 'Invalid schedule: ' . implode( ', ', array_keys( $errors ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Fixed field names; the domain has no WordPress code.
		}
		$delivery = $data['delivery_offset'] ?? null;
		return new self(
			(string) $data['anchor_date'],
			(int) $data['interval_weeks'],
			(int) $data['cutoff_weekday'],
			(string) $data['cutoff_time'],
			(int) $data['production_offset'],
			(int) $data['dispatch_offset'],
			null === $delivery || '' === $delivery ? null : (int) $delivery,
			(int) ( $data['min_lead_days'] ?? 0 ),
			(string) $data['timezone']
		);
	}

	/**
	 * Plain values, suitable for JSON.
	 *
	 * @return array<string,int|string|null>
	 */
	public function to_array(): array {
		return get_object_vars( $this );
	}

	/**
	 * Strictly parses a Y-m-d date.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function parse_date( mixed $value ): ?\DateTimeImmutable {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return null;
		}
		return new \DateTimeImmutable( $value . ' 00:00:00', new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * Whole number, or null.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function int( mixed $value ): ?int {
		if ( is_int( $value ) ) {
			return $value;
		}
		return is_string( $value ) && preg_match( '/^\d{1,4}$/D', $value ) ? (int) $value : null;
	}

	/**
	 * Whether a value is a whole number from 0 to $max.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $max   Upper bound.
	 */
	private static function in_range( mixed $value, int $max ): bool {
		$number = self::int( $value );
		return null !== $number && $number >= 0 && $number <= $max;
	}
}
