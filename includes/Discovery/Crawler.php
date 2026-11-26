<?php
/**
 * Resumable local source crawler, scheduled through WP-Cron.
 *
 * @package DevFixture\OptionRevisions
 */

namespace DevFixture\OptionRevisions\Discovery;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- A connection-scoped lock serializes crawler batches.
// phpcs:disable WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads local PHP as text; never executes it or accesses remote URLs.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Scan active code in small batches; cache only discovered names and progress. */
final class Crawler {
	/** Daily fresh scan. */
	public const DAILY = 'df_or_discovery_daily';
	/** Resumable batch event. */
	public const BATCH = 'df_or_discovery_batch';
	/** Non-autoloaded progress record. */
	public const JOB = 'df_or_discovery_job';
	/** Non-autoloaded summary record. */
	public const STATUS = 'df_or_discovery_status';

	/** Register callbacks; activation only schedules work, never scans. */
	public function register(): void {
		add_action( self::DAILY, array( $this, 'daily' ) );
		add_action( self::BATCH, array( $this, 'run' ) );
	}

	/**
	 * Ensure recurring work and the first scan are scheduled.
	 *
	 * @return void
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::DAILY ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::DAILY );
		}
		if ( ! get_option( self::STATUS ) || get_option( self::JOB ) ) {
			self::enqueue();
		}
	}

	/**
	 * Schedule a continuation without duplicating events.
	 *
	 * @return bool Whether work is scheduled.
	 */
	private static function enqueue(): bool {
		return (bool) wp_next_scheduled( self::BATCH ) || (bool) wp_schedule_single_event( time() + 5, self::BATCH );
	}

	/**
	 * Request an immediate fresh scan, or resume an existing one.
	 *
	 * @return bool Whether work is scheduled.
	 */
	public function request(): bool {
		if ( ! self::enqueue() ) {
			return false;
		}
		if ( ! get_option( self::JOB ) ) {
			update_option(
				self::STATUS,
				array(
					'state'   => 'queued',
					'files'   => 0,
					'skipped' => 0,
				),
				false
			);
		}
		return true;
	}

	/** Start or resume a scan at the daily interval. */
	public function daily(): void {
		$this->request();
	}

