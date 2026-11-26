<?php
/**
 * Observe option names without changing Options API return values.
 *
 * @package DevFixture\OptionRevisions
 */

namespace DevFixture\OptionRevisions\Discovery;

use DevFixture\OptionRevisions\Security\ProtectedOptions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** A bounded request-local buffer, partitioned by site before blog switches. */
final class Observer {
	/**
	 * Names grouped by the originating database prefix.
	 *
	 * @var array
	 */
	private array $pending = array();
	/**
	 * Total names buffered during this request.
	 *
	 * @var int
	 */
	private int $count = 0;
	/**
	 * Whether the current site's schema is available.
	 *
	 * @var bool
	 */
	public bool $enabled = false;

	/** Register a passive filter and one deferred write. */
	public function register(): void {
		add_filter( 'pre_option', array( $this, 'observe' ), 10, 2 );
		add_action( 'shutdown', array( $this, 'flush' ) );
	}

	/**
	 * Buffer names only; no Options API or database calls inside this filter.
	 *
	 * @param mixed  $pre Existing short-circuit result, which must be preserved.
	 * @param string $name Option name.
	 * @return mixed Unmodified result.
	 */
	public function observe( $pre, string $name ) {
		global $wpdb;
		if ( $this->enabled && $this->count < 500 && ! isset( $this->pending[ $wpdb->prefix ][ $name ] ) && ! ( new ProtectedOptions() )->blocked( $name ) && ! str_starts_with( $name, '_transient_' ) && ! str_starts_with( $name, '_site_transient_' ) ) {
			$this->pending[ $wpdb->prefix ][ $name ] = true;
			++$this->count;
		}
		return $pre;
	}

	/** Write each site's names to its own table, even after switch_to_blog(). */
	public function flush(): void {
		foreach ( $this->pending as $prefix => $names ) {
			Catalog::record( array_map( 'strval', array_keys( $names ) ), '', $prefix );
		}
		$this->pending = array();
	}
}
