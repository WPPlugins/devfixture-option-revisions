<?php
/**
 * Per-site name-only discovery cache.
 *
 * @package DevFixture\OptionRevisions
 */

namespace DevFixture\OptionRevisions\Discovery;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Discovery uses its own per-site table and batched writes.

use DevFixture\OptionRevisions\Security\ProtectedOptions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Store names only; never persist defaults or create another plugin's options. */
final class Catalog {
	/**
	 * Store a bounded batch of names, either observed or found in a scan.
	 *
	 * @param array  $names Candidate names.
	 * @param string $scan Scan identifier, or empty for runtime observations.
	 * @param string $prefix Site prefix captured when observations were made.
	 * @return bool Whether all writes succeeded.
	 */
	public static function record( array $names, string $scan = '', string $prefix = '' ): bool {
		global $wpdb;
		$table     = ( $prefix ? $prefix : $wpdb->prefix ) . 'df_or_discovered';
		$protected = new ProtectedOptions();
		$names     = array_filter( array_unique( $names ), static fn( $name ) => is_string( $name ) && ! $protected->blocked( $name ) && ! str_starts_with( $name, '_transient_' ) && ! str_starts_with( $name, '_site_transient_' ) );
		foreach ( array_chunk( $names, 100 ) as $batch ) {
			$values = array();
			foreach ( $batch as $name ) {
				$values[] = $scan ? $wpdb->prepare( '(%s,%s,NULL)', $name, $scan ) : $wpdb->prepare( "(%s,'',%s)", $name, gmdate( 'Y-m-d' ) . ' 00:00:00' );
			}
			$update = $scan ? 'code_scan=VALUES(code_scan)' : 'observed_at=VALUES(observed_at)';
			$sql    = $wpdb->prepare( 'INSERT INTO %i (option_name,code_scan,observed_at) VALUES ', $table ) . implode( ',', $values ) . ' ON DUPLICATE KEY UPDATE ' . $update;
			if ( false === $wpdb->query( $sql ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Identifiers and values prepared above; update clause is fixed.
				return false;
			}
		}
		return true;
	}

	/**
	 * Expire stale candidates only after a complete scan.
	 *
	 * @param string $scan Completed scan identifier.
	 * @return bool Whether cleanup succeeded.
	 */
	public static function finish( string $scan ): bool {
		global $wpdb;
		$table = $wpdb->prefix . 'df_or_discovered';
		if ( false === $wpdb->query( $wpdb->prepare( "UPDATE %i SET code_scan='' WHERE code_scan<>%s", $table, $scan ) ) ) {
			return false;
		}
		return false !== $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE code_scan='' AND (observed_at IS NULL OR observed_at<%s)", $table, gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) );
	}
}
