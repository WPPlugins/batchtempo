<?php
/**
 * Database schema.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Infrastructure;

/**
 * Creates and upgrades the plugin's own tables. Safe to repeat.
 */
final class Schema {

	public const VERSION = '1';
	public const OPTION  = 'batchtempo_db_version';
	public const TABLES  = array( 'calendars', 'batches', 'assignments', 'events' );
	public const CAPS    = array( 'view_batchtempo_batches', 'edit_batchtempo_batches', 'manage_batchtempo' );

	/**
	 * Full table name.
	 *
	 * @param string $name One of self::TABLES.
	 */
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'batchtempo_' . $name;
	}

	/** Migrates when the stored version is older. */
	public static function maybe_migrate(): void {
		if ( version_compare( (string) get_option( self::OPTION, '0' ), self::VERSION, '<' ) ) {
			self::migrate();
		}
	}

	/** Creates or updates tables and capabilities. */
	public static function migrate(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$collate     = $wpdb->get_charset_collate();
		$calendars   = self::table( 'calendars' );
		$batches     = self::table( 'batches' );
		$assignments = self::table( 'assignments' );
		$events      = self::table( 'events' );
		dbDelta(
			"CREATE TABLE $calendars (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
name varchar(190) NOT NULL DEFAULT '',
timezone varchar(64) NOT NULL,
schedule longtext NOT NULL,
revision int(10) unsigned NOT NULL DEFAULT 1,
enabled tinyint(1) NOT NULL DEFAULT 1,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id)
) $collate;
CREATE TABLE $batches (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
uuid char(36) NOT NULL,
calendar_id bigint(20) unsigned NOT NULL,
cycle_key varchar(64) NOT NULL,
revision int(10) unsigned NOT NULL DEFAULT 1,
timezone varchar(64) NOT NULL,
cutoff_utc datetime NOT NULL,
production_date date NOT NULL,
dispatch_date date NOT NULL,
delivery_date date DEFAULT NULL,
status varchar(20) NOT NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY uuid (uuid),
UNIQUE KEY calendar_cycle (calendar_id,cycle_key),
KEY status_cutoff (status,cutoff_utc),
KEY dispatch_date (dispatch_date)
) $collate;
CREATE TABLE $assignments (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
batch_id bigint(20) unsigned NOT NULL,
order_id bigint(20) unsigned NOT NULL,
order_item_id bigint(20) unsigned NOT NULL,
product_id bigint(20) unsigned NOT NULL DEFAULT 0,
variation_id bigint(20) unsigned NOT NULL DEFAULT 0,
qty decimal(19,4) NOT NULL DEFAULT 0,
status varchar(20) NOT NULL,
review_reason varchar(40) NOT NULL DEFAULT '',
review_ack varchar(64) NOT NULL DEFAULT '',
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY order_item_id (order_item_id),
KEY batch_status (batch_id,status),
KEY order_id (order_id)
) $collate;
CREATE TABLE $events (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
batch_id bigint(20) unsigned NOT NULL DEFAULT 0,
order_id bigint(20) unsigned NOT NULL DEFAULT 0,
actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
action varchar(40) NOT NULL,
details text NOT NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY batch_id (batch_id,id),
KEY order_id (order_id),
KEY created_at (created_at)
) $collate;"
		);
		foreach ( self::TABLES as $name ) {
			$table = self::table( $name );
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
				return; // Leave the version unset so the next admin request retries.
			}
		}
		foreach ( array( 'administrator', 'shop_manager' ) as $role_name ) {
			$role = get_role( $role_name );
			if ( $role ) {
				foreach ( self::CAPS as $cap ) {
					$role->add_cap( $cap );
				}
			}
		}
		update_option( self::OPTION, self::VERSION, true );
	}

	/** Whether the tables are ready for use. */
	public static function is_ready(): bool {
		return version_compare( (string) get_option( self::OPTION, '0' ), self::VERSION, '>=' );
	}
}
