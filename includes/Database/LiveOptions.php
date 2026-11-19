<?php
/**
 * Unfiltered reads; existence never inferred from value.
 *
 * @package DevFixture\OptionRevisions
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom history tables and fresh concurrency checks require direct, uncached database access.


namespace DevFixture\OptionRevisions\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use DevFixture\OptionRevisions\Revisions\RevisionSerializer;

/** Unfiltered reads; existence never inferred from value. */
final class LiveOptions {
	/**
	 * Receive the services required by this component.
	 *
	 * @param RevisionSerializer $serializer Versioned snapshot codec.
	 */
	public function __construct( private RevisionSerializer $serializer ) {
	}

	/**
	 * Read database existence and its full value without option filters.
	 *
	 * @param string $name Exact option name.
	 *
	 * @return mixed Operation result.
	 */
	public function read( string $name ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT option_name, autoload, LENGTH(option_value) AS bytes, SHA2(option_value,256) AS digest, option_value AS value FROM {$wpdb->options} WHERE option_name = %s", $name ), ARRAY_A );
		if ( $wpdb->last_error ) {
			return new \WP_Error( 'database', __( 'The current option could not be read.', 'devfixture-option-revisions' ) );
		}

		if ( ! $row ) {
			return array(
				'state'       => $this->serializer->capture( $name, false ),
				'fingerprint' => $this->fingerprint( $name, false, '' ),
				'bytes'       => 0,
				'autoload'    => '',
			);
		}

		return array(
			'state'       => $this->serializer->from_database( $name, $row['value'] ),
			'fingerprint' => $this->fingerprint( $name, true, $row['digest'] ),
			'bytes'       => (int) $row['bytes'],
			'autoload'    => $row['autoload'],
		);
	}

	/**
	 * Bind a live-state digest to this site and option.
	 *
	 * @param string $name Exact option name.
	 * @param bool   $exists Whether the option exists independently of its value.
	 * @param string $digest SHA-256 database-value digest.
	 *
	 * @return string Operation result.
	 */
	public function fingerprint( string $name, bool $exists, string $digest ): string {
		return hash_hmac( 'sha256', get_current_blog_id() . '|' . $name . '|' . (int) $exists . '|' . $digest, wp_salt( 'auth' ) );
	}

	/**
	 * Calculate the expected database representation of a target state.
	 *
	 * @param string $name Exact option name.
	 * @param array  $state Versioned snapshot envelope.
	 *
	 * @return string Operation result.
	 */
	public function target_fingerprint( string $name, array $state ): string {
		return $this->fingerprint( $name, $state['exists'], $state['exists'] ? hash( 'sha256', (string) maybe_serialize( $this->serializer->value( $state ) ) ) : '' );
	}
}
