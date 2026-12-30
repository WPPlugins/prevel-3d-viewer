<?php
/**
 * Plugin bootstrap with safe failure.
 *
 * If anything in our own code throws, the plugin switches its features off, writes
 * the error to the log and tells the administrator on our own page. The site keeps
 * working; a broken 3D viewer never takes a product page down with it.
 *
 * @package Prevel3DViewer
 */

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class.
 */
final class PR3D_Plugin {

	const OPTION_ERROR   = 'pr3d_last_error';
	const OPTION_VERSION = 'pr3d_version';
	const LOG_SOURCE     = 'prevel-3d-viewer';

	/**
	 * Load files and register hooks. Never lets an exception escape.
	 *
	 * @return void
	 */
	public static function boot() {
		if ( version_compare( PHP_VERSION, PR3D_MIN_PHP, '<' ) || version_compare( (string) get_bloginfo( 'version' ), PR3D_MIN_WP, '<' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'requirements_notice' ) );
			return;
		}

		try {
			require_once PR3D_DIR . 'includes/class-pr3d-settings.php';
			require_once PR3D_DIR . 'includes/class-pr3d-formats.php';
			require_once PR3D_DIR . 'includes/class-pr3d-upload.php';
			require_once PR3D_DIR . 'includes/class-pr3d-model-fields.php';
			require_once PR3D_DIR . 'includes/class-pr3d-frontend.php';
			require_once PR3D_DIR . 'includes/class-pr3d-woocommerce.php';

			PR3D_Settings::register();
			PR3D_Upload::register();
			PR3D_Frontend::register();
			PR3D_WooCommerce::register();

			add_action( 'init', array( __CLASS__, 'maybe_upgrade' ), 5 );

			if ( is_admin() ) {
				require_once PR3D_DIR . 'includes/ui/class-pr3d-ui.php';
				require_once PR3D_DIR . 'includes/class-pr3d-system-report.php';
				require_once PR3D_DIR . 'includes/class-pr3d-meta-box.php';
				require_once PR3D_DIR . 'includes/class-pr3d-admin.php';
				PR3D_Meta_Box::register();
				PR3D_Admin::register();
			}

			/**
			 * Fires once the free plugin is loaded. Add-ons hook in here.
			 */
			do_action( 'pr3d_loaded' );
		} catch ( \Throwable $e ) {
			self::fail( $e );
		}
	}

	/**
	 * Requirement notice. Translated inside the callback, never before init.
	 *
	 * @return void
	 */
	public static function requirements_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html(
			sprintf(
				/* translators: 1: required PHP version, 2: required WordPress version. */
				__( 'Prevel 3D Viewer is paused: it needs PHP %1$s and WordPress %2$s or newer.', 'prevel-3d-viewer' ),
				PR3D_MIN_PHP,
				PR3D_MIN_WP
			)
		) . '</p></div>';
	}

	/**
	 * Run a callback from a hook with the same protection as boot().
	 *
	 * @param callable $callback Work to run.
	 * @param mixed    $fallback Value returned when the callback fails (for filters).
	 * @return mixed
	 */
	public static function guard( callable $callback, $fallback = null ) {
		try {
			return $callback();
		} catch ( \Throwable $e ) {
			self::fail( $e );
			return $fallback;
		}
	}

	/**
	 * Record a failure without breaking the request.
	 *
	 * @param \Throwable $e Error.
	 * @return void
	 */
	public static function fail( \Throwable $e ) {
		$message = sprintf( '%s in %s:%d', $e->getMessage(), wp_basename( $e->getFile() ), $e->getLine() );
		self::log( $message, 'error' );
		update_option(
			self::OPTION_ERROR,
			array(
				'message' => $message,
				'time'    => time(),
				'version' => PR3D_VERSION,
			),
			false
		);
	}

	/**
	 * Write to WooCommerce > Status > Logs when WooCommerce is active, otherwise to the PHP
	 * error log, and only when WP_DEBUG_LOG is on.
	 *
	 * @param string $message Message.
	 * @param string $level   PSR-3 level.
	 * @return void
	 */
	public static function log( $message, $level = 'info' ) {
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->log( $level, $message, array( 'source' => self::LOG_SOURCE ) );
			return;
		}
		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( '[prevel-3d-viewer] ' . $level . ': ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Only with WP_DEBUG_LOG on, when WooCommerce's logger is missing.
		}
	}

	/**
	 * Activation: store the version and copy data from the older SPW 3D Viewer.
	 * Old data is copied, never deleted.
	 *
	 * @return void
	 */
	public static function activate() {
		add_option( self::OPTION_VERSION, PR3D_VERSION );
		self::migrate_from_tdve();
		self::migrate_from_spw();
	}

	/**
	 * Runs once after an update. 1.3.0 dropped the CDN source and the free-tier limits;
	 * the stored values are left in place (harmless) so a downgrade still works.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		$stored = (string) get_option( self::OPTION_VERSION, '' );
		if ( PR3D_VERSION === $stored ) {
			return;
		}
		update_option( self::OPTION_VERSION, PR3D_VERSION );
		self::migrate_from_tdve();
	}

	/**
	 * Copy settings and post meta saved under the plugin's earlier name (3D Viewer Engine,
	 * prefix tdve) once. Every post meta key with the old prefix is copied.
	 * Nothing old is deleted, so going back to the old plugin still works.
	 *
	 * @return void
	 */
	private static function migrate_from_tdve() {
		if ( get_option( 'pr3d_migrated_from_tdve' ) ) {
			return;
		}
		global $wpdb;

		$old = get_option( 'tdve_options' );
		if ( is_array( $old ) && ! is_array( get_option( 'pr3d_options' ) ) ) {
			update_option( 'pr3d_options', $old );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time migration.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_tdve_' ) . '%' ) );
		foreach ( (array) $rows as $row ) {
			$new_key = '_pr3d_' . substr( (string) $row->meta_key, 6 );
			if ( ! metadata_exists( 'post', (int) $row->post_id, $new_key ) ) {
				add_post_meta( (int) $row->post_id, $new_key, maybe_unserialize( $row->meta_value ) );
			}
		}

		update_option( 'pr3d_migrated_from_tdve', true, false );
	}

	/**
	 * Copy settings and post meta from the old internal plugin (SPW 3D Viewer).
	 *
	 * @return void
	 */
	private static function migrate_from_spw() {
		if ( get_option( 'pr3d_migrated_from_spw' ) ) {
			return;
		}
		$old = get_option( 'spw_3d_viewer_options' );
		if ( ! is_array( $old ) ) {
			return;
		}

		$current = (array) get_option( 'pr3d_options', array() );
		$keys    = array( 'default_height', 'background_color', 'allowed_formats', 'fullscreen_enabled', 'controls_position', 'border_radius', 'box_shadow', 'custom_box_shadow', 'border_width', 'border_color' );
		foreach ( $keys as $key ) {
			if ( isset( $old[ $key ] ) && ! isset( $current[ $key ] ) ) {
				$current[ $key ] = $old[ $key ];
			}
		}
		update_option( 'pr3d_options', $current );

		$meta_map = array(
			'_product_3d_model_url'     => '_pr3d_model_url',
			'_product_3d_default_color' => '_pr3d_default_color',
		);
		foreach ( $meta_map as $old_key => $new_key ) {
			$post_ids = get_posts(
				array(
					'post_type'      => 'any',
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'meta_key'       => $old_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-time migration on activation.
				)
			);
			foreach ( $post_ids as $post_id ) {
				if ( '' === (string) get_post_meta( $post_id, $new_key, true ) ) {
					update_post_meta( $post_id, $new_key, get_post_meta( $post_id, $old_key, true ) );
				}
			}
		}

		update_option( 'pr3d_migrated_from_spw', true );
	}
}
