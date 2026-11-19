<?php
/**
 * Cached explicit tracking decisions.
 *
 * @package DevFixture\OptionRevisions
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom history tables and fresh concurrency checks require direct, uncached database access.


namespace DevFixture\OptionRevisions\Tracking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use DevFixture\OptionRevisions\Settings;
use DevFixture\OptionRevisions\Security\ProtectedOptions;

/** Cached explicit tracking decisions. */
final class TrackingRules {
	/**
	 * Component state.
	 *
	 * @var array
	 */
	private array $decisions = array();
	/**
	 * Receive the services required by this component.
	 *
	 * @param Settings         $settings Request-cached plugin settings.
	 * @param ProtectedOptions $protected_options Hard exclusion policy.
	 */
	public function __construct( private Settings $settings, private ProtectedOptions $protected_options ) {
	}

	/**
	 * Invalidate request-local cached decisions.
	 *
	 * @return void Nothing.
	 */
	public function clear(): void {
		$this->decisions = array();
	}

	/**
	 * Apply built-in protections and the transient policy.
	 *
	 * @param string $name Exact option name.
	 *
	 * @return bool Operation result.
	 */
	public function eligible( string $name ): bool {
		if ( $this->protected_options->blocked( $name ) ) {
			return false;
		}

		$config = $this->settings->get();
		if ( $config['transients'] && ( str_starts_with( $name, '_transient_' ) || str_starts_with( $name, '_site_transient_' ) ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Resolve a cached explicit tracking decision.
	 *
	 * @param string $name Exact option name.
	 *
	 * @return bool Operation result.
	 */
	public function tracked( string $name ): bool {
		if ( ! $this->eligible( $name ) ) {
			return false;
		}

		if ( array_key_exists( $name, $this->decisions ) ) {
			return $this->decisions[ $name ];
		}

		global $wpdb;
		$override = $wpdb->get_var( $wpdb->prepare( "SELECT tracking_enabled FROM {$wpdb->prefix}df_or_tracking WHERE option_name = %s", $name ) );
		$enabled  = null !== $override && (bool) $override;
		if ( count( $this->decisions ) >= 2000 ) {
			$this->decisions = array();
		}

		$this->decisions[ $name ] = $enabled;
		return $enabled;
	}

	/**
	 * Persist one explicit tracking decision and clear its cache.
	 *
	 * @param string $name Exact option name.
	 * @param bool   $enabled Whether the explicit selection is enabled.
	 *
	 * @return mixed Operation result.
	 */
	public function set( string $name, bool $enabled ) {
		if ( ! $this->eligible( $name ) ) {
			return new \WP_Error( 'protected', __( 'This option is protected or excluded by the transient policy.', 'devfixture-option-revisions' ) );
		}

		global $wpdb;
		$now    = gmdate( 'Y-m-d H:i:s' );
		$result = $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}df_or_tracking (option_name,tracking_enabled,created_at,updated_at) VALUES (%s,%d,%s,%s) ON DUPLICATE KEY UPDATE tracking_enabled=VALUES(tracking_enabled),updated_at=VALUES(updated_at)", $name, (int) $enabled, $now, $now ) );
		$this->clear();
		return false === $result ? new \WP_Error( 'database', __( 'Tracking settings could not be saved.', 'devfixture-option-revisions' ) ) : true;
	}

	/**
	 * Build prepared tracking predicates for fixed administration query aliases.
	 *
	 * @return string Operation result.
	 */
	public function eligibility_sql(): string {
		global $wpdb;
		$config  = $this->settings->get();
		$blocked = array_merge( ProtectedOptions::NAMES, array( 'alloptions', 'notoptions' ) );
		$parts   = array( 'LOWER(o.option_name) NOT IN (' . implode( ',', array_map( static fn( $v ) => $wpdb->prepare( '%s', $v ), $blocked ) ) . ')', 'OCTET_LENGTH(o.option_name) BETWEEN 1 AND 191', "o.option_name NOT REGEXP '[[:cntrl:]]'", $wpdb->prepare( 'LOWER(o.option_name) NOT LIKE %s', $wpdb->esc_like( 'df_or_' ) . '%' ), $wpdb->prepare( 'LOWER(o.option_name) NOT LIKE %s', '%' . $wpdb->esc_like( 'user_roles' ) ) );
		if ( $config['transients'] ) {
			foreach ( array( '_transient_', '_site_transient_' ) as $p ) {
				$parts[] = $wpdb->prepare( 'BINARY o.option_name NOT LIKE %s', $wpdb->esc_like( $p ) . '%' );
			}
		}

		return '(' . implode( ' AND ', $parts ) . ')';
	}

	/**
	 * Build tracking predicates on top of the shared eligibility policy.
	 *
	 * @return string Prepared SQL for fixed query aliases.
	 */
	public function sql(): string {
		return '(' . $this->eligibility_sql() . ' AND COALESCE(t.tracking_enabled,0) = 1)';
	}
}
