<?php
/**
 * Functions that are always loaded: capability, meta key normalization and the service loader.
 *
 * @package PostMetaEAC_RotiStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Capability required to use the plugin.
 *
 * The plugin exposes and edits post meta of every post type, which can
 * include private or personal data. On sites with custom roles this may be
 * broader than what 'manage_options' should imply, so the capability can be
 * tightened via the filter.
 *
 * Part of the public API (see RSPMEAC_API).
 *
 * @since 1.0.0
 *
 * @return string Capability name.
 */
function rspmeac_get_capability() {
	/**
	 * Filters the capability required to view and use the plugin pages.
	 *
	 * @since 1.0.0
	 *
	 * @param string $capability Capability name. Default 'manage_post_meta_cleanup'.
	 */
	return apply_filters( 'rspmeac_capability', 'manage_post_meta_cleanup' );
}

/**
 * Whether a user may write new meta values (overwrite, search and replace).
 *
 * A written value reaches the front end through themes, page builders and
 * core caches that print it unescaped (for example _oembed_* meta), so a
 * user without 'unfiltered_html' (site administrators on multisite, every
 * user under DISALLOW_UNFILTERED_HTML) could store script through this
 * plugin. Deleting is not affected.
 *
 * Part of the public API (see RSPMEAC_API): add-ons that run value-writing
 * operations for a user check it, like the plugin's REST routes do.
 *
 * @since 2.0.1
 *
 * @param int $user_id User id; the current user when 0 or missing.
 * @return bool
 */
function rspmeac_user_can_write_values( $user_id = 0 ) {
	$rspmeac_user_id = $user_id > 0 ? (int) $user_id : get_current_user_id();

	return user_can( $rspmeac_user_id, 'unfiltered_html' );
}

/**
 * Normalize a meta key from request input for prepared SQL / meta API use.
 *
 * Preserves the key verbatim (no sanitize_text_field) so DB matches succeed,
 * but rejects invalid UTF-8 and keys longer than the column (255
 * characters), and strips null bytes.
 *
 * @param mixed $raw Raw input value.
 * @return string Normalized meta key, or empty string when invalid.
 */
function rspmeac_normalize_meta_key( $raw ) {
	if ( ! is_string( $raw ) ) {
		return '';
	}

	$rspmeac_key = wp_check_invalid_utf8( $raw );
	if ( ! is_string( $rspmeac_key ) ) {
		return '';
	}

	$rspmeac_key = str_replace( "\0", '', $rspmeac_key );

	// The meta_key column holds 255 characters: a longer key cannot exist, and
	// requests with 500 huge keys would only cost queries.
	$rspmeac_length = function_exists( 'mb_strlen' ) ? mb_strlen( $rspmeac_key, 'UTF-8' ) : strlen( $rspmeac_key );

	return $rspmeac_length > 255 ? '' : $rspmeac_key;
}

/**
 * Load the service classes of the plugin (once).
 *
 * Called by the admin bootstrap, by the REST routes, and by any code that
 * uses RSPMEAC_API (for example an add-on). Front-end requests do not load
 * the services.
 *
 * Part of the public API (see RSPMEAC_API).
 *
 * @since 2.0.0
 *
 * @return void
 */
function rspmeac_load_services() {
	static $rspmeac_loaded = false;

	if ( $rspmeac_loaded ) {
		return;
	}
	$rspmeac_loaded = true;

	require_once RSPMEAC_PATH . 'includes/class-rspmeac-settings.php';
	require_once RSPMEAC_PATH . 'includes/class-rspmeac-lock.php';
	require_once RSPMEAC_PATH . 'includes/class-rspmeac-value-replacer.php';
	require_once RSPMEAC_PATH . 'includes/class-rspmeac-sources.php';
	require_once RSPMEAC_PATH . 'includes/class-rspmeac-meta-query.php';
	require_once RSPMEAC_PATH . 'includes/class-rspmeac-overview.php';
	require_once RSPMEAC_PATH . 'includes/class-rspmeac-operation.php';
	require_once RSPMEAC_PATH . 'includes/class-rspmeac-row-formatter.php';
	require_once RSPMEAC_PATH . 'includes/class-rspmeac-api.php';
	require_once RSPMEAC_PATH . 'includes/rest/class-rspmeac-rest-controller.php';
}

/**
 * Register the plugin settings on every request.
 *
 * Settings are registered on 'init' (not 'admin_init') so their sanitizers
 * run on every write path: the settings form, the REST route and add-ons.
 * Only the small settings class is loaded here.
 *
 * @return void
 */
function rspmeac_register_settings() {
	require_once RSPMEAC_PATH . 'includes/class-rspmeac-settings.php';
	RSPMEAC_Settings::register();
}

/**
 * Register the REST routes of the admin app.
 *
 * @return void
 */
function rspmeac_register_rest_routes() {
	rspmeac_load_services();
	RSPMEAC_REST_Controller::register_routes();
}
