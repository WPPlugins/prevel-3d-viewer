<?php
/**
 * System report: the first thing support asks for.
 *
 * Plain text, read only, generated on our own admin page. Nothing is sent
 * anywhere; the administrator copies it into a support request.
 *
 * @package Prevel3DViewer
 */

defined( 'ABSPATH' ) || exit;

/**
 * System report.
 */
final class PR3D_System_Report {

	/**
	 * Collect environment facts as label => value pairs, grouped.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function collect() {
		global $wpdb, $wp_version;

		$theme  = wp_get_theme();
		$parent = $theme->parent();

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$plugins     = array();
		$all_plugins = get_plugins();
		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			if ( isset( $all_plugins[ $file ] ) ) {
				$plugins[ $all_plugins[ $file ]['Name'] ] = $all_plugins[ $file ]['Version'];
			}
		}
		ksort( $plugins, SORT_NATURAL | SORT_FLAG_CASE );

		$set = PR3D_Settings::all();

		return array(
			'Plugin'         => array(
				'Name'          => 'Prevel 3D Viewer',
				'Version'       => PR3D_VERSION,
				'Pro add-on'    => defined( 'PR3DPRO_VERSION' ) ? (string) constant( 'PR3DPRO_VERSION' ) : 'not active',
				'Formats'       => implode( ', ', PR3D_Formats::enabled() ),
				'Upload limit'  => absint( $set['max_upload_mb'] ) > 0 ? absint( $set['max_upload_mb'] ) . ' MB' : 'server limit',
				'Product pages' => $set['wc_auto_insert'] ? (string) $set['wc_default_position'] : 'off',
				'Lazy loading'  => $set['lazy_loading'] ? 'on' : 'off',
				'Last error'    => self::last_error(),
				'Three.js'      => PR3D_Frontend::THREE_VERSION . ' (bundled)',
			),
			'Environment'    => array(
				'Site'         => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
				'WordPress'    => (string) $wp_version,
				'WooCommerce'  => defined( 'WC_VERSION' ) ? WC_VERSION : 'not active',
				'PHP'          => PHP_VERSION,
				'Database'     => method_exists( $wpdb, 'db_server_info' ) ? (string) $wpdb->db_server_info() : (string) $wpdb->db_version(),
				'Server'       => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : 'unknown',
				'Upload limit' => size_format( (int) wp_max_upload_size() ),
				'Memory limit' => (string) ini_get( 'memory_limit' ),
				'Multisite'    => is_multisite() ? 'yes' : 'no',
				'Object cache' => wp_using_ext_object_cache() ? 'persistent' : 'none',
				'Debug mode'   => ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ? 'on' : 'off',
				'Locale'       => get_locale(),
			),
			'Theme'          => array(
				'Theme'        => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
				'Parent theme' => $parent ? $parent->get( 'Name' ) . ' ' . $parent->get( 'Version' ) : 'none',
				'Block theme'  => ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) ? 'yes' : 'no',
			),
			'Active plugins' => $plugins,
		);
	}

	/**
	 * Stored error, if any.
	 *
	 * @return string
	 */
	private static function last_error() {
		$error = get_option( PR3D_Plugin::OPTION_ERROR );
		if ( ! is_array( $error ) || empty( $error['message'] ) ) {
			return 'none';
		}
		return (string) $error['message'] . ' (' . gmdate( 'Y-m-d H:i', (int) $error['time'] ) . ' UTC)';
	}

	/**
	 * Report as copyable plain text.
	 *
	 * @return string
	 */
	public static function as_text() {
		$lines = array();
		foreach ( self::collect() as $group => $rows ) {
			$lines[] = '### ' . $group;
			foreach ( $rows as $label => $value ) {
				$lines[] = $label . ': ' . $value;
			}
			$lines[] = '';
		}
		return implode( "\n", $lines );
	}
}
