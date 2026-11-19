<?php
/**
 * Name-based redaction before persistence and presentation.
 *
 * @package DevFixture\OptionRevisions
 */

namespace DevFixture\OptionRevisions\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use DevFixture\OptionRevisions\Settings;

/** Name-based redaction before persistence and presentation. */
final class SensitiveDataPolicy {
	/**
	 * Receive the services required by this component.
	 *
	 * @param Settings $settings Request-cached plugin settings.
	 */
	public function __construct( private Settings $settings ) {
	}

	/**
	 * Match a key against built-in and configured sensitive fragments.
	 *
	 * @param string $key Field or setting identifier.
	 *
	 * @return bool Operation result.
	 */
	public function sensitive( string $key ): bool {
		$key = strtolower( str_replace( array( '-', ' ' ), '_', $key ) );
		foreach ( $this->settings->get()['sensitive'] as $pattern ) {
			if ( '' !== $pattern && false !== strpos( $key, strtolower( $pattern ) ) ) {
				return true;
			}
		}

		return false;
	}
}
