<?php
/**
 * Plugin lifecycle.
 *
 * @package DevFixture\OptionRevisions
 */

namespace DevFixture\OptionRevisions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use DevFixture\OptionRevisions\Database\Schema;
use DevFixture\OptionRevisions\Maintenance\RetentionService;
use DevFixture\OptionRevisions\Discovery\Crawler;
/** Plugin lifecycle. */
final class Activator {
	/**
	 * Validate the environment and initialize the current site.
	 *
	 * @return void Nothing.
	 */
	public static function activate(): void {
		if ( version_compare( PHP_VERSION, '8.4', '<' ) || version_compare( get_bloginfo( 'version' ), '6.2', '<' ) ) {
			wp_die( esc_html__( 'Option Revisions requires WordPress 6.2 and PHP 8.4 or later.', 'devfixture-option-revisions' ) );
		}

		if ( ! self::site() ) {
			wp_die( esc_html__( 'Option Revisions could not create its database tables.', 'devfixture-option-revisions' ) );
		}

		// Network sites are initialized lazily, without enumerating sites or snapshotting options.
		( new Crawler() )->request();
	}

	/**
	 * Install site-local tables and conservative settings without scanning options.
	 *
	 * @return bool Operation result.
	 */
	public static function site(): bool {
		if ( ! Schema::install() ) {
			return false;
		}

		add_option( Settings::KEY, Settings::defaults(), '', false );
		( new RetentionService( new Settings() ) )->schedule();
		Crawler::schedule();
		return true;
	}

	/**
	 * Unschedule plugin maintenance while preserving stored data.
	 *
	 * @param bool $network_wide Whether deactivation covers the network.
	 * @return void Nothing.
	 */
	public static function deactivate( bool $network_wide = false ): void {
		if ( $network_wide && is_multisite() ) {
			if ( Plugin::$instance ) {
				remove_action( 'switch_blog', array( Plugin::$instance, 'switch_site' ) ); }
			$offset = 0;
			do {
				$ids = get_sites(
					array(
						'fields' => 'ids',
						'number' => 100,
						'offset' => $offset,
					)
				);
				foreach ( $ids as $id ) {
					switch_to_blog( $id );
					self::clear_schedule();
					restore_current_blog(); }
				$offset += 100;
				$more    = count( $ids ) === 100;
			} while ( $more );
			return;
		}
		self::clear_schedule();
	}

	/**
	 * Remove this site's scheduled maintenance events.
	 *
	 * @return void Nothing.
	 */
	private static function clear_schedule(): void {
		wp_clear_scheduled_hook( RetentionService::HOOK );
		wp_clear_scheduled_hook( 'df_or_manual_cleanup' );
		wp_clear_scheduled_hook( Crawler::DAILY );
		wp_clear_scheduled_hook( Crawler::BATCH );
		delete_option( Crawler::JOB );
	}
}
