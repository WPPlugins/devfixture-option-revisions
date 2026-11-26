<?php
/**
 * Indexed revision storage, authenticated envelopes, bounded lists.
 *
 * @package DevFixture\OptionRevisions
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom history tables and fresh concurrency checks require direct, uncached database access.


namespace DevFixture\OptionRevisions\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use DevFixture\OptionRevisions\Revisions\RevisionSerializer;
use DevFixture\OptionRevisions\Tracking\ContextResolver;

/** Indexed revision storage, authenticated envelopes, bounded lists. */
final class RevisionRepository {
	/**
	 * Receive the services required by this component.
	 *
	 * @param RevisionSerializer $serializer Versioned snapshot codec.
	 * @param ContextResolver    $context Execution context resolver.
	 */
	public function __construct( private RevisionSerializer $serializer, private ContextResolver $context ) {
	}

	/**
	 * Persist and authenticate a revision, reporting audit write failures.
	 *
	 * @param string $name Exact option name.
	 * @param string $event Supported event type.
	 * @param array  $old Previous captured value or state.
	 * @param array  $next_state New captured state.
	 * @param int    $restore_of Source revision ID, or zero for an ordinary change.
	 * @param array  $metadata Non-secret audit metadata.
	 *
	 * @return mixed Operation result.
	 */
	public function insert( string $name, string $event, array $old, array $next_state, int $restore_of = 0, array $metadata = array() ) {
		global $wpdb;
		$row              = array(
			'option_name' => $name,
			'event_type'  => $event,
			'old_state'   => $this->serializer->pack( $old ),
			'new_state'   => $this->serializer->pack( $next_state ),
			'user_id'     => get_current_user_id(),
			'context'     => $this->context->resolve(),
			'source'      => $restore_of ? 'Option Revisions restore' : '',
			'created_at'  => gmdate( 'Y-m-d H:i:s' ),
			'restore_of'  => $restore_of,
			'metadata'    => wp_json_encode( $metadata ),
		);
		$row['integrity'] = $this->signature( $row );
		$ok               = $wpdb->insert( $wpdb->prefix . 'df_or_revisions', $row );
		if ( false === $ok ) {
			update_option( 'df_or_failure', gmdate( 'Y-m-d H:i:s' ), false );
			return new \WP_Error( 'audit_failed', __( 'The revision could not be saved. Check database availability and storage.', 'devfixture-option-revisions' ) );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Authenticate the complete revision envelope using site-specific salts.
	 *
	 * @param array $row Database revision row.
	 *
	 * @return string Operation result.
	 */
	private function signature( array $row ): string {
		$fields = array();
		foreach ( array( 'option_name', 'event_type', 'old_state', 'new_state', 'user_id', 'context', 'source', 'created_at', 'restore_of', 'metadata' ) as $key ) {
			$fields[] = (string) $row[ $key ];
		}

		return hash_hmac( 'sha256', get_current_blog_id() . '|' . wp_json_encode( $fields ), wp_salt( 'auth' ) );
	}

	/**
	 * Check stored revision integrity before displaying its payload.
	 *
	 * @param array $row Database revision row.
	 *
	 * @return bool Operation result.
	 */
	public function valid( array $row ): bool {
		return isset( $row['integrity'] ) && hash_equals( $this->signature( $row ), $row['integrity'] );
	}

	/**
	 * Read the requested stored data.
	 *
	 * @param int    $id Stored revision identifier.
	 * @param string $name Exact option name.
	 *
	 * @return mixed Operation result.
	 */
	public function get( int $id, string $name ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}df_or_revisions WHERE id=%d AND option_name=%s", $id, $name ), ARRAY_A );
		if ( ! $row ) {
			return new \WP_Error( 'not_found', __( 'Revision not found.', 'devfixture-option-revisions' ) );
		}

		if ( ! $this->valid( $row ) ) {
			return new \WP_Error( 'corrupt', __( 'Snapshot integrity verification failed. This revision cannot be used.', 'devfixture-option-revisions' ) );
		}

		return $row;
	}

	/**
	 * Read the newest revision for one option.
	 *
	 * @param string $name Exact option name.
	 *
	 * @return mixed Operation result.
	 */
	public function latest( string $name ) {
		global $wpdb;
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}df_or_revisions WHERE option_name=%s ORDER BY id DESC LIMIT 1", $name ) );
		return $id ? $this->get( $id, $name ) : null;
	}

