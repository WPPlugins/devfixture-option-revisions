<?php
/**
 * Paginated options browser; never materializes the options table.
 *
 * @package DevFixture\OptionRevisions
 */

namespace DevFixture\OptionRevisions\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use DevFixture\OptionRevisions\Plugin;
/** Paginated options browser; never materializes the options table. */
final class OptionsPage {
	/**
	 * Receive the services required by this component.
	 *
	 * @param Plugin $p Plugin service container.
	 */
	public function __construct( private Plugin $p ) {
	}

	/**
	 * Render the authorized administration surface.
	 *
	 * @return void Nothing.
	 */
	public function render(): void {
		$search = substr( AdminController::input( 's' ), 0, 191 );
		$filter = AdminController::input( 'filter' );
		$sort   = AdminController::input( 'sort', 'name' );
		$table  = new OptionsListTable( $this->p, $search, $filter, $sort );
		$table->prepare_items();
		echo '<h2>' . esc_html__( 'Browse options', 'devfixture-option-revisions' ) . '</h2><p>' . esc_html__( 'Tracking records future Options API changes. Protected and excluded options are omitted; sensitive fields are redacted.', 'devfixture-option-revisions' ) . '</p><form method="get" class="df-or-toolbar"><input type="hidden" name="page" value="devfixture-option-revisions"><input type="hidden" name="tab" value="options"><label for="df-or-search">' . esc_html__( 'Option name', 'devfixture-option-revisions' ) . '</label> <input id="df-or-search" name="s" type="search" value="' . esc_attr( $search ) . '">';
		foreach ( array(
			'filter' => array(
				__( 'Tracking filter', 'devfixture-option-revisions' ),
				array(
					''          => __( 'All options', 'devfixture-option-revisions' ),
					'tracked'   => __( 'Tracked', 'devfixture-option-revisions' ),
					'untracked' => __( 'Untracked', 'devfixture-option-revisions' ),
				),
				$filter,
			),
			'sort'   => array(
				__( 'Sort by', 'devfixture-option-revisions' ),
				array(
					'name'     => __( 'Name', 'devfixture-option-revisions' ),
					'size'     => __( 'Largest first', 'devfixture-option-revisions' ),
					'activity' => __( 'Latest revision activity', 'devfixture-option-revisions' ),
				),
				$sort,
			),
		) as $key => $control ) {
			echo '<label for="df-or-' . esc_attr( $key ) . '">' . esc_html( $control[0] ) . '</label><select id="df-or-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '">';
			foreach ( $control[1] as $value => $label ) {
				echo '<option value="' . esc_attr( $value ) . '" ' . selected( $control[2], $value, false ) . '>' . esc_html( $label ) . '</option>';
			}

			echo '</select>';
		}

		submit_button( __( 'Filter options', 'devfixture-option-revisions' ), 'secondary', 'submit', false );
		echo '</form>';
		echo '<div id="df-or-tracking-notice" role="status" aria-live="polite" hidden></div><div id="df-or-options-results"><form method="get" class="df-or-options-list">';
		foreach ( array(
			'page'   => AdminController::SLUG,
			'tab'    => 'options',
			's'      => $search,
			'filter' => $filter,
			'sort'   => $sort,
		) as $key => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
		}
		$table->display();
		echo '</form>';
		$table->action_forms();
		echo '</div>';
		echo '<h2>' . esc_html__( 'Track an option by exact name', 'devfixture-option-revisions' ) . '</h2><p>' . esc_html__( 'You can select an option before it exists. Its first creation will be recorded.', 'devfixture-option-revisions' ) . '</p>';
		AdminController::form(
			'track',
			array(
				'enabled'       => '1',
				'return_s'      => $search,
				'return_filter' => $filter,
				'return_sort'   => $sort,
				'return_paged'  => $table->get_pagenum(),
			),
			'df-or-track-exact'
		);
		echo '<label for="df-or-option">' . esc_html__( 'Exact option name', 'devfixture-option-revisions' ) . '</label> <input type="text" required maxlength="191" id="df-or-option" name="option"> ';
		submit_button( __( 'Enable tracking', 'devfixture-option-revisions' ), 'secondary', 'submit', false );
		echo '</form>';
	}
}
