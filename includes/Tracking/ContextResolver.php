<?php
/**
 * Execution context is not attribution to a plugin.
 *
 * @package DevFixture\OptionRevisions
 */

namespace DevFixture\OptionRevisions\Tracking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/** Execution context is not attribution to a plugin. */
final class ContextResolver {
	/**
	 * Identify execution context without guessing the initiating plugin.
	 *
	 * @return string Operation result.
	 */
	public function resolve(): string {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return 'WP-CLI';
		}

		if ( wp_doing_cron() ) {
			return 'WP-Cron';
		}

		if ( wp_doing_ajax() ) {
			return 'AJAX';
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return 'REST API';
		}

		if ( is_admin() ) {
			return 'Admin';
		}

		return isset( $_SERVER['REQUEST_METHOD'] ) ? 'Frontend' : 'Unknown';
	}
}