	/**
	 * Read one bounded timeline page without large snapshot payloads.
	 *
	 * @param string $name Exact option name.
	 * @param int    $page One-based page number.
	 *
	 * @return array Operation result.
	 */
	public function history( string $name, int $page = 1 ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( "SELECT id,option_name,event_type,user_id,context,source,created_at,restore_of,metadata FROM {$wpdb->prefix}df_or_revisions WHERE option_name=%s ORDER BY id DESC LIMIT 25 OFFSET %d", $name, ( max( 1, $page ) - 1 ) * 25 ), ARRAY_A );
	}

	/**
	 * Count historical records for one indexed option name.
	 *
	 * @param string $name Exact option name.
	 *
	 * @return int Operation result.
	 */
	public function count( string $name ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}df_or_revisions WHERE option_name=%s", $name ) );
	}

	/**
	 * Read approximate database table statistics without scanning payloads.
	 *
	 * @return array Operation result.
	 */
	public function stats(): array {
		global $wpdb;
		// Information_schema table statistics are approximate and avoid reading LONGTEXT records.
		$size = $wpdb->get_row( $wpdb->prepare( 'SELECT TABLE_ROWS AS revisions, DATA_LENGTH + INDEX_LENGTH AS bytes FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $wpdb->prefix . 'df_or_revisions' ), ARRAY_A );
		return array(
			'revisions' => (int) ( $size['revisions'] ?? 0 ),
			'bytes'     => (int) ( $size['bytes'] ?? 0 ),
		);
	}

	/**
	 * Read the ten newest events for the overview.
	 *
	 * @return array Operation result.
	 */
	public function recent(): array {
		global $wpdb;
		return $wpdb->get_results( "SELECT id,option_name,event_type,user_id,context,created_at,restore_of FROM {$wpdb->prefix}df_or_revisions ORDER BY created_at DESC,id DESC LIMIT 10", ARRAY_A );
	}

	/**
	 * List tracked names, including deleted options and future selections.
	 *
	 * @param \DevFixture\OptionRevisions\Tracking\TrackingRules $rules Tracking policy.
	 * @param string                                             $search Literal option-name search.
	 * @param string                                             $sort Allowlisted sort key.
	 * @param string                                             $direction Sort direction.
	 * @param int                                                $page One-based page number.
	 * @return array One bounded page and the matching total.
	 */
	public function tracked_options( \DevFixture\OptionRevisions\Tracking\TrackingRules $rules, string $search, string $sort, string $direction, int $page ): array {
		global $wpdb;
		// Names only: do not load live values or revision payloads for the index.
		$from   = "(SELECT option_name FROM {$wpdb->options} UNION SELECT option_name FROM {$wpdb->prefix}df_or_tracking UNION SELECT option_name FROM {$wpdb->prefix}df_or_revisions) o LEFT JOIN {$wpdb->prefix}df_or_tracking t ON t.option_name=o.option_name";
		$where  = $wpdb->prepare( 'o.option_name LIKE %s', '%' . $wpdb->esc_like( $search ) . '%' ) . ' AND ' . $rules->sql();
		$column = array(
			'name'      => 'o.option_name',
			'revisions' => 'revisions',
			'activity'  => 'last_id',
		)[ $sort ] ?? 'last_id';
		$order  = $column . ( 'asc' === $direction ? ' ASC' : ' DESC' ) . ',o.option_name ASC';
		$total  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $from WHERE $where" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed site tables and prepared policy/search predicates.
		$page   = min( max( 1, $page ), max( 1, (int) ceil( $total / 25 ) ) );
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT o.option_name,EXISTS(SELECT 1 FROM {$wpdb->options} live WHERE live.option_name=o.option_name) AS present,(SELECT COUNT(*) FROM {$wpdb->prefix}df_or_revisions r WHERE r.option_name=o.option_name) AS revisions,(SELECT MAX(id) FROM {$wpdb->prefix}df_or_revisions r WHERE r.option_name=o.option_name) AS last_id,(SELECT created_at FROM {$wpdb->prefix}df_or_revisions r WHERE r.option_name=o.option_name ORDER BY id DESC LIMIT 1) AS last_change FROM $from WHERE $where ORDER BY $order LIMIT 25 OFFSET %d", ( $page - 1 ) * 25 ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed aliases, prepared policy/search, and allowlisted ordering.
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * Query one page of options using prepared filters and allowlisted sorting.
	 *
	 * @param \DevFixture\OptionRevisions\Tracking\TrackingRules $rules Tracking eligibility service.
	 * @param string                                             $search Literal option-name search term.
	 * @param string                                             $filter Tracking status filter.
	 * @param string                                             $sort Allowlisted sort key.
	 * @param int                                                $page One-based page number.
	 *
	 * @return array Operation result.
	 */
	public function browse( \DevFixture\OptionRevisions\Tracking\TrackingRules $rules, string $search, string $filter, string $sort, int $page ): array {
		global $wpdb;
		$from    = "(SELECT option_name FROM {$wpdb->options} UNION SELECT option_name FROM {$wpdb->prefix}df_or_discovered UNION SELECT option_name FROM {$wpdb->prefix}df_or_tracking) o LEFT JOIN {$wpdb->options} live ON live.option_name=o.option_name LEFT JOIN {$wpdb->prefix}df_or_tracking t ON t.option_name=o.option_name LEFT JOIN {$wpdb->prefix}df_or_discovered d ON d.option_name=o.option_name";
		$where   = $wpdb->prepare( 'o.option_name LIKE %s', '%' . $wpdb->esc_like( $search ) . '%' ) . ' AND ' . $rules->eligibility_sql();
		$tracked = $rules->sql();
		if ( 'tracked' === $filter ) {
			$where .= ' AND ' . $tracked;
		}

		if ( 'untracked' === $filter ) {
			$where .= ' AND NOT ' . $tracked;
		}

		$order = array(
			'name'     => 'o.option_name ASC',
			'size'     => 'bytes DESC,o.option_name ASC',
			'activity' => 'last_id DESC,o.option_name ASC',
		)[ $sort ] ?? 'o.option_name ASC';
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $from WHERE $where" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed site tables and prepared predicates.
		$page  = min( max( 1, $page ), max( 1, (int) ceil( $total / 25 ) ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT o.option_name,live.autoload,LENGTH(live.option_value) AS bytes,(live.option_name IS NOT NULL) AS present,d.code_scan,d.observed_at,$tracked AS tracked,(SELECT COUNT(*) FROM {$wpdb->prefix}df_or_revisions r WHERE r.option_name=o.option_name) AS revisions,(SELECT MAX(id) FROM {$wpdb->prefix}df_or_revisions r WHERE r.option_name=o.option_name) AS last_id,(SELECT created_at FROM {$wpdb->prefix}df_or_revisions r WHERE r.option_name=o.option_name ORDER BY id DESC LIMIT 1) AS last_change FROM $from WHERE $where ORDER BY $order LIMIT 25 OFFSET %d", ( max( 1, $page ) - 1 ) * 25 ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed aliases and allowlisted order.
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}
}
