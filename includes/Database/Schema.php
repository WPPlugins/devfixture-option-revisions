<?php
/**
 * Per-site storage schema.
 *
 * @package DevFixture\OptionRevisions
 */

namespace DevFixture\OptionRevisions\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/** Per-site storage schema. */
final class Schema {
	/** Current storage layout. */
	public const VERSION = '2';
	/**
	 * Create the current site tables and record the schema version.
	 *
	 * @return bool Operation result.
	 */
	public static function install(): bool {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}df_or_revisions (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 option_name varchar(191) NOT NULL,
 event_type varchar(20) NOT NULL,
 old_state longtext NOT NULL,
 new_state longtext NOT NULL,
 user_id bigint(20) unsigned NOT NULL DEFAULT 0,
 context varchar(30) NOT NULL,
 source varchar(191) NOT NULL DEFAULT '',
 created_at datetime NOT NULL,
 restore_of bigint(20) unsigned NOT NULL DEFAULT 0,
 metadata longtext NOT NULL,
 integrity char(64) NOT NULL,
 PRIMARY KEY  (id),
 KEY option_id (option_name,id),
 KEY option_time (option_name,created_at),
 KEY chronology (created_at,id)
) $charset;"
		);
		if ( $wpdb->last_error ) {
			return false; }
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}df_or_tracking (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 option_name varchar(191) NOT NULL,
 tracking_enabled tinyint(1) NOT NULL DEFAULT 1,
 created_at datetime NOT NULL,
 updated_at datetime NOT NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY option_name (option_name)
) $charset;"
		);
		if ( $wpdb->last_error ) {
			return false;
		}

		dbDelta(
			"CREATE TABLE {$wpdb->prefix}df_or_discovered (
 option_name varchar(191) NOT NULL,
 code_scan char(32) NOT NULL DEFAULT '',
 observed_at datetime DEFAULT NULL,
 PRIMARY KEY  (option_name)
) $charset;"
		);
		if ( $wpdb->last_error ) {
			return false;
		}

		update_option( 'df_or_schema', self::VERSION, false );
		return true;
	}
}
