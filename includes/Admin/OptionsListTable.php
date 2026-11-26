<?php
/**
 * Native WordPress list table for the options browser.
 *
 * @package DevFixture\OptionRevisions
 */

namespace DevFixture\OptionRevisions\Admin;

use DevFixture\OptionRevisions\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';

/** Keep pagination and responsive table behavior owned by WordPress. */
final class OptionsListTable extends \WP_List_Table {
	/**
	 * Initialize the table with the current read-only filters.
	 *
	 * @param Plugin $plugin Plugin services.
	 * @param string $search Option name search.
	 * @param string $filter Tracking status filter.
	 * @param string $sort Sort mode.
	 */
	public function __construct( private Plugin $plugin, private string $search, private string $filter, private string $sort ) {
		parent::__construct(
			array(
				'singular' => 'df-or-option',
				'plural'   => 'df-or-options',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Load only one bounded page and configure core pagination.
	 *
	 * @return void
	 */
	public function prepare_items() {
		$data                  = $this->plugin->repository->browse( $this->plugin->rules, $this->search, $this->filter, $this->sort, $this->get_pagenum() );
		$this->items           = $data['rows'];
		$this->_column_headers = array( $this->get_columns(), array(), array(), 'option_name' );
		$this->set_pagination_args(
			array(
				'total_items' => $data['total'],
				'per_page'    => 25,
			)
		);
	}

	/**
	 * Describe the existing option metadata columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'option_name' => __( 'Option / preview', 'devfixture-option-revisions' ),
			'type'        => __( 'Type', 'devfixture-option-revisions' ),
			'bytes'       => __( 'Size', 'devfixture-option-revisions' ),
			'autoload'    => __( 'Autoload', 'devfixture-option-revisions' ),
			'tracking'    => __( 'Tracking', 'devfixture-option-revisions' ),
			'revisions'   => __( 'Revisions', 'devfixture-option-revisions' ),
			'last_change' => __( 'Last recorded (UTC)', 'devfixture-option-revisions' ),
			'actions'     => __( 'Actions', 'devfixture-option-revisions' ),
		);
	}

	/**
	 * Prepare a bounded, redacted preview once per visible row.
	 *
	 * @param array $item Option metadata.
	 * @return void
	 */
	public function single_row( $item ) {
		$item['blocked'] = $this->plugin->protected_options->blocked( $item['option_name'] );
		$live            = $item['blocked'] ? null : $this->plugin->live->read( $item['option_name'] );
		$state           = is_array( $live ) ? $this->plugin->serializer->display_state( $item['option_name'], $live['state'] ) : null;
		$item['type']    = $state['type'] ?? '—';
		$item['preview'] = $state ? ( $state['exists'] ? $this->plugin->diff->text( $state['payload'] ) : __( 'Does not exist', 'devfixture-option-revisions' ) ) : __( 'Protected value — hidden', 'devfixture-option-revisions' );
		if ( is_wp_error( $live ) ) {
			$item['preview'] = $live->get_error_message();
		}
		parent::single_row( $item );
	}

	/**
	 * Render the primary column and allow core's mobile row toggle.
	 *
	 * @param array $item Option metadata and safe preview.
	 * @return string Escaped column markup.
	 */
	public function column_option_name( $item ) {
		$source = __( 'Stored in database', 'devfixture-option-revisions' );
		if ( empty( $item['present'] ) ) {
			$source = ! empty( $item['observed_at'] ) ? __( 'Not stored · Observed in use', 'devfixture-option-revisions' ) : ( ! empty( $item['code_scan'] ) ? __( 'Not stored · Found in code', 'devfixture-option-revisions' ) : __( 'Not stored · Manually selected', 'devfixture-option-revisions' ) );
		}
		return '<a href="' . esc_url( AdminController::url( 'history', array( 'option' => $item['option_name'] ) ) ) . '"><code>' . esc_html( $item['option_name'] ) . '</code></a><div class="description">' . esc_html( $source ) . '</div><div class="df-or-preview">' . esc_html( mb_substr( $item['preview'], 0, 160 ) . ( mb_strlen( $item['preview'] ) > 160 ? '…' : '' ) ) . '</div>';
	}

	/**
	 * Render metadata without exposing protected values.
	 *
	 * @param array  $item Option metadata.
	 * @param string $column_name Column key.
	 * @return string Escaped column text.
	 */
	public function column_default( $item, $column_name ) {
		$value = match ( $column_name ) {
			'bytes' => null === $item['bytes'] ? '—' : ( 0 === (int) $item['bytes'] ? '0 B' : size_format( $item['bytes'] ) ),
			'tracking' => $item['blocked'] ? __( 'Protected', 'devfixture-option-revisions' ) : ( $item['tracked'] ? __( 'Tracked', 'devfixture-option-revisions' ) : __( 'Untracked', 'devfixture-option-revisions' ) ),
			default => $item[ $column_name ] ?? '—',
		};
		return esc_html( $value );
	}

	/**
	 * Associate each mutation button with its separate POST form.
	 *
	 * @param array $item Option metadata.
	 * @return string Escaped action markup.
	 */
	public function column_actions( $item ) {
		if ( ! $this->plugin->rules->eligible( $item['option_name'] ) ) {
			return esc_html__( 'Excluded', 'devfixture-option-revisions' );
		}
		return '<button type="submit" class="button button-small" form="df-or-track-' . esc_attr( md5( $item['option_name'] ) ) . '">' . esc_html( $item['tracked'] ? __( 'Stop tracking', 'devfixture-option-revisions' ) : __( 'Track option', 'devfixture-option-revisions' ) ) . '</button>';
	}

	/**
	 * Keep POST mutations outside the GET pagination form (no nested forms).
	 *
	 * @return void
	 */
	public function action_forms(): void {
		foreach ( $this->items as $item ) {
			if ( $this->plugin->rules->eligible( $item['option_name'] ) ) {
				AdminController::form(
					'track',
					array(
						'option'        => $item['option_name'],
						'enabled'       => $item['tracked'] ? '0' : '1',
						'return_s'      => $this->search,
						'return_filter' => $this->filter,
						'return_sort'   => $this->sort,
						'return_paged'  => $this->get_pagenum(),
					),
					'df-or-track-' . md5( $item['option_name'] )
				);
				echo '</form>';
			}
		}
	}

	/**
	 * Explain an empty search using the native table empty row.
	 *
	 * @return void
	 */
	public function no_items() {
		echo esc_html__( 'No matching options. Try another name or filter.', 'devfixture-option-revisions' );
	}
}
