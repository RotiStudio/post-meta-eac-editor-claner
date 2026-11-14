<?php
/**
 * Plugin Name: Post Meta Editor and Cleaner by RotiStudio
 * Plugin URI: https://rotistudio.com/plugins/post-meta-eac-editor-cleaner/
 * Description: Post Meta bulk editor to delete unused data, overwrite values, run search and replace, and clean your database directly from the admin panel.
 * Version: 1.4.0
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author: RotiStudio - Tamas Rottenbacher
 * Author URI: https://rotistudio.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: post-meta-eac-rotistudio
 * Domain Path: /languages
 *
 * @package PostMetaEAC_RotiStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'RSPMEAC_VERSION', '1.4.0' );
define( 'RSPMEAC_PATH', plugin_dir_path( __FILE__ ) );
define( 'RSPMEAC_URL', plugin_dir_url( __FILE__ ) );
define( 'RSPMEAC_PLUGIN_URI', 'https://rotistudio.com/plugins/post-meta-eac-editor-cleaner/' );

/**
 * Grant the plugin capability to administrators.
 *
 * Shared by activation and upgrade so capability sync stays in one place.
 *
 * @return void
 */
function rspmeac_add_capabilities() {
	$rspmeac_role = get_role( 'administrator' );
	if ( $rspmeac_role ) {
		$rspmeac_role->add_cap( 'manage_post_meta_cleanup' );
	}
}

/**
 * Create the plugin options without autoload when they do not exist yet.
 *
 * The options are only read on the plugin's admin pages, so they stay off
 * the front-end autoload list. add_option() does nothing for an existing
 * option, and update_option() keeps the stored autoload flag.
 *
 * @return void
 */
function rspmeac_add_default_options() {
	add_option( 'rspmeac_process_speed', 50, '', false );
	add_option( 'rspmeac_items_per_page', 40, '', false );
	add_option( 'rspmeac_delete_data_on_uninstall', 0, '', false );
}

/**
 * Run capability grant and option setup on plugin activation.
 *
 * @return void
 */
function rspmeac_activate() {
	rspmeac_add_capabilities();
	rspmeac_add_default_options();
}
register_activation_hook( __FILE__, 'rspmeac_activate' );

/**
 * Ensure administrators have the plugin capability after upgrades.
 *
 * The version flag is autoloaded on purpose: it is read on every admin
 * request, so a non-autoloaded row would cost an extra query each time.
 *
 * @return void
 */
function rspmeac_ensure_capability() {
	if ( get_option( 'rspmeac_caps_version' ) === RSPMEAC_VERSION ) {
		return;
	}

	rspmeac_add_capabilities();
	rspmeac_add_default_options();
	update_option( 'rspmeac_caps_version', RSPMEAC_VERSION, true );
}
add_action( 'admin_init', 'rspmeac_ensure_capability', 5 );

/**
 * Load plugin translations (supplements or overrides global language packs).
 *
 * WordPress JIT loading prefers wp-content/languages/plugins/ and would skip
 * the plugin MO when a global language pack exists. Explicitly merge the
 * plugin MO so new strings ship with each plugin release.
 *
 * The plugin has no front-end output, so translations load in admin only.
 *
 * @return void
 */
function rspmeac_load_textdomain() {
	if ( ! is_admin() ) {
		return;
	}

	$rspmeac_domain = 'post-meta-eac-rotistudio';
	$rspmeac_rel    = dirname( plugin_basename( __FILE__ ) ) . '/languages';

	load_plugin_textdomain( $rspmeac_domain, false, $rspmeac_rel ); // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Registers the custom languages path; plugin MO is merged explicitly below for release updates.

	$rspmeac_locale = determine_locale();
	$rspmeac_mofile = RSPMEAC_PATH . 'languages/' . $rspmeac_domain . '-' . $rspmeac_locale . '.mo';

	if ( is_readable( $rspmeac_mofile ) ) {
		load_textdomain( $rspmeac_domain, $rspmeac_mofile, $rspmeac_locale );
	}
}
add_action( 'plugins_loaded', 'rspmeac_load_textdomain', 1 );

if ( is_admin() ) {
	require_once RSPMEAC_PATH . 'admin/admin-core.php';
}
