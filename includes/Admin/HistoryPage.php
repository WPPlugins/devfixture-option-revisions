<?php
/**
 * Timeline, arbitrary comparisons, and restore confirmation.
 *
 * @package DevFixture\OptionRevisions
 */

namespace DevFixture\OptionRevisions\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use DevFixture\OptionRevisions\Plugin;
/** Timeline, arbitrary comparisons, and restore confirmation. */
final class HistoryPage {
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
		$name = AdminController::input( 'option' );
		if ( ! AdminController::name( $name ) ) {
			$table = new TrackedOptionsListTable( $this->p );
			$table->prepare_items();
			echo '<h2>' . esc_html__( 'Tracked options', 'devfixture-option-revisions' ) . '</h2><p>' . esc_html__( 'Choose an option to view its revisions. Deleted options remain listed while tracking is enabled.', 'devfixture-option-revisions' ) . ' <a href="' . esc_url( AdminController::url( 'options' ) ) . '">' . esc_html__( 'Manage tracking', 'devfixture-option-revisions' ) . '</a></p>';
			echo '<form method="get" class="df-or-history-list"><input type="hidden" name="page" value="devfixture-option-revisions"><input type="hidden" name="tab" value="history">';
			$table->search_box( __( 'Search tracked options', 'devfixture-option-revisions' ), 'df-or-history' );
			$table->display();
			echo '</form>';
			return;
		}

		echo '<p><a href="' . esc_url( AdminController::url( 'history' ) ) . '">' . esc_html__( 'Back to tracked options', 'devfixture-option-revisions' ) . '</a></p>';
		echo '<h2><code>' . esc_html( $name ) . '</code></h2>';
		if ( $this->p->protected_options->blocked( $name ) ) {
			AdminController::notice( __( 'This option is protected. Its values cannot be inspected, tracked, or restored here.', 'devfixture-option-revisions' ), 'warning' );
			return;
		}

		$live = $this->p->live->read( $name );
		if ( is_wp_error( $live ) ) {
			AdminController::notice( $live->get_error_message(), 'error' );
			return;
		}

		if ( ! $this->p->rules->tracked( $name ) ) {
			AdminController::notice( __( 'Revision tracking is disabled for this option.', 'devfixture-option-revisions' ) );
		} else {
			echo '<p>' . esc_html__( 'Tracking enabled', 'devfixture-option-revisions' ) . '</p>';
		}

		if ( $this->p->rules->eligible( $name ) && ! AdminController::input( 'restore' ) ) {
			$tracked = $this->p->rules->tracked( $name );
			AdminController::form(
				'track',
				array(
					'option'     => $name,
					'enabled'    => $tracked ? '0' : '1',
					'return_tab' => 'history',
				)
			);
			submit_button( $tracked ? __( 'Stop tracking', 'devfixture-option-revisions' ) : __( 'Enable tracking', 'devfixture-option-revisions' ), 'secondary', 'submit', false );
			echo '</form>';
		}

			echo '<h3>' . esc_html__( 'Current live state', 'devfixture-option-revisions' ) . '</h3>';
			$this->state( $name, $live['state'] );
			$latest = $this->p->repository->latest( $name );
		if ( is_wp_error( $latest ) ) {
			AdminController::notice( $latest->get_error_message(), 'error' );
		} elseif ( $latest ) {
						$metadata = json_decode( $latest['metadata'], true );
			if ( ! empty( $metadata['live_fingerprint'] ) && ! hash_equals( $metadata['live_fingerprint'], $live['fingerprint'] ) ) {
				AdminController::notice( __( 'The current database state differs from the last recorded state. Changes may have bypassed tracking.', 'devfixture-option-revisions' ), 'warning' );
			}
		}

		if ( AdminController::input( 'restore' ) ) {
			$this->confirmation( $name, absint( AdminController::input( 'restore' ) ), AdminController::input( 'side', 'new' ), $live );
			return;
		}

				$page = max( 1, absint( AdminController::input( 'paged', '1' ) ) );
				$rows = $this->p->repository->history( $name, $page );
				echo '<h3>' . esc_html__( 'Recorded revisions', 'devfixture-option-revisions' ) . '</h3>';
		if ( ! $rows ) {
			echo '<p><strong>' . esc_html__( 'No revisions recorded yet.', 'devfixture-option-revisions' ) . '</strong><br>' . esc_html__( 'Changes will appear here after tracking begins.', 'devfixture-option-revisions' ) . '</p>';
			return;
		}

