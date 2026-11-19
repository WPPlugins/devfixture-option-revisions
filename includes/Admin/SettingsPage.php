<?php
/**
 * Tracking, retention, security, and uninstall settings.
 *
 * @package DevFixture\OptionRevisions
 */

namespace DevFixture\OptionRevisions\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use DevFixture\OptionRevisions\Plugin;
use DevFixture\OptionRevisions\Security\ProtectedOptions;
/** Tracking, retention, security, and uninstall settings. */
final class SettingsPage {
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
		$config = $this->p->settings->get();
		AdminController::form( 'settings' );
		echo '<h2>' . esc_html__( 'Tracking', 'devfixture-option-revisions' ) . '</h2><p>' . esc_html__( 'Choose which options to track in the Options tab.', 'devfixture-option-revisions' ) . '</p><table class="form-table" role="presentation"><tbody>';
		$this->checkbox( 'snapshot', __( 'Initial snapshots', 'devfixture-option-revisions' ), __( 'Capture a baseline when tracking is enabled for an existing option.', 'devfixture-option-revisions' ), $config );
		$this->checkbox( 'transients', __( 'Exclude transients', 'devfixture-option-revisions' ), __( 'Skip transient and site-transient option names.', 'devfixture-option-revisions' ), $config );
		echo '</tbody></table><p><a href="' . esc_url( AdminController::url( 'options', array( 'filter' => 'tracked' ) ) ) . '">' . esc_html__( 'View tracked options', 'devfixture-option-revisions' ) . '</a></p><h2>' . esc_html__( 'Storage', 'devfixture-option-revisions' ) . '</h2><table class="form-table" role="presentation"><tbody>';
		$this->number( 'max_revisions', __( 'Revisions per option', 'devfixture-option-revisions' ), 1, 1000, __( 'Default 20. Cleanup gradually trims older records.', 'devfixture-option-revisions' ), $config );
		$this->number( 'max_age', __( 'Maximum age (days)', 'devfixture-option-revisions' ), 0, 36500, __( '0 disables age-based cleanup.', 'devfixture-option-revisions' ), $config );
		$this->checkbox( 'cleanup', __( 'Automatic cleanup', 'devfixture-option-revisions' ), __( 'Run hourly through WP-Cron, deleting at most 500 revisions and visiting at most 20 option names per batch.', 'devfixture-option-revisions' ), $config );
		echo '</tbody></table><h2>' . esc_html__( 'Security', 'devfixture-option-revisions' ) . '</h2><p>' . esc_html__( 'Sensitive fields are redacted before storage. Redacted, incomplete, and object snapshots cannot be restored. Name-based detection is not comprehensive: unusually named secrets and personal data may remain.', 'devfixture-option-revisions' ) . '</p><table class="form-table" role="presentation"><tbody>';
		$this->textarea( 'sensitive', __( 'Sensitive key patterns', 'devfixture-option-revisions' ), __( 'Case-insensitive key fragments, one per line. Applies to option names and nested array keys. Built-in patterns remain enabled.', 'devfixture-option-revisions' ), $config );
		echo '<tr><th>' . esc_html__( 'Restore permission', 'devfixture-option-revisions' ) . '</th><td><code>' . esc_html( $this->p->access->capability() ) . '</code></td></tr></tbody></table><details><summary>' . esc_html__( 'Protected core options', 'devfixture-option-revisions' ) . '</summary><p><code>' . esc_html( implode( ', ', ProtectedOptions::NAMES ) ) . '</code></p><p>' . esc_html__( 'Role definitions, plugin-owned settings, and internal option-cache names are also protected. These options cannot be tracked or restored.', 'devfixture-option-revisions' ) . '</p></details><h2>' . esc_html__( 'Uninstall data policy', 'devfixture-option-revisions' ) . '</h2><table class="form-table" role="presentation"><tbody>';
		$this->checkbox( 'uninstall', __( 'Delete data on uninstall', 'devfixture-option-revisions' ), __( 'Permanently delete this site’s plugin tables and settings when the plugin is deleted. Default: preserve data. Preserved history can contain sensitive configuration.', 'devfixture-option-revisions' ), $config );
		echo '</tbody></table>';
		submit_button( __( 'Save settings', 'devfixture-option-revisions' ) );
		echo '</form>';
	}

	/**
	 * Render an escaped multiline settings field with help text.
	 *
	 * @param string $key Field or setting identifier.
	 * @param string $label Translated control label.
	 * @param string $help Translated field explanation.
	 * @param array  $config Validated settings.
	 *
	 * @return void Nothing.
	 */
	private function textarea( string $key, string $label, string $help, array $config ): void {
		echo '<tr><th><label for="df-or-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><textarea class="large-text code" rows="4" id="df-or-' . esc_attr( $key ) . '" name="settings[' . esc_attr( $key ) . ']" aria-describedby="df-or-help-' . esc_attr( $key ) . '">' . esc_textarea( implode( "\n", $config[ $key ] ) ) . '</textarea><p class="description" id="df-or-help-' . esc_attr( $key ) . '">' . esc_html( $help ) . '</p></td></tr>';
	}

	/**
	 * Render an escaped Boolean settings field.
	 *
	 * @param string $key Field or setting identifier.
	 * @param string $label Translated control label.
	 * @param string $help Translated field explanation.
	 * @param array  $config Validated settings.
	 *
	 * @return void Nothing.
	 */
	private function checkbox( string $key, string $label, string $help, array $config ): void {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><label><input type="checkbox" name="settings[' . esc_attr( $key ) . ']" value="1" ' . checked( $config[ $key ], true, false ) . '> ' . esc_html( $help ) . '</label></td></tr>';
	}

	/**
	 * Render a bounded numeric settings field.
	 *
	 * @param string $key Field or setting identifier.
	 * @param string $label Translated control label.
	 * @param int    $min Minimum permitted value.
	 * @param int    $max Maximum permitted value.
	 * @param string $help Translated field explanation.
	 * @param array  $config Validated settings.
	 *
	 * @return void Nothing.
	 */
	private function number( string $key, string $label, int $min, int $max, string $help, array $config ): void {
		echo '<tr><th><label for="df-or-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input type="number" class="small-text" id="df-or-' . esc_attr( $key ) . '" name="settings[' . esc_attr( $key ) . ']" value="' . esc_attr( $config[ $key ] ) . '" min="' . esc_attr( $min ) . '" max="' . esc_attr( $max ) . '" required><p class="description">' . esc_html( $help ) . '</p></td></tr>';
	}
}
