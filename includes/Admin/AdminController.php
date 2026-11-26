<?php
/**
 * Authorized, nonce-protected PHP admin workflows.
 *
 * @package DevFixture\OptionRevisions
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom history tables and fresh concurrency checks require direct, uncached database access.


namespace DevFixture\OptionRevisions\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use DevFixture\OptionRevisions\Plugin;
use DevFixture\OptionRevisions\Settings;

/** Authorized, nonce-protected PHP admin workflows. */
final class AdminController {
	/** Component constant. */
	const SLUG = 'devfixture-option-revisions';
	/**
	 * Receive the services required by this component.
	 *
	 * @param Plugin $plugin Plugin service container.
	 */
	public function __construct( public Plugin $plugin ) {
	}

	/**
	 * Register this component with WordPress hooks.
	 *
	 * @return void Nothing.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_df_or_action', array( $this, 'handle' ) );
		add_action( 'wp_ajax_df_or_track', array( $this, 'ajax_track' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( DF_OR_FILE ), array( $this, 'plugin_action_links' ) );
	}

	/**
	 * Link directly to site settings from the installed plugins list.
	 *
	 * @param array $links Existing plugin action links.
	 * @return array Plugin action links with the authorized settings shortcut.
	 */
	public function plugin_action_links( array $links ): array {
		if ( ! $this->plugin->access->allowed() ) {
			return $links;
		}

		return array_merge(
			array( 'settings' => '<a href="' . esc_url( self::url( 'overview' ) ) . '">' . esc_html__( 'Settings', 'devfixture-option-revisions' ) . '</a>' ),
			$links
		);
	}

