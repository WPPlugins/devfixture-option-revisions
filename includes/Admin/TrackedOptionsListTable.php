<?php
/**
 * Native history index for tracked option names.
 *
 * @package DevFixture\OptionRevisions
 */

namespace DevFixture\OptionRevisions\Admin;

use DevFixture\OptionRevisions\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';

/** Browse tracked options without entering an exact name. */
final class TrackedOptionsListTable extends \WP_List_Table {
	/**
	 * Initialize the history index.
	 *
	 * @param Plugin $plugin Plugin services.
	 */
	public function __construct( private Plugin $plugin ) {
		parent::__construct(
			array(
				'singular' => 'df-or-tracked-option',
				'plural'   => 'df-or-tracked-options',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Read one page and let core generate navigation and column controls.
	 *
	 * @return void
	 */
	public function prepare_items() {
		$data                  = $this->plugin->repository->tracked_options(
			$this->plugin->rules,
			substr( AdminController::input( 's' ), 0, 191 ),
			AdminController::input( 'orderby', 'activity' ),
			AdminController::input( 'order', 'desc' ),
			$this->get_pagenum()
		);
		$this->items           = $data['rows'];
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'option_name' );
		$this->set_pagination_args(
			array(
				'total_items' => $data['total'],
				'per_page'    => 25,
			)
		);
	}

	/**
	 * Describe the index metadata.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'option_name' => __( 'Option', 'devfixture-option-revisions' ),
			'revisions'   => __( 'Revisions', 'devfixture-option-revisions' ),
			'last_change' => __( 'Last recorded (UTC)', 'devfixture-option-revisions' ),
			'present'     => __( 'Current state', 'devfixture-option-revisions' ),
		);
	}

	/**
	 * Expose only repository-supported sort fields.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'option_name' => array( 'name', false ),
			'revisions'   => array( 'revisions', true ),
			'last_change' => array( 'activity', true, '', __( 'Last recorded', 'devfixture-option-revisions' ), 'desc' ),
		);
	}

	/**
	 * Link directly to the option timeline.
	 *
	 * @param array $item Index metadata.
	 * @return string Escaped link and native row actions.
	 */
	public function column_option_name( $item ) {
		$url = AdminController::url( 'history', array( 'option' => $item['option_name'] ) );
		return '<strong><a href="' . esc_url( $url ) . '"><code>' . esc_html( $item['option_name'] ) . '</code></a></strong>' . $this->row_actions( array( 'history' => '<a href="' . esc_url( $url ) . '">' . esc_html__( 'View history', 'devfixture-option-revisions' ) . '</a>' ) );
	}

	/**
	 * Display metadata without loading saved values.
	 *
	 * @param array  $item Index metadata.
	 * @param string $column_name Column key.
	 * @return string Escaped column text.
	 */
	public function column_default( $item, $column_name ) {
		$value = match ( $column_name ) {
			'revisions' => number_format_i18n( (int) $item['revisions'] ),
			'present' => $item['present'] ? __( 'Present', 'devfixture-option-revisions' ) : __( 'Not present', 'devfixture-option-revisions' ),
			default => $item[ $column_name ] ?? '—',
		};
		return esc_html( $value );
	}

	/**
	 * Explain how to populate an empty history index.
	 *
	 * @return void
	 */
	public function no_items() {
		echo esc_html__( 'No tracked options found. Try another search or enable tracking in Options.', 'devfixture-option-revisions' );
	}
}
