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
use DevFixture\OptionRevisions\Discovery\Crawler;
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
		$this->discovery();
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

		submit_button( __( 'Filter options', 'devfixture-option-revisions' ), 'secondary', 'submit', false, array( 'id' => 'df-or-filter-submit' ) );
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
		submit_button( __( 'Enable tracking', 'devfixture-option-revisions' ), 'secondary', 'submit', false, array( 'id' => 'df-or-exact-submit' ) );
		echo '</form>';
	}

	/** Render the native discovery action and persisted scan status. */
	private function discovery(): void {
		$status = get_option( Crawler::STATUS, array() );
		$state  = $status['state'] ?? 'queued';
		$labels = array(
			'unavailable' => __( 'Code scanning requires the PHP tokenizer extension. Runtime discovery remains available.', 'devfixture-option-revisions' ),
			'queued'      => __( 'Scan queued. It will start on a subsequent site request.', 'devfixture-option-revisions' ),
			'running'     => __( 'Scan in progress. Reload this page to see updated results.', 'devfixture-option-revisions' ),
			'complete'    => __( 'Scan complete.', 'devfixture-option-revisions' ),
			'partial'     => __( 'Scan finished with skipped files. Some names may be missing; previous discoveries were kept.', 'devfixture-option-revisions' ),
			'failed'      => __( 'The scan could not finish. Retry or check file access and the database.', 'devfixture-option-revisions' ),
		);
		echo '<h2>' . esc_html__( 'Discover options', 'devfixture-option-revisions' ) . '</h2><p>' . esc_html__( 'Scan active plugins and themes for option names before they are saved. Names are also discovered as the site uses them. Discovery runs daily and never creates or changes the options it finds.', 'devfixture-option-revisions' ) . '</p>';
		AdminController::form(
			'discover',
			array(
				'return_s'      => AdminController::input( 's' ),
				'return_filter' => AdminController::input( 'filter' ),
				'return_sort'   => AdminController::input( 'sort', 'name' ),
				'return_paged'  => AdminController::input( 'paged', '1' ),
			)
		);
		submit_button( __( 'Scan for options', 'devfixture-option-revisions' ), 'secondary', 'submit', false, array( 'id' => 'df-or-scan-submit' ) );
		echo '</form><p role="status">' . esc_html( $labels[ $state ] ?? $labels['queued'] );
		if ( isset( $status['files'] ) ) {
			/* translators: %s: Number of PHP files scanned. */
			echo ' ' . esc_html( sprintf( __( 'Files scanned: %s.', 'devfixture-option-revisions' ), number_format_i18n( $status['files'] ) ) );
		}
		if ( ! empty( $status['finished'] ) ) {
			/* translators: %s: UTC completion date and time. */
			echo ' ' . esc_html( sprintf( __( 'Last finished: %s UTC.', 'devfixture-option-revisions' ), $status['finished'] ) );
		}
		echo '</p><p class="description">' . esc_html__( 'Large scans continue in the background through WordPress cron. Dynamic names appear after the relevant code runs; code discoveries are candidates, not saved values.', 'devfixture-option-revisions' ) . '</p>';
	}
}
