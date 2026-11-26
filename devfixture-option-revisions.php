<?php
/**
 * Plugin Name: DevFixture Option Revisions
 * Description: Record, compare, and safely restore revision history for selected WordPress options.
 * Version: 1.0.1
 * Author: DevFixture
 * Author URI: https://devfixture.com/
 * Requires at least: 6.2
 * Requires PHP: 8.4
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: devfixture-option-revisions
 * Domain Path: /languages
 *
 * @package DevFixture\OptionRevisions
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DF_OR_FILE', __FILE__ );
define( 'DF_OR_VERSION', '1.0.1' );
require_once __DIR__ . '/includes/autoload.php';

register_activation_hook( __FILE__, array( DevFixture\OptionRevisions\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( DevFixture\OptionRevisions\Activator::class, 'deactivate' ) );
add_action( 'plugins_loaded', array( DevFixture\OptionRevisions\Plugin::class, 'boot' ) );
