<?php
/**
 * Delete only explicitly opted-in site data.
 *
 * @package DevFixture\OptionRevisions
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom history tables and fresh concurrency checks require direct, uncached database access.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}


/**
 * Remove only opted-in data owned by this plugin on the current site.
 *
 * @return mixed Operation result.
 */
function df_or_uninstall_site() {
	global $wpdb;
	wp_clear_scheduled_hook( 'df_or_cleanup' );
	wp_clear_scheduled_hook( 'df_or_manual_cleanup' );
	wp_clear_scheduled_hook( 'df_or_discovery_daily' );
	wp_clear_scheduled_hook( 'df_or_discovery_batch' );
	$config = get_option( 'df_or_settings', array() );
	if ( empty( $config['uninstall'] ) ) {
		return;
	}

	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}df_or_revisions" );
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}df_or_tracking" );
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}df_or_discovered" );
	foreach ( array( 'df_or_settings', 'df_or_schema', 'df_or_failure', 'df_or_cleanup_job', 'df_or_cleanup_cursor', 'df_or_discovery_job', 'df_or_discovery_status' ) as $name ) {
		delete_option( $name );
	}

	// Only short-lived plugin notices; never touch unrelated transient data.
	$like    = $wpdb->esc_like( '_transient_df_or_notice_' ) . '%';
	$timeout = $wpdb->esc_like( '_transient_timeout_df_or_notice_' ) . '%';
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $like, $timeout ) );
}

if ( is_multisite() ) {
	$df_or_offset = 0;
	do {
		$df_or_sites = get_sites(
			array(
				'fields' => 'ids',
				'number' => 100,
				'offset' => $df_or_offset,
			)
		);
		foreach ( $df_or_sites as $df_or_site_id ) {
			switch_to_blog( $df_or_site_id );
			df_or_uninstall_site();
			restore_current_blog();
		}

		$df_or_offset += 100;
		$df_or_more    = 100 === count( $df_or_sites );
	} while ( $df_or_more );
} else {
	df_or_uninstall_site();
}