	/**
	 * Resolve active plugin and theme roots. Flat plugins scan only their file.
	 *
	 * @return array Canonical local paths.
	 */
	public static function roots(): array {
		$plugins = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$plugins = array_merge( $plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$paths = array( get_stylesheet_directory(), get_template_directory() );
		foreach ( array_unique( $plugins ) as $plugin ) {
			if ( ! is_string( $plugin ) || validate_file( $plugin ) ) {
				continue;
			}
			$paths[] = WP_PLUGIN_DIR . '/' . ( str_contains( $plugin, '/' ) ? dirname( $plugin ) : $plugin );
		}
		// MU loaders can include files from subdirectories; scan their local directory.
		if ( is_dir( WPMU_PLUGIN_DIR ) ) {
			$paths[] = WPMU_PLUGIN_DIR;
		}
		$own = realpath( dirname( __DIR__, 2 ) );
		return array_values( array_unique( array_filter( array_map( 'realpath', $paths ), static fn( $path ) => $path && $path !== $own ) ) );
	}

	/**
	 * Process at most 100 paths / two seconds, then schedule the next batch.
	 *
	 * @throws \RuntimeException On persistence failure; caught locally and reported in status.
	 *
	 * @return void
	 */
	public function run(): void {
		if ( ! function_exists( 'token_get_all' ) ) {
			update_option( self::STATUS, array( 'state' => 'unavailable' ), false );
			return;
		}
		global $wpdb;
		$lock = 'df_or_scan_' . md5( DB_NAME . $wpdb->prefix );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $lock ) ) ) {
			self::enqueue();
			return;
		}
		try {
			$job = get_option( self::JOB );
			if ( ! $job && ! in_array( get_option( self::STATUS, array() )['state'] ?? 'queued', array( 'queued', 'running' ), true ) ) {
				return;
			}
			wp_clear_scheduled_hook( self::BATCH );
			if ( ! is_array( $job ) ) {
				$roots = self::roots();
				$job   = array(
					'id'      => str_replace( '-', '', wp_generate_uuid4() ),
					'roots'   => $roots,
					'queue'   => $roots,
					'files'   => 0,
					'skipped' => 0,
					'visited' => 0,
				);
			}
			$started = microtime( true );
			for ( $step = 0; $step < 100 && $job['queue']; ++$step ) {
				if ( microtime( true ) - $started >= 2 ) {
					break;
				}
				$path = array_pop( $job['queue'] );
				++$job['visited'];
				if ( $job['visited'] > 50000 ) {
					++$job['skipped'];
					$job['queue'] = array();
					break;
				}
				$this->visit( $path, $job );
			}
			if ( $job['queue'] ) {
				if ( ! update_option( self::JOB, $job, false ) ) {
					throw new \RuntimeException( 'Unable to save scan progress.' );
				}
				update_option(
					self::STATUS,
					array(
						'state'   => 'running',
						'files'   => $job['files'],
						'skipped' => $job['skipped'],
					),
					false
				);
				if ( ! self::enqueue() ) {
					throw new \RuntimeException( 'Unable to schedule the next scan batch.' );
				}
				return;
			}
			if ( ! $job['skipped'] && ! Catalog::finish( $job['id'] ) ) {
				throw new \RuntimeException( 'Unable to refresh the discovery cache.' );
			}
			update_option(
				self::STATUS,
				array(
					'state'    => $job['skipped'] ? 'partial' : 'complete',
					'files'    => $job['files'],
					'skipped'  => $job['skipped'],
					'finished' => gmdate( 'Y-m-d H:i:s' ),
				),
				false
			);
			delete_option( self::JOB );
		} catch ( \Throwable $error ) {
			// Never expose local paths or third-party source in an administration notice.
			update_option(
				self::STATUS,
				array(
					'state'   => 'failed',
					'files'   => $job['files'] ?? 0,
					'skipped' => $job['skipped'] ?? 0,
				),
				false
			);
			delete_option( self::JOB );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/**
	 * Visit a local path, without following nested symlinks or executing code.
	 *
	 * @throws \RuntimeException On database failure, handled by the batch runner.
	 * @param string $path Queued path.
	 * @param array  $job Mutable scan progress.
	 * @return void
	 */
	private function visit( string $path, array &$job ): void {
		$real = realpath( $path );
		if ( ! $real || ! is_readable( $path ) || is_link( $path ) ) {
			++$job['skipped'];
			return;
		}
		$allowed = false;
		foreach ( $job['roots'] as $root ) {
			if ( $real === $root || str_starts_with( $real, $root . DIRECTORY_SEPARATOR ) ) {
				$allowed = true;
				break;
			}
		}
		if ( ! $allowed || realpath( dirname( __DIR__, 2 ) ) === $real ) {
			return;
		}
		if ( is_dir( $path ) ) {
			$entries = new \FilesystemIterator( $path, \FilesystemIterator::SKIP_DOTS );
			foreach ( $entries as $entry ) {
				if ( str_starts_with( $entry->getFilename(), '.' ) || in_array( strtolower( $entry->getFilename() ), array( 'node_modules', 'tests', 'test', 'fixtures' ), true ) ) {
					continue;
				}
				if ( ! $entry->isDir() && 'php' !== strtolower( $entry->getExtension() ) ) {
					continue;
				}
				if ( count( $job['queue'] ) >= 10000 ) {
					++$job['skipped'];
					break;
				}
				$job['queue'][] = $entry->getPathname();
			}
			return;
		}
		if ( 'php' !== strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) ) {
			return;
		}
		if ( filesize( $path ) > 2 * MB_IN_BYTES ) {
			++$job['skipped'];
			return;
		}
		$code = file_get_contents( $path, false, null, 0, 2 * MB_IN_BYTES + 1 );
		if ( false === $code || strlen( $code ) > 2 * MB_IN_BYTES ) {
			++$job['skipped'];
			return;
		}
		if ( ! Catalog::record( CodeParser::names( $code ), $job['id'] ) ) {
			throw new \RuntimeException( 'Unable to save discovered names.' );
		}
		++$job['files'];
	}
}
