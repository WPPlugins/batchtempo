<?php
/**
 * Settings.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Infrastructure;

/**
 * Typed access to the plugin option.
 */
final class Settings {

	public const OPTION = 'batchtempo_settings';

	public const DEFAULTS = array(
		'show_on_product'          => true,
		'delivery_text'            => '',
		'dispatch_text'            => '',
		'event_retention_days'     => 730,
		'delete_data_on_uninstall' => false,
	);

	/**
	 * All settings, with defaults.
	 *
	 * @return array{show_on_product:bool,delivery_text:string,dispatch_text:string,event_retention_days:int,delete_data_on_uninstall:bool}
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		return self::sanitize( is_array( $stored ) ? $stored + self::DEFAULTS : self::DEFAULTS );
	}

	/**
	 * Cleans raw values. A missing checkbox means off.
	 *
	 * @param array<string,mixed> $raw Raw values.
	 * @return array{show_on_product:bool,delivery_text:string,dispatch_text:string,event_retention_days:int,delete_data_on_uninstall:bool}
	 */
	public static function sanitize( array $raw ): array {
		$days = absint( $raw['event_retention_days'] ?? 0 );
		return array(
			'show_on_product'          => ! empty( $raw['show_on_product'] ),
			'delivery_text'            => mb_substr( sanitize_text_field( (string) ( $raw['delivery_text'] ?? '' ) ), 0, 200 ),
			'dispatch_text'            => mb_substr( sanitize_text_field( (string) ( $raw['dispatch_text'] ?? '' ) ), 0, 200 ),
			'event_retention_days'     => 0 === $days ? 0 : min( 3650, max( 30, $days ) ),
			'delete_data_on_uninstall' => ! empty( $raw['delete_data_on_uninstall'] ),
		);
	}
}
