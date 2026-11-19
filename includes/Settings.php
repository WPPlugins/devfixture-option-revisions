<?php
/**
 * Request-cached settings.
 *
 * @package DevFixture\OptionRevisions
 */

namespace DevFixture\OptionRevisions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/** Request-cached settings. */
final class Settings {
	/** Component constant. */
	const KEY = 'df_or_settings';
	/**
	 * Component state.
	 *
	 * @var ?array
	 */
	private ?array $cache = null;
	/**
	 * Return conservative tracking and retention defaults.
	 *
	 * @return array Operation result.
	 */
	public static function defaults(): array {
		return array(
			'sensitive'     => array( 'password', 'passwd', 'secret', 'token', 'api_key', 'apikey', 'private_key', 'credential', 'authorization' ),
			'snapshot'      => true,
			'max_revisions' => 20,
			'max_age'       => 0,
			'transients'    => true,
			'cleanup'       => true,
			'uninstall'     => false,
		);
	}

	/**
	 * Read the requested stored data.
	 *
	 * @return array Operation result.
	 */
	public function get(): array {
		if ( null === $this->cache ) {
			$this->cache = array_merge( self::defaults(), array_intersect_key( (array) get_option( self::KEY, array() ), self::defaults() ) );
		}

		return $this->cache;
	}

	/**
	 * Invalidate request-local cached decisions.
	 *
	 * @return void Nothing.
	 */
	public function clear(): void {
		$this->cache = null;
	}

	/**
	 * Normalize and bound one-rule-per-line settings.
	 *
	 * @param mixed $input Untrusted input to validate.
	 *
	 * @return array Operation result.
	 */
	public static function lines( $input ): array {
		$lines = is_array( $input ) ? $input : preg_split( '/\R/', (string) $input );
		return array_slice( array_values( array_unique( array_filter( array_map( static fn( $s ) => substr( sanitize_text_field( $s ), 0, 191 ), $lines ) ) ) ), 0, 100 );
	}

	/**
	 * Validate the supported tracking and retention settings.
	 *
	 * @param array $input Untrusted input to validate.
	 *
	 * @return array Operation result.
	 */
	public function sanitize( array $input ): array {
		$out              = self::defaults();
		$out['sensitive'] = self::lines( $input['sensitive'] ?? array() );

		// Baseline secret patterns cannot be removed; administrators can extend them.
		$out['sensitive'] = array_values( array_unique( array_merge( self::defaults()['sensitive'], $out['sensitive'] ) ) );
		foreach ( array( 'snapshot', 'transients', 'cleanup', 'uninstall' ) as $key ) {
			$out[ $key ] = ! empty( $input[ $key ] );
		}

		$out['max_revisions'] = min( 1000, max( 1, absint( $input['max_revisions'] ?? 20 ) ) );
		$out['max_age']       = min( 36500, absint( $input['max_age'] ?? 0 ) );
		return $out;
	}

	/**
	 * Persist validated settings without autoloading.
	 *
	 * @param array $input Untrusted input to validate.
	 *
	 * @return bool Operation result.
	 */
	public function save( array $input ): bool {
		$out = $this->sanitize( $input );
		$ok  = get_option( self::KEY ) === $out || update_option( self::KEY, $out, false );
		$this->clear();
		return $ok;
	}
}
