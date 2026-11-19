<?php
/**
 * Authorization shared by every controller.
 *
 * @package DevFixture\OptionRevisions
 */

namespace DevFixture\OptionRevisions\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/** Authorization shared by every controller. */
final class AccessControl {
	/**
	 * Resolve the administrator capability through the extension filter.
	 *
	 * @return string Operation result.
	 */
	public function capability(): string {
		return (string) apply_filters( 'df_or_capability', 'manage_options' );
	}

	/**
	 * Check the current user against the configured capability.
	 *
	 * @return bool Operation result.
	 */
	public function allowed(): bool {
		return current_user_can( $this->capability() );
	}

	/**
	 * Stop unauthorized requests before rendering or mutations.
	 *
	 * @return void Nothing.
	 */
	public function enforce(): void {
		if ( ! $this->allowed() ) {
			wp_die( esc_html__( 'Permission denied.', 'devfixture-option-revisions' ), '', array( 'response' => 403 ) );
		}
	}
}