	/**
	 * Register the settings schema and validation callback.
	 *
	 * @return void Nothing.
	 */
	public function register_settings(): void {
		register_setting(
			'df_or',
			Settings::KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this->plugin->settings, 'sanitize' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Add the Tools administration entry using the configured capability.
	 *
	 * @return void Nothing.
	 */
	public function menu(): void {
		add_management_page( __( 'DevFixture Option Revisions', 'devfixture-option-revisions' ), __( 'Option revisions', 'devfixture-option-revisions' ), $this->plugin->access->capability(), self::SLUG, array( $this, 'render' ) );
	}

	/**
	 * Load lightweight assets only on this plugin administration screen.
	 *
	 * @param string $hook Current administration screen hook.
	 *
	 * @return void Nothing.
	 */
	public function assets( string $hook ): void {
		if ( 'tools_page_' . self::SLUG !== $hook ) {
			return;
		}

		wp_enqueue_style( 'df-or-admin', plugins_url( 'assets/css/admin.css', DF_OR_FILE ), array( 'revisions' ), DF_OR_VERSION . '.' . filemtime( dirname( DF_OR_FILE ) . '/assets/css/admin.css' ) );
		wp_enqueue_script( 'df-or-admin', plugins_url( 'assets/js/admin.js', DF_OR_FILE ), array(), DF_OR_VERSION . '.' . filemtime( dirname( DF_OR_FILE ) . '/assets/js/admin.js' ), true );
		wp_localize_script(
			'df-or-admin',
			'dfOrAdmin',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'saving'       => __( 'Saving tracking settings…', 'devfixture-option-revisions' ),
				'error'        => __( 'The tracking request could not be confirmed. Check your connection and try again.', 'devfixture-option-revisions' ),
				'refreshError' => __( 'Tracking was saved, but the table could not be refreshed. Reload the page to see the latest results.', 'devfixture-option-revisions' ),
				'track'        => __( 'Track option', 'devfixture-option-revisions' ),
				'stop'         => __( 'Stop tracking', 'devfixture-option-revisions' ),
				'tracked'      => __( 'Tracked', 'devfixture-option-revisions' ),
				'untracked'    => __( 'Untracked', 'devfixture-option-revisions' ),
			)
		);
	}

	/**
	 * Build a local administration URL with query arguments.
	 *
	 * @param string $tab Allowlisted administration section.
	 * @param array  $args Additional URL parameters.
	 *
	 * @return string Operation result.
	 */
	public static function url( string $tab = 'overview', array $args = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::SLUG,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'tools.php' )
		);
	}

	/**
	 * Read an unslashed scalar request value for subsequent contextual validation.
	 *
	 * @param string $key Field or setting identifier.
	 * @param string $fallback Fallback when no scalar value is supplied.
	 * @param bool   $post Whether to read POST instead of GET.
	 *
	 * @return string Operation result.
	 */
	public static function input( string $key, string $fallback = '', bool $post = false ): string {
		$data = $post ? $_POST : $_GET; // phpcs:ignore WordPress.Security.NonceVerification -- Reads only; mutations check nonce in handle().
		return isset( $data[ $key ] ) && is_string( $data[ $key ] ) ? wp_unslash( $data[ $key ] ) : $fallback;
	}

	/**
	 * Validate an exact option identifier without silently renaming it.
	 *
	 * @param string $name Exact option name.
	 *
	 * @return bool Operation result.
	 */
	public static function name( string $name ): bool {
		return '' !== $name && strlen( $name ) <= 191 && ! preg_match( '/[\x00-\x1f\x7f]/', $name );
	}

	/**
	 * Open a nonce-protected administration form.
	 *
	 * @param string $operation Allowlisted mutation operation.
	 * @param array  $hidden Hidden field names and values.
	 * @param string $id Optional form ID for externally associated submit buttons.
	 *
	 * @return void Nothing.
	 */
	public static function form( string $operation, array $hidden = array(), string $id = '' ): void {
		echo '<form' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . ' method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="df-or-form">';
		echo '<input type="hidden" name="action" value="df_or_action"><input type="hidden" name="operation" value="' . esc_attr( $operation ) . '">';
		echo str_replace( 'id="_wpnonce"', 'id="' . esc_attr( wp_unique_id( 'df-or-nonce-' ) ) . '"', wp_nonce_field( 'df_or_' . $operation, '_wpnonce', true, false ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress generates escaped nonce markup; replacement ID is escaped.
		foreach ( $hidden as $k => $v ) {
			echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
	}

	/**
	 * Render an escaped WordPress notice.
	 *
	 * @param string $message Escaped notice text.
	 * @param string $kind Operation or difference category.
	 *
	 * @return void Nothing.
	 */
	public static function notice( string $message, string $kind = 'info' ): void {
		echo '<div class="notice notice-' . esc_attr( $kind ) . '"><p>' . esc_html( $message ) . '</p></div>';
	}

	/**
	 * Render bounded previous and next page navigation.
	 *
	 * @param int    $total Total matching records.
	 * @param int    $page One-based page number.
	 * @param string $tab Allowlisted administration section.
	 * @param array  $args Additional URL parameters.
	 *
	 * @return void Nothing.
	 */
	public static function pagination( int $total, int $page, string $tab, array $args = array() ): void {
		$pages = (int) ceil( $total / 25 );
		if ( $pages <= 1 ) {
			return;
		}

		echo '<nav class="tablenav df-or-pagination" aria-label="' . esc_attr__( 'Pagination', 'devfixture-option-revisions' ) . '">';
		if ( $page > 1 ) {
			echo '<a class="button" href="' . esc_url( self::url( $tab, array_merge( $args, array( 'paged' => $page - 1 ) ) ) ) . '">' . esc_html__( 'Previous page', 'devfixture-option-revisions' ) . '</a> ';
		}

		/* translators: 1: current page, 2: total pages. */
		echo esc_html( sprintf( __( 'Page %1$d of %2$d', 'devfixture-option-revisions' ), $page, $pages ) );
		if ( $page < $pages ) {
			echo ' <a class="button" href="' . esc_url( self::url( $tab, array_merge( $args, array( 'paged' => $page + 1 ) ) ) ) . '">' . esc_html__( 'Next page', 'devfixture-option-revisions' ) . '</a>';
		}

		echo '</nav>';
	}

	/**
	 * Resolve an actor label without treating context as attribution.
	 *
	 * @param array $row Database revision row.
	 *
	 * @return string Operation result.
	 */
	public static function actor( array $row ): string {
		$user = $row['user_id'] ? get_userdata( (int) $row['user_id'] ) : false;
		return ( $user ? $user->display_name : __( 'System / unknown user', 'devfixture-option-revisions' ) ) . ' · ' . $row['context'];
	}

	/**
	 * Return a translated event label including explicit restoration metadata.
	 *
	 * @param array $row Database revision row.
	 *
	 * @return string Operation result.
	 */
	public static function event( array $row ): string {
		if ( $row['restore_of'] ) {
			return __( 'Restoration', 'devfixture-option-revisions' );
		}

		return match ( $row['event_type'] ) {
			'created' => __( 'Created', 'devfixture-option-revisions' ), 'updated' => __( 'Updated', 'devfixture-option-revisions' ), 'deleted' => __( 'Deleted', 'devfixture-option-revisions' ), 'snapshot' => __( 'Initial snapshot', 'devfixture-option-revisions' ), default => __( 'Unknown', 'devfixture-option-revisions' )
		};
	}

	/**
	 * Render the authorized administration surface.
	 *
	 * @return void Nothing.
	 */
	public function render(): void {
		$this->plugin->access->enforce();
		$tab = self::input( 'tab', 'overview' );
		echo '<div class="wrap df-or"><h1>' . esc_html__( 'DevFixture Option Revisions', 'devfixture-option-revisions' ) . '</h1><nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Option Revisions sections', 'devfixture-option-revisions' ) . '">';
		$tabs = array(
			'overview' => __( 'Overview', 'devfixture-option-revisions' ),
			'options'  => __( 'Options', 'devfixture-option-revisions' ),
			'history'  => __( 'History', 'devfixture-option-revisions' ),
			'settings' => __( 'Settings', 'devfixture-option-revisions' ),
		);
		foreach ( $tabs as $key => $label ) {
			echo '<a class="nav-tab' . ( $key === $tab ? ' nav-tab-active' : '' ) . '" ' . ( $key === $tab ? 'aria-current="page"' : '' ) . ' href="' . esc_url( self::url( $key ) ) . '">' . esc_html( $label ) . '</a>';
		}

		echo '</nav>';
		if ( 'options' !== $tab && ( 'history' !== $tab || self::name( self::input( 'option' ) ) ) ) {
			echo '<p class="df-or-table-hint">' . esc_html__( 'Tables can be scrolled horizontally to reveal all columns and actions.', 'devfixture-option-revisions' ) . '</p>';
		}
		$notice = get_transient( 'df_or_notice_' . get_current_user_id() );
		if ( is_array( $notice ) ) {
			self::notice( $notice['text'], $notice['kind'] );
			delete_transient( 'df_or_notice_' . get_current_user_id() );
		}

		if ( get_option( 'df_or_failure' ) ) {
			self::notice( __( 'A revision or maintenance write failed. Some history may be missing. Check the database before relying on a restore.', 'devfixture-option-revisions' ), 'error' );
			self::form( 'acknowledge' );
			submit_button( __( 'Acknowledge database warning', 'devfixture-option-revisions' ), 'secondary', 'submit', false );
			echo '</form>';
		}

		switch ( $tab ) {
			case 'options':
				( new OptionsPage( $this->plugin ) )->render();
				break;
			case 'history':
				( new HistoryPage( $this->plugin ) )->render();
				break;
			case 'settings':
				( new SettingsPage( $this->plugin ) )->render();
				break;
			default:
				$this->overview();
		}

		echo '</div>';
	}

	/**
	 * Render lightweight statistics and recent activity.
	 *
	 * @return void Nothing.
	 */
	private function overview(): void {
		$p       = $this->plugin;
		$stats   = $p->repository->stats();
		$tracked = $p->repository->browse( $p->rules, '', 'tracked', 'name', 1 )['total'];
		$recent  = $p->repository->recent();
		echo '<h2>' . esc_html__( 'Configuration history, from this point forward', 'devfixture-option-revisions' ) . '</h2><p>' . esc_html__( 'Choose options to track, then inspect and restore their recorded states. Changes made before tracking began are not available.', 'devfixture-option-revisions' ) . '</p>';
		echo '<dl class="df-or-stats">';
		foreach ( array(
			__( 'Tracked existing options', 'devfixture-option-revisions' ) => number_format_i18n( $tracked ),
			__( 'Approximate revisions', 'devfixture-option-revisions' ) => number_format_i18n( $stats['revisions'] ),
			__( 'Approximate table storage', 'devfixture-option-revisions' ) => size_format( $stats['bytes'] ),
			__( 'Latest activity (UTC)', 'devfixture-option-revisions' ) => $recent[0]['created_at'] ?? '—',
		) as $label => $value ) {
			echo '<div><dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd></div>';
		}

		echo '</dl><p><a class="button button-primary" href="' . esc_url( self::url( 'options' ) ) . '">' . esc_html__( 'Choose options to track', 'devfixture-option-revisions' ) . '</a></p><h2>' . esc_html__( 'Recent activity', 'devfixture-option-revisions' ) . '</h2>';
		if ( ! $recent ) {
			echo '<p>' . esc_html__( 'No revisions recorded yet. Changes will appear here after tracking begins.', 'devfixture-option-revisions' ) . '</p>';
			return;
		}

		echo '<div class="df-or-table" role="region" aria-label="' . esc_attr__( 'Recent option activity', 'devfixture-option-revisions' ) . '" tabindex="0"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Option', 'devfixture-option-revisions' ) . '</th><th>' . esc_html__( 'Change', 'devfixture-option-revisions' ) . '</th><th>' . esc_html__( 'Date (UTC)', 'devfixture-option-revisions' ) . '</th><th>' . esc_html__( 'User / context', 'devfixture-option-revisions' ) . '</th></tr></thead><tbody>';
		foreach ( $recent as $row ) {
			echo '<tr><td><a href="' . esc_url( self::url( 'history', array( 'option' => $row['option_name'] ) ) ) . '"><code>' . esc_html( $row['option_name'] ) . '</code></a></td><td>' . esc_html( self::event( $row ) ) . '</td><td>' . esc_html( $row['created_at'] ) . '</td><td>' . esc_html( self::actor( $row ) ) . '</td></tr>';
		}

		echo '</tbody></table></div>';
	}

	/**
	 * Save one explicit tracking state and report baseline failures separately.
	 *
	 * @param string $name Exact option name.
	 * @param bool   $enabled Requested tracking state.
	 * @return array|\WP_Error Confirmed state or an error before persistence.
	 */
	private function update_tracking( string $name, bool $enabled ) {
		if ( ! self::name( $name ) ) {
			return new \WP_Error( 'name', __( 'Enter a valid option name, up to 191 bytes.', 'devfixture-option-revisions' ) );
		}
		$p      = $this->plugin;
		$was    = $p->rules->tracked( $name );
		$result = $p->rules->set( $name, $enabled );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$warning = false;
		$message = $enabled ? __( 'Tracking enabled.', 'devfixture-option-revisions' ) : __( 'Tracking disabled.', 'devfixture-option-revisions' );
		if ( $enabled && ! $was && $p->settings->get()['snapshot'] ) {
			$snapshot = $p->snapshots->capture( $name );
			if ( is_wp_error( $snapshot ) || false === $snapshot ) {
				$warning = true;
				$message = __( 'Tracking is enabled, but the initial snapshot could not be saved. Future changes will still be tracked.', 'devfixture-option-revisions' );
			}
		}
		return array(
			'enabled' => $enabled,
			'message' => $message,
			'warning' => $warning,
		);
	}

	/**
	 * Handle tracking only; all other mutations retain their confirmation flows.
	 *
	 * @return void
	 */
	public function ajax_track(): void {
		if ( ! $this->plugin->access->allowed() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'devfixture-option-revisions' ) ), 403 );
		}
		if ( 'post' !== sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Use a POST request.', 'devfixture-option-revisions' ) ), 405 );
		}
		if ( ! check_ajax_referer( 'df_or_track', '_wpnonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'The request has expired. Reload the page and try again.', 'devfixture-option-revisions' ) ), 403 );
		}
		$enabled = self::input( 'enabled', '', true );
		if ( ! in_array( $enabled, array( '0', '1' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid tracking state.', 'devfixture-option-revisions' ) ), 400 );
		}
		$result = $this->update_tracking( self::input( 'option', '', true ), '1' === $enabled );
		if ( is_wp_error( $result ) ) {
			$status = 'database' === $result->get_error_code() ? 500 : ( 'protected' === $result->get_error_code() ? 403 : 400 );
			wp_send_json_error( array( 'message' => $result->get_error_message() ), $status );
		}
		wp_send_json_success( $result );
	}

	/**
	 * Authorize, validate, dispatch, and report a POST mutation.
	 *
	 * @return void Nothing.
	 */
	public function handle(): void {
		$this->plugin->access->enforce();
		if ( 'post' !== sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			wp_die( esc_html__( 'Use a POST request.', 'devfixture-option-revisions' ), '', array( 'response' => 405 ) );
		}

		$op = self::input( 'operation', '', true );
		check_admin_referer( 'df_or_' . $op );
		$p       = $this->plugin;
		$name    = self::input( 'option', '', true );
		$tab     = 'settings';
		$result  = true;
		$message = __( 'Settings saved.', 'devfixture-option-revisions' );
		switch ( $op ) {
			case 'discover':
				$tab     = 'options';
				$result  = $p->crawler->request();
				$message = __( 'Discovery started. Larger scans continue in the background; reload to see progress.', 'devfixture-option-revisions' );
				if ( $result ) {
					$p->crawler->run();
					$status = get_option( \DevFixture\OptionRevisions\Discovery\Crawler::STATUS, array() );
					if ( in_array( $status['state'] ?? '', array( 'failed', 'unavailable' ), true ) ) {
						$result = new \WP_Error( 'discovery', __( 'Discovery could not finish. See the scan status below.', 'devfixture-option-revisions' ) );
					} elseif ( 'complete' === ( $status['state'] ?? '' ) ) {
						$message = __( 'Discovery complete. The list includes newly found option names.', 'devfixture-option-revisions' );
					}
				} else {
					$result = new \WP_Error( 'schedule', __( 'The scan could not be scheduled. Check WordPress cron and try again.', 'devfixture-option-revisions' ) );
				}
				break;
			case 'track':
				$tab     = 'history' === self::input( 'return_tab', '', true ) ? 'history' : 'options';
				$enabled = '1' === self::input( 'enabled', '', true );
				$result  = $this->update_tracking( $name, $enabled );
				$message = is_array( $result ) ? $result['message'] : '';
				break;
			case 'settings':
				$input  = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Validated by Settings::sanitize.
				$result = $p->settings->save( $input );
				$p->rules->clear();
				$p->retention->schedule();
				break;
			case 'restore':
				$tab         = 'history';
				$id          = absint( self::input( 'revision', '', true ) );
				$side        = self::input( 'side', 'new', true );
				$fingerprint = self::input( 'observed', '', true );
				check_admin_referer( 'df_or_restore_' . $name . '|' . $id . '|' . $side . '|' . $fingerprint, 'restore_nonce' );
				if ( 'yes' !== self::input( 'confirm', '', true ) ) {
					$result = new \WP_Error( 'confirm', __( 'Confirm the restoration before proceeding.', 'devfixture-option-revisions' ) );
					break;
				}

				$result  = $p->restore->restore( $name, $id, $fingerprint, $side );
				$message = is_array( $result ) && ! $result['changed'] ? __( 'The live option already matches this state. No change was needed.', 'devfixture-option-revisions' ) : __( 'The option was restored and the change was recorded as a new revision.', 'devfixture-option-revisions' );
				break;
			case 'acknowledge':
				delete_option( 'df_or_failure' );
				$message = __( 'Database warning acknowledged.', 'devfixture-option-revisions' );
				break;
			default:
				$result = new \WP_Error( 'invalid', __( 'Unknown action.', 'devfixture-option-revisions' ) );
		}

		if ( false === $result ) {
			$result = new \WP_Error( 'database', __( 'The database operation failed. Changes were not confirmed.', 'devfixture-option-revisions' ) );
		}

		set_transient(
			'df_or_notice_' . get_current_user_id(),
			array(
				'text' => is_wp_error( $result ) ? $result->get_error_message() : $message,
				'kind' => is_wp_error( $result ) ? 'error' : ( is_array( $result ) && ! empty( $result['warning'] ) ? 'warning' : 'success' ),
			),
			60
		);
		wp_safe_redirect(
			self::url(
				$tab,
				'history' === $tab ? array( 'option' => $name ) : ( 'options' === $tab ? array(
					's'      => substr( self::input( 'return_s', '', true ), 0, 191 ),
					'filter' => self::input( 'return_filter', '', true ),
					'sort'   => self::input( 'return_sort', 'name', true ),
					'paged'  => max( 1, absint( self::input( 'return_paged', '1', true ) ) ),
				) : array() )
			)
		);
		exit;
	}
}
