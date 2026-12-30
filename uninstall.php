<?php
/**
 * Uninstall. Deletes data only when the administrator turned on
 * "Delete settings and model links when the plugin is deleted". Model files in
 * the media library are never deleted.
 *
 * @package Prevel3DViewer
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove this plugin's data from the current site, if the site asked for it.
 *
 * @return void
 */
function pr3d_uninstall_site() {
	$options = get_option( 'pr3d_options' );
	if ( ! is_array( $options ) || empty( $options['delete_on_uninstall'] ) ) {
		return;
	}

	foreach ( array( 'pr3d_options', 'pr3d_version', 'pr3d_last_error', 'pr3d_migrated_from_spw', 'pr3d_migrated_from_tdve' ) as $option ) {
		delete_option( $option );
	}

	$meta_keys = array(
		'_pr3d_model_url',
		'_pr3d_default_color',
		'_pr3d_height',
		'_pr3d_background',
		'_pr3d_autorotate',
		'_pr3d_wc_position',
		'_pr3d_poster_url',
		'_pr3d_camera_position',
		'_pr3d_camera_target',
	);
	foreach ( $meta_keys as $key ) {
		delete_post_meta_by_key( $key );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $pr3d_site_id ) {
		switch_to_blog( (int) $pr3d_site_id );
		pr3d_uninstall_site();
		restore_current_blog();
	}
} else {
	pr3d_uninstall_site();
}
