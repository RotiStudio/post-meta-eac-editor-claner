<?php
/**
 * WordPress functions the main plugin file calls while it loads.
 *
 * Add the plugin's own load-time calls here; functions used inside hooks are
 * stubbed per test with Brain Monkey instead.
 *
 * @package PostMetaEAC_RotiStudio
 */

/**
 * Stub of plugin_dir_path().
 *
 * @param string $file Plugin file.
 * @return string Directory path with a trailing slash.
 */
function plugin_dir_path( $file ) {
	return dirname( $file ) . '/';
}

/**
 * Stub of plugin_dir_url().
 *
 * @param string $file Plugin file.
 * @return string Directory URL with a trailing slash.
 */
function plugin_dir_url( $file ) {
	return RSPMEAC_TESTS_PLUGIN_URL;
}

/**
 * Stub of plugin_basename().
 *
 * @param string $file Plugin file.
 * @return string Folder and file name.
 */
function plugin_basename( $file ) {
	return basename( dirname( $file ) ) . '/' . basename( $file );
}

/**
 * Stub of register_activation_hook().
 *
 * @param string   $file     Plugin file.
 * @param callable $callback Activation callback.
 * @return void
 */
function register_activation_hook( $file, $callback ) {
}

/**
 * Stub of register_deactivation_hook().
 *
 * @param string   $file     Plugin file.
 * @param callable $callback Deactivation callback.
 * @return void
 */
function register_deactivation_hook( $file, $callback ) {
}

/**
 * Stub of is_admin(): the tests run outside the admin, so the admin files are not loaded by the main file.
 *
 * @return bool
 */
function is_admin() {
	return false;
}
