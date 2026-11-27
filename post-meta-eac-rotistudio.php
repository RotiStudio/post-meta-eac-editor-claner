<?php
/**
 * Plugin Name: Post Meta Editor and Cleaner by RotiStudio
 * Plugin URI: https://rotistudio.com/plugins/post-meta-eac-editor-cleaner/
 * Description: Post Meta bulk editor to delete unused data, overwrite values, run search and replace, and clean your database directly from the admin panel.
 * Version: 2.0.1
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

define( 'RSPMEAC_VERSION', '2.0.1' );
define( 'RSPMEAC_PATH', plugin_dir_path( __FILE__ ) );
define( 'RSPMEAC_URL', plugin_dir_url( __FILE__ ) );
define( 'RSPMEAC_PLUGIN_URI', 'https://rotistudio.com/plugins/post-meta-eac-editor-cleaner/' );

/**
 * Version of the public API (RSPMEAC_API). Raised only on a breaking change.
 */
define( 'RSPMEAC_API_VERSION', 1 );

require_once RSPMEAC_PATH . 'includes/functions.php';

/**
 * Grant the plugin capability to administrators.
 *
 * Shared by activation and upgrade so capability sync stays in one place.
 *
 * @return void
 */
function rspmeac_add_capabilities() {
	// Only when no role has it yet: a site owner who took it away from the
	// administrators (and gave it to another role) keeps that choice after
	// an update or a reactivation.
	foreach ( wp_roles()->role_objects as $rspmeac_role_object ) {
		if ( $rspmeac_role_object->has_cap( 'manage_post_meta_cleanup' ) ) {
			return;
		}
	}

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
	require_once RSPMEAC_PATH . 'includes/class-rspmeac-settings.php';
	RSPMEAC_Settings::add_defaults();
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
 * The plugin has no front-end output, so translations load for the admin
 * screens (on 'init') and for the plugin's own REST routes (from their
 * permission check, so other REST requests do not load them).
 *
 * @return void
 */
function rspmeac_load_textdomain() {
	static $rspmeac_loaded = false;

	if ( $rspmeac_loaded || ( ! is_admin() && ! wp_is_serving_rest_request() ) ) {
		return;
	}
	$rspmeac_loaded = true;

	$rspmeac_domain = 'post-meta-eac-rotistudio';
	$rspmeac_rel    = dirname( plugin_basename( __FILE__ ) ) . '/languages';

	load_plugin_textdomain( $rspmeac_domain, false, $rspmeac_rel ); // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Registers the custom languages path; plugin MO is merged explicitly below for release updates.

	$rspmeac_locale = determine_locale();
	$rspmeac_mofile = RSPMEAC_PATH . 'languages/' . $rspmeac_domain . '-' . $rspmeac_locale . '.mo';

	if ( is_readable( $rspmeac_mofile ) ) {
		load_textdomain( $rspmeac_domain, $rspmeac_mofile, $rspmeac_locale );
	}
}
add_action( 'init', 'rspmeac_load_textdomain', 1 );

add_action( 'init', 'rspmeac_register_settings', 10 );
add_action( 'rest_api_init', 'rspmeac_register_rest_routes', 10 );

/**
 * Announce that the plugin is loaded, for add-ons that use RSPMEAC_API.
 *
 * @return void
 */
function rspmeac_announce_loaded() {
	/**
	 * Fires when Post Meta EAC is loaded.
	 *
	 * Add-ons call rspmeac_load_services() and use RSPMEAC_API after this,
	 * when $api_version is at least the version they were written for.
	 *
	 * @since 2.0.0
	 *
	 * @param int $api_version Version of the public API (RSPMEAC_API_VERSION).
	 */
	do_action( 'rspmeac_loaded', RSPMEAC_API_VERSION );
}
add_action( 'plugins_loaded', 'rspmeac_announce_loaded', 10 );

if ( is_admin() ) {
	rspmeac_load_services();
	require_once RSPMEAC_PATH . 'kit/php/class-rspmeac-kit.php';
	require_once RSPMEAC_PATH . 'admin/class-rspmeac-admin.php';
	RSPMEAC_Admin::init();
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	rspmeac_load_services();
	require_once RSPMEAC_PATH . 'includes/cli/class-rspmeac-cli-command.php';
	require_once RSPMEAC_PATH . 'includes/cli/class-rspmeac-cli-settings-command.php';
	WP_CLI::add_command( 'postmeta-eac', 'RSPMEAC_CLI_Command' );
	WP_CLI::add_command( 'postmeta-eac settings', 'RSPMEAC_CLI_Settings_Command' );
}
