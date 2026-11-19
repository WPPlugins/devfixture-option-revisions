<?php
/**
 * Indexed, resumable deletion; never changes live option values.
 *
 * @package DevFixture\OptionRevisions
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom history tables and fresh concurrency checks require direct, uncached database access.


namespace DevFixture\OptionRevisions\Maintenance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use DevFixture\OptionRevisions\Settings;
/** Indexed, resumable deletion; never changes live option values. */
final class RetentionService {
	/** Component constant. */
	const HOOK = 'df_or_cleanup';
	/**
	 * Receive the services required by this component.
	 *
	 * @param Settings $settings Request-cached plugin settings.
	 */
	public function __construct( private Settings $settings ) {
	}

	/**
	 * Reconcile the hourly cleanup event with current settings.
	 *
	 * @return void Nothing.
	 */
	public function schedule(): void {
		if ( $this->settings->get()['cleanup'] && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::HOOK );
		}

		if ( ! $this->settings->get()['cleanup'] ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * Run one connection-locked cleanup batch.
	 *
	 * @return void Nothing.
	 */
	public function run(): void {
		global $wpdb;
		// A database advisory lock prevents overlapping batches; it is connection-scoped.
		$lock = 'df_or_' . md5( $wpdb->prefix . DB_NAME );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $lock ) ) ) {
			return;
		}

		try {
			$this->batch();
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/**
	 * Delete a bounded batch using indexed cursors and cutoffs.
	 *
	 * @return void Nothing.
	 */
	private function batch(): void {
		global $wpdb;
		$table  = $wpdb->prefix . 'df_or_revisions';
		$config = $this->settings->get();
		if ( ! $config['cleanup'] ) {
			return;
		}

		$remaining = 500;
		if ( $config['max_age'] ) {
			$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s ORDER BY created_at,id LIMIT 250', $table, gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS * $config['max_age'] ) ) );
			if ( false === $deleted ) {
				update_option( 'df_or_failure', gmdate( 'Y-m-d H:i:s' ), false );
				return;
			}

			$remaining -= $deleted;
		}

		$cursor = (string) get_option( 'df_or_cleanup_cursor', '' );
		$names  = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT option_name FROM %i WHERE option_name > %s ORDER BY option_name LIMIT 20', $table, $cursor ) );
		foreach ( $names as $name ) {
			$cutoff = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE option_name=%s ORDER BY id DESC LIMIT 1 OFFSET %d', $table, $name, $config['max_revisions'] - 1 ) );
			if ( $cutoff ) {
				$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name=%s AND id < %d ORDER BY id LIMIT %d', $table, $name, $cutoff, $remaining ) );
				if ( false === $deleted ) {
					update_option( 'df_or_failure', gmdate( 'Y-m-d H:i:s' ), false );
					return;
				}

				$remaining -= $deleted;
				if ( $remaining <= 0 ) {
					break;
				}
				// Revisit this option next time until fully trimmed.
			}

			$cursor = $name;
		}

		if ( count( $names ) < 20 && $remaining > 0 ) {
			$cursor = '';
		}

		update_option( 'df_or_cleanup_cursor', $cursor, false );
	}
}
