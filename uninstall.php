<?php
/**
 * Plugin uninstall handler.
 *
 * Runs only when the plugin is deleted from the Plugins screen. Temporary
 * data (the cached index, search results, locks and checkpoints) is always
 * removed. Settings, the per-user notice choice and the capability are kept
 * unless the "Keep settings and data when the plugin is deleted" setting is
 * turned off. Post meta rows (wp_postmeta) are never deleted.
 *
 * @package PostMetaEAC_RotiStudio
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Whether the current site keeps the plugin data.
 *
 * Sites that were never opened after the update to 2.0.0 still have the old
 * opt-in option (delete the data when checked) instead of rspmeac_keep_data.
 *
 * @return bool
 */
function rspmeac_uninstall_keeps_data() {
	$rspmeac_keep = get_option( 'rspmeac_keep_data', null );

	if ( null !== $rspmeac_keep ) {
		return ! empty( $rspmeac_keep );
	}

	return empty( get_option( 'rspmeac_delete_data_on_uninstall', false ) );
}

/**
 * Clean up the current site.
 *
 * @return void
 */
function rspmeac_uninstall_site() {
	global $wpdb;

	// Always: the cached index (and the lock transient of version 1.4.0 and older).
	delete_transient( 'rspmeac_meta_overview' );
	delete_transient( 'rspmeac_meta_overview_lock' );

	// Always: leftover checkpoints, lock rows and cached search results. Their
	// names contain an md5 hash, so they are collected with a prefix query.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup, prefix lookup has no core API.
	$rspmeac_temporary = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( 'rspmeac_op_' ) . '%',
			$wpdb->esc_like( 'rspmeac_lock_' ) . '%',
			$wpdb->esc_like( '_transient_rspmeac_fcs_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_rspmeac_fcs_' ) . '%'
		)
	);

	foreach ( (array) $rspmeac_temporary as $rspmeac_option ) {
		delete_option( $rspmeac_option );
	}

	if ( rspmeac_uninstall_keeps_data() ) {
		return;
	}

	delete_option( 'rspmeac_process_speed' );
	delete_option( 'rspmeac_items_per_page' );
	delete_option( 'rspmeac_keep_data' );
	delete_option( 'rspmeac_fluid_width' );
	delete_option( 'rspmeac_delete_data_on_uninstall' );
	delete_option( 'rspmeac_caps_version' );

	// The per-user dismissal of the backup notice on this site.
	delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . 'rspmeac_backup_notice_dismissed', '', true );

	// The capability: granted to administrators on activation, and possibly
	// to other roles by the site owner.
	foreach ( wp_roles()->role_objects as $rspmeac_role ) {
		if ( $rspmeac_role->has_cap( 'manage_post_meta_cleanup' ) ) {
			$rspmeac_role->remove_cap( 'manage_post_meta_cleanup' );
		}
	}
}

// Every site decides for itself.
if ( is_multisite() ) {
	$rspmeac_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $rspmeac_site_ids as $rspmeac_site_id ) {
		switch_to_blog( (int) $rspmeac_site_id );
		rspmeac_uninstall_site();
		restore_current_blog();
	}
} else {
	rspmeac_uninstall_site();
}
