<?php
/**
 * Non-overridable exclusions.
 *
 * @package DevFixture\OptionRevisions
 */

namespace DevFixture\OptionRevisions\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/** Non-overridable exclusions. */
final class ProtectedOptions {
	/** Component constant. */
	public const NAMES = array( 'auth_key', 'secure_auth_key', 'logged_in_key', 'nonce_key', 'auth_salt', 'secure_auth_salt', 'logged_in_salt', 'nonce_salt', 'siteurl', 'home', 'active_plugins', 'template', 'stylesheet', 'admin_email', 'new_admin_email', 'users_can_register', 'default_role', 'cron', 'rewrite_rules', 'db_version', 'initial_db_version', 'uninstall_plugins', 'recently_activated', 'auto_updater.lock', 'core_updater.lock', 'site_icon' );
	/**
	 * Check non-overridable protected names.
	 *
	 * @param string $name Exact option name.
	 *
	 * @return bool Operation result.
	 */
	public function blocked( string $name ): bool {
		return '' === $name || strlen( $name ) > 191 || preg_match( '/[\x00-\x1f\x7f]/', $name ) || in_array( strtolower( $name ), self::NAMES, true ) || str_starts_with( strtolower( $name ), 'df_or_' ) || str_ends_with( strtolower( $name ), 'user_roles' ) || in_array( $name, array( 'alloptions', 'notoptions' ), true );
	}
}