				echo '<div class="df-or-table" role="region" aria-label="' . esc_attr__( 'Revision history', 'devfixture-option-revisions' ) . '" tabindex="0"><table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Revision', 'devfixture-option-revisions' ), __( 'Date (UTC)', 'devfixture-option-revisions' ), __( 'Event / summary', 'devfixture-option-revisions' ), __( 'User / context', 'devfixture-option-revisions' ), __( 'Source', 'devfixture-option-revisions' ), __( 'Actions', 'devfixture-option-revisions' ) ) as $label ) {
			echo '<th scope="col">' . esc_html( $label ) . '</th>';
		}

				echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$meta    = json_decode( $row['metadata'], true );
			$summary = 'snapshot' === $row['event_type'] ? __( 'Baseline captured; not a historical change.', 'devfixture-option-revisions' ) : ( 'deleted' === $row['event_type'] ? __( 'Option no longer exists.', 'devfixture-option-revisions' ) : __( 'State saved after the change.', 'devfixture-option-revisions' ) );
			if ( ! empty( $meta['redacted'] ) || ( isset( $meta['complete'] ) && ! $meta['complete'] ) ) {
				$summary = __( 'Some values were not captured. Restore may be unavailable.', 'devfixture-option-revisions' );
			}

			echo '<tr><td>#' . esc_html( $row['id'] ) . '</td><td>' . esc_html( $row['created_at'] ) . '</td><td><strong>' . esc_html( AdminController::event( $row ) ) . '</strong><br>' . esc_html( $summary ) . '</td><td>' . esc_html( AdminController::actor( $row ) ) . '</td><td>' . esc_html( $row['source'] ? $row['source'] : __( 'Unknown', 'devfixture-option-revisions' ) ) . '</td><td><a href="' . esc_url(
				AdminController::url(
					'history',
					array(
						'option'   => $name,
						'revision' => $row['id'],
					)
				)
			) . '#df-or-comparison">' . esc_html__( 'Compare change', 'devfixture-option-revisions' ) . '</a><br><a href="' . esc_url(
				AdminController::url(
					'history',
					array(
						'option'  => $name,
						'restore' => $row['id'],
					)
				)
			) . '">' . esc_html__( 'Review restore', 'devfixture-option-revisions' ) . '</a></td></tr>';
		}

				echo '</tbody></table></div>';
				AdminController::pagination( $this->p->repository->count( $name ), $page, 'history', array( 'option' => $name ) );
				$this->comparison( $name, $live, (int) $rows[0]['id'] );
	}

	/**
	 * Render a redacted state preview and its limitations.
	 *
	 * @param string $name Exact option name.
	 * @param array  $state Versioned snapshot envelope.
	 *
	 * @return void Nothing.
	 */
	private function state( string $name, array $state ): void {
		$state = $this->p->serializer->display_state( $name, $state );
		echo '<pre class="df-or-value">' . esc_html( $state['exists'] ? $this->p->diff->text( $state['payload'] ) : __( 'Does not exist', 'devfixture-option-revisions' ) ) . '</pre>';
		$reason = $this->p->serializer->reason( $state );
		if ( $reason ) {
			echo '<p class="description">' . esc_html( $reason ) . '</p>';
		}
	}

	/**
	 * Load a chosen historical or separate live comparison state.
	 *
	 * @param string $name Exact option name.
	 * @param string $value Value or field data.
	 * @param array  $live Live option reader or current state.
	 *
	 * @return mixed Operation result.
	 */
	private function selected_state( string $name, string $value, array $live ) {
		if ( 'live' === $value ) {
			return $live['state'];
		}

		$before = str_starts_with( $value, 'before:' );
		$value  = $before ? substr( $value, 7 ) : $value;
		if ( ! ctype_digit( $value ) || (int) $value < 1 ) {
			return new \WP_Error( 'selection', __( 'Enter a revision ID, “before:ID”, or “live”.', 'devfixture-option-revisions' ) );
		}

		$row = $this->p->repository->get( (int) $value, $name );
		if ( is_wp_error( $row ) ) {
			return $row;
		}

		try {
			return $this->p->serializer->unpack( $row[ $before ? 'old_state' : 'new_state' ] );
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'invalid', __( 'Invalid snapshot.', 'devfixture-option-revisions' ) );
		}
	}

	/**
	 * Describe an explicitly selected comparison state.
	 *
	 * @param string $selection Revision ID, before:ID, or live.
	 * @return string Translated state label.
	 */
	private function state_label( string $selection ): string {
		if ( 'live' === $selection ) {
			return __( 'Current live state', 'devfixture-option-revisions' ); }
		if ( str_starts_with( $selection, 'before:' ) ) {
			/* translators: %d: revision ID. */
			return sprintf( __( 'Before revision #%d', 'devfixture-option-revisions' ), (int) substr( $selection, 7 ) );
		}
		/* translators: %d: revision ID. */
		return sprintf( __( 'After revision #%d', 'devfixture-option-revisions' ), (int) $selection );
	}

	/**
	 * Resolve arbitrary comparison selections and render their differences.
	 *
	 * @param string $name Exact option name.
	 * @param array  $live Live option reader or current state.
	 * @param int    $fallback Fallback when no scalar value is supplied.
	 *
	 * @return void Nothing.
	 */
	private function comparison( string $name, array $live, int $fallback ): void {
		$id    = absint( AdminController::input( 'revision', (string) $fallback ) );
		$left  = AdminController::input( 'left' );
		$right = AdminController::input( 'right', 'live' );
		$mode  = AdminController::input( 'mode', 'side' );
		if ( '' === $left ) {
			$left  = 'before:' . $id;
			$right = (string) $id;
		}
		$event_comparison = 'before:' . $right === $left && ctype_digit( $right );
		if ( $event_comparison ) {
			$id = (int) $right; }
		echo '<h3 id="df-or-comparison">' . esc_html__( 'Compare states', 'devfixture-option-revisions' ) . '</h3><p>' . esc_html__( 'Enter a revision ID for its after state, “before:ID” for its before state, or “live” for the current database value. These controls describe the comparison shown below.', 'devfixture-option-revisions' ) . '</p><form method="get" class="df-or-toolbar"><input type="hidden" name="page" value="devfixture-option-revisions"><input type="hidden" name="tab" value="history"><input type="hidden" name="option" value="' . esc_attr( $name ) . '"><label for="df-or-left">' . esc_html__( 'From state', 'devfixture-option-revisions' ) . '</label><input id="df-or-left" name="left" required size="16" value="' . esc_attr( $left ) . '"><label for="df-or-right">' . esc_html__( 'To state', 'devfixture-option-revisions' ) . '</label><input id="df-or-right" name="right" required size="16" value="' . esc_attr( $right ) . '"><label for="df-or-mode">' . esc_html__( 'Display', 'devfixture-option-revisions' ) . '</label><select name="mode" id="df-or-mode"><option value="side" ' . selected( $mode, 'side', false ) . '>' . esc_html__( 'Side by side', 'devfixture-option-revisions' ) . '</option><option value="unified" ' . selected( $mode, 'unified', false ) . '>' . esc_html__( 'Unified', 'devfixture-option-revisions' ) . '</option></select>';
		submit_button( __( 'Compare', 'devfixture-option-revisions' ), 'secondary', 'submit', false );
		echo '</form>';
		if ( $event_comparison ) {
			$row = $this->p->repository->get( $id, $name );
			if ( is_wp_error( $row ) ) {
				AdminController::notice( $row->get_error_message(), 'error' );
				return;
			}

			try {
				$a = $this->p->serializer->unpack( $row['old_state'] );
				$b = $this->p->serializer->unpack( $row['new_state'] );
			} catch ( \Throwable $e ) {
				AdminController::notice( __( 'Invalid snapshot.', 'devfixture-option-revisions' ), 'error' );
				return;
			}

			/* translators: %d: revision ID. */
			$from = sprintf( __( 'Before revision #%d (older)', 'devfixture-option-revisions' ), $id );
			/* translators: %d: revision ID. */
			$to = sprintf( __( 'After revision #%d (newer)', 'devfixture-option-revisions' ), $id );
			echo '<p><a href="' . esc_url(
				AdminController::url(
					'history',
					array(
						'option'  => $name,
						'restore' => $id,
						'side'    => 'old',
					)
				)
			) . '">' . esc_html__( 'Review restore of the before state', 'devfixture-option-revisions' ) . '</a></p>';
		} else {
			$a = $this->selected_state( $name, $left, $live );
			$b = $this->selected_state( $name, $right, $live );
			/* translators: %s: revision ID or live label. */
			$from = sprintf( __( 'From: %s', 'devfixture-option-revisions' ), $this->state_label( $left ) );
			/* translators: %s: selected revision or live state. */
			$to = sprintf( __( 'To: %s', 'devfixture-option-revisions' ), $this->state_label( $right ) );
			if ( ctype_digit( $left ) && ctype_digit( $right ) && (int) $left > (int) $right ) {
				echo '<p>' . esc_html__( 'The “From” revision is newer than the “To” revision. This comparison runs backwards in time.', 'devfixture-option-revisions' ) . '</p>';
			}
		}

		if ( is_wp_error( $a ) || is_wp_error( $b ) ) {
			AdminController::notice( is_wp_error( $a ) ? $a->get_error_message() : $b->get_error_message(), 'error' );
			return;
		}

		$this->diff( $name, $a, $b, $from, $to, $mode );
	}

	/**
	 * Render accessible side-by-side or unified field differences.
	 *
	 * @param string $name Exact option name.
	 * @param array  $a First captured state.
	 * @param array  $b Second captured state.
	 * @param string $from Translated first-state label.
	 * @param string $to Translated second-state label.
	 * @param string $mode Allowlisted display mode.
	 *
	 * @return void Nothing.
	 */
	private function diff( string $name, array $a, array $b, string $from, string $to, string $mode ): void {
		$a      = $this->p->serializer->display_state( $name, $a );
		$b      = $this->p->serializer->display_state( $name, $b );
		$result = $this->p->diff->compare( $a, $b );
		if ( $result['incomplete'] ) {
			AdminController::notice( __( 'This comparison contains redacted or incomplete values. Hidden differences cannot be determined.', 'devfixture-option-revisions' ), 'warning' );
		}

		if ( ! $result['changes'] ) {
			echo '<p>' . esc_html__( 'No differences in the captured values.', 'devfixture-option-revisions' ) . '</p>';
			return;
		}

		$split = 'unified' !== $mode;
		echo '<div class="revisions-diff df-or-diff" role="region" aria-label="' . esc_attr__( 'Field-level comparison', 'devfixture-option-revisions' ) . '">';
		echo '<div class="df-or-diff-meta"><strong>' . esc_html( $from ) . '</strong><strong>' . esc_html( $to ) . '</strong></div>';
		echo '<div class="df-or-diff-legend"><span>' . esc_html__( '− Removed', 'devfixture-option-revisions' ) . '</span><span>' . esc_html__( '+ Added', 'devfixture-option-revisions' ) . '</span></div>';
		$labels = array(
			'added'    => __( '+ Added', 'devfixture-option-revisions' ),
			'removed'  => __( '− Removed', 'devfixture-option-revisions' ),
			'modified' => __( '~ Modified', 'devfixture-option-revisions' ),
			'order'    => __( '~ Reordered', 'devfixture-option-revisions' ),
		);
		foreach ( $result['changes'] as $change ) {
			echo '<h4 class="df-or-diff-field"><code>' . esc_html( $change['path'] ) . '</code> <span>' . esc_html( $labels[ $change['kind'] ] ) . '</span></h4>';
			if ( in_array( $change['kind'], array( 'added', 'removed' ), true ) ) {
				// wp_text_diff treats an empty string as one blank line. An absent
				// field needs zero lines so core renders a true insertion/deletion.
				require_once ABSPATH . WPINC . '/wp-diff.php';
				$text_diff = new \Text_Diff(
					'added' === $change['kind'] ? array() : explode( "\n", $change['old'] ),
					'removed' === $change['kind'] ? array() : explode( "\n", $change['new'] )
				);
				$renderer  = new \WP_Text_Diff_Renderer_Table( array( 'show_split_view' => $split ) );
				$html      = '<table class="diff' . ( $split ? ' is-split-view' : '' ) . '"><tbody>' . $renderer->render( $text_diff ) . '</tbody></table>';
			} else {
				$html = wp_text_diff( $change['old'], $change['new'], array( 'show_split_view' => $split ) );
			}
			// A typed/order change can have identical or whitespace-normalized previews.
			// Preserve that change even when the core text renderer finds no text diff.
			if ( ! $html ) {
				$html  = '<table class="diff' . ( $split ? ' is-split-view' : '' ) . '"><tbody><tr>';
				$html .= '<td class="diff-deletedline"><span aria-hidden="true" class="dashicons dashicons-minus"></span><span class="screen-reader-text">' . esc_html__( '− Removed', 'devfixture-option-revisions' ) . '</span><del>' . esc_html( $change['old'] ) . '</del></td>';
				$html .= $split ? '' : '</tr><tr>';
				$html .= '<td class="diff-addedline"><span aria-hidden="true" class="dashicons dashicons-plus"></span><span class="screen-reader-text">' . esc_html__( '+ Added', 'devfixture-option-revisions' ) . '</span><ins>' . esc_html( $change['new'] ) . '</ins></td></tr></tbody></table>';
			}
			echo wp_kses_post( $html );
		}

		echo '</div>';
		if ( $result['truncated'] ) {
			AdminController::notice( __( 'Only the first 200 field differences are shown. Long previews are truncated; stored snapshots are unchanged.', 'devfixture-option-revisions' ), 'warning' );
		}
	}

	/**
	 * Present the target change and bind final approval to the observed state.
	 *
	 * @param string $name Exact option name.
	 * @param int    $id Stored revision identifier.
	 * @param string $side The old or new state of the selected revision.
	 * @param array  $live Live option reader or current state.
	 *
	 * @return void Nothing.
	 */
	private function confirmation( string $name, int $id, string $side, array $live ): void {
		echo '<h3>' . esc_html__( 'Confirm restoration', 'devfixture-option-revisions' ) . '</h3>';
		$target = $this->p->restore->target( $name, $id, $side );
		if ( is_wp_error( $target ) ) {
			AdminController::notice( $target->get_error_message(), 'error' );
			return;
		}

		if ( ! $live['state']['restorable'] ) {
			AdminController::notice( __( 'The current value cannot be fully preserved. Restoration is unavailable because it would not be reversible.', 'devfixture-option-revisions' ), 'error' );
			return;
		}

		/* translators: 1: before/after state, 2: revision ID. */
		echo '<p>' . esc_html( sprintf( __( 'Restore the %1$s state of revision #%2$d.', 'devfixture-option-revisions' ), 'old' === $side ? __( 'before', 'devfixture-option-revisions' ) : __( 'after', 'devfixture-option-revisions' ), $id ) ) . '</p>';
		$this->diff( $name, $live['state'], $target, __( 'Current live state', 'devfixture-option-revisions' ), __( 'Requested state', 'devfixture-option-revisions' ), 'side' );
		AdminController::notice( __( 'This changes site configuration and runs the normal WordPress option callbacks. Review the values carefully. The live state will be checked again before applying the change.', 'devfixture-option-revisions' ), 'warning' );
		AdminController::form(
			'restore',
			array(
				'option'   => $name,
				'revision' => $id,
				'side'     => $side,
				'observed' => $live['fingerprint'],
			)
		);
		wp_nonce_field( 'df_or_restore_' . $name . '|' . $id . '|' . $side . '|' . $live['fingerprint'], 'restore_nonce' );
		echo '<p><label><input type="checkbox" name="confirm" value="yes" required> ' . esc_html__( 'I reviewed the change and want to restore this state.', 'devfixture-option-revisions' ) . '</label></p>';
		submit_button( __( 'Restore this revision', 'devfixture-option-revisions' ), 'primary', 'submit', false );
		echo ' <a class="button" href="' . esc_url( AdminController::url( 'history', array( 'option' => $name ) ) ) . '">' . esc_html__( 'Cancel', 'devfixture-option-revisions' ) . '</a></form>';
	}
}
