<?php
/**
 * Uninstall. Keeps all data unless the merchant asked to delete it.
 *
 * @package BatchTempo
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/** Deletes this site's BatchTempo data, if so configured. Orders are never touched. */
function batchtempo_uninstall_site(): void {
	global $wpdb;
	$settings = get_option( 'batchtempo_settings' );
	if ( ! is_array( $settings ) || empty( $settings['delete_data_on_uninstall'] ) ) {
		return;
	}
	foreach ( array( 'events', 'assignments', 'batches', 'calendars' ) as $batchtempo_table ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'batchtempo_' . $batchtempo_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	foreach ( array( 'batchtempo_settings', 'batchtempo_db_version', 'batchtempo_active_since', 'batchtempo_repair_cursor' ) as $batchtempo_option ) {
		delete_option( $batchtempo_option );
	}
	foreach ( wp_roles()->role_objects as $batchtempo_role ) {
		foreach ( array( 'view_batchtempo_batches', 'edit_batchtempo_batches', 'manage_batchtempo' ) as $batchtempo_cap ) {
			$batchtempo_role->remove_cap( $batchtempo_cap );
		}
	}
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $batchtempo_site_id ) {
		switch_to_blog( $batchtempo_site_id );
		batchtempo_uninstall_site();
		restore_current_blog();
	}
} else {
	batchtempo_uninstall_site();
}
