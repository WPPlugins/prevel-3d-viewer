<?php
/**
 * "3D Model" box on the post, page and product editor. Native WordPress styling,
 * so it sits naturally next to the other boxes.
 *
 * @package Prevel3DViewer
 */

defined( 'ABSPATH' ) || exit;

/**
 * Meta box.
 */
final class PR3D_Meta_Box {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add' ) );
		add_action( 'save_post', array( 'PR3D_Model_Fields', 'save_post' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_pr3d_box_status', array( __CLASS__, 'box_status' ) );
	}

	/**
	 * Add the box.
	 *
	 * @return void
	 */
	public static function add() {
		foreach ( PR3D_Model_Fields::post_types() as $type ) {
			add_meta_box( 'pr3d-model', __( '3D Model', 'prevel-3d-viewer' ), array( __CLASS__, 'render' ), $type, 'normal', 'default' );
		}
	}

	/**
	 * Media picker and box styles on the editor.
	 *
	 * @param string $hook Screen hook.
	 * @return void
	 */
	public static function assets( $hook ) {
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->post_type, PR3D_Model_Fields::post_types(), true ) ) {
			return;
		}
		wp_enqueue_style( 'pr3d-meta-box', PR3D_URL . 'assets/css/meta-box.css', array(), PR3D_VERSION );
		PR3D_Admin::enqueue_media_picker();
		self::expired_notice( $screen );
	}

	/**
	 * If the last save of the 3D Model box came from an expired page, say so once.
	 *
	 * The block editor saves the box in the background and follows the redirect without
	 * running it, so there the answer is fetched after each box save (box_status()).
	 *
	 * @param WP_Screen $screen Current screen.
	 * @return void
	 */
	private static function expired_notice( $screen ) {
		if ( $screen->is_block_editor() ) {
			wp_enqueue_script( 'pr3d-box-status', PR3D_URL . 'assets/js/box-status.js', array( 'wp-data', 'wp-notices', 'wp-dom-ready' ), PR3D_VERSION, true );
			wp_localize_script(
				'pr3d-box-status',
				'pr3dBoxStatus',
				array(
					'url'   => admin_url( 'admin-ajax.php' ),
					'nonce' => wp_create_nonce( 'pr3d_box_status' ),
				)
			);
			return;
		}
		$text = self::take_expired_text();
		if ( '' === $text ) {
			return;
		}
		add_action(
			'admin_notices',
			static function () use ( $text ) {
				echo '<div class="notice notice-error is-dismissible pr3d-expired-notice"><p>' . esc_html( $text ) . '</p></div>';
			}
		);
	}

	/**
	 * The "not saved" text, once: reading it clears it.
	 *
	 * @return string Empty when the last save was fine.
	 */
	private static function take_expired_text() {
		$key = PR3D_Model_Fields::EXPIRED_FLAG . get_current_user_id();
		if ( false === get_transient( $key ) ) {
			return '';
		}
		delete_transient( $key );
		return __( 'The 3D model settings were not saved.', 'prevel-3d-viewer' ) . ' ' . PR3D_Admin::expired_message();
	}

	/**
	 * AJAX for the block editor: was the last box save refused? Always answers in JSON.
	 *
	 * @return void
	 */
	public static function box_status() {
		if ( ! check_ajax_referer( 'pr3d_box_status', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => PR3D_Admin::expired_message() ), 403 );
		}
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'prevel-3d-viewer' ) ), 403 );
		}
		wp_send_json_success( array( 'notice' => self::take_expired_text() ) );
	}

	/**
	 * Box content.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function render( $post ) {
		$model   = PR3D_Model_Fields::get( $post->ID );
		$formats = implode( ', ', array_map( 'strtoupper', PR3D_Formats::enabled() ) );

		wp_nonce_field( PR3D_Model_Fields::NONCE_ACTION, PR3D_Model_Fields::NONCE_NAME );
		?>
		<div class="pr3d-box">
			<p class="pr3d-box__row">
				<label for="pr3d-model-url"><strong><?php esc_html_e( 'Model file', 'prevel-3d-viewer' ); ?></strong></label>
				<span class="pr3d-box__media">
					<input type="url" id="pr3d-model-url" name="pr3d[model_url]" class="widefat" value="<?php echo esc_attr( $model['model_url'] ); ?>" placeholder="https://example.com/model.glb">
					<button type="button" class="button" data-pr3d-media="pr3d-model-url" data-pr3d-kind="model"><?php esc_html_e( 'Choose file', 'prevel-3d-viewer' ); ?></button>
				</span>
				<span class="description">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: list of file formats. */
							__( 'Enabled formats: %s. Show it with the [prevel_3d_viewer] shortcode or the 3D Viewer block.', 'prevel-3d-viewer' ),
							$formats
						)
					);
					?>
				</span>
			</p>

			<?php if ( 'product' === $post->post_type ) : ?>
				<p class="pr3d-box__row">
					<label for="pr3d-wc-position"><strong><?php esc_html_e( 'On the product page', 'prevel-3d-viewer' ); ?></strong></label>
					<select id="pr3d-wc-position" name="pr3d[wc_position]">
						<option value="inherit" <?php selected( $model['wc_position'], 'inherit' ); ?>><?php esc_html_e( 'Use the setting of the plugin', 'prevel-3d-viewer' ); ?></option>
						<?php foreach ( PR3D_Admin::position_choices() as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $model['wc_position'], $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
			<?php endif; ?>

			<details class="pr3d-box__more">
				<summary><?php esc_html_e( 'Display options', 'prevel-3d-viewer' ); ?></summary>
				<div class="pr3d-box__grid">
					<p class="pr3d-box__row">
						<label for="pr3d-height"><?php esc_html_e( 'Height', 'prevel-3d-viewer' ); ?></label>
						<input type="text" id="pr3d-height" name="pr3d[height]" value="<?php echo esc_attr( $model['height'] ); ?>" placeholder="<?php echo esc_attr( (string) PR3D_Settings::get( 'default_height' ) ); ?>">
					</p>
					<p class="pr3d-box__row">
						<label for="pr3d-color"><?php esc_html_e( 'Model colour (STL, OBJ)', 'prevel-3d-viewer' ); ?></label>
						<input type="text" id="pr3d-color" name="pr3d[color]" value="<?php echo esc_attr( $model['color'] ); ?>" placeholder="<?php echo esc_attr( (string) PR3D_Settings::get( 'default_model_color' ) ); ?>" pattern="#[0-9A-Fa-f]{6}" maxlength="7">
					</p>
					<p class="pr3d-box__row">
						<label for="pr3d-background"><?php esc_html_e( 'Background colour', 'prevel-3d-viewer' ); ?></label>
						<input type="text" id="pr3d-background" name="pr3d[background]" value="<?php echo esc_attr( $model['background'] ); ?>" placeholder="<?php echo esc_attr( (string) PR3D_Settings::get( 'background_color' ) ); ?>" pattern="#[0-9A-Fa-f]{6}" maxlength="7">
					</p>
					<p class="pr3d-box__row">
						<label><input type="checkbox" name="pr3d[autorotate]" value="1" <?php checked( '1', $model['autorotate'] ); ?>> <?php esc_html_e( 'Auto-rotate this model', 'prevel-3d-viewer' ); ?></label>
					</p>
					<p class="pr3d-box__row pr3d-box__row--wide">
						<label for="pr3d-poster"><?php esc_html_e( 'Poster image', 'prevel-3d-viewer' ); ?></label>
						<span class="pr3d-box__media">
							<input type="url" id="pr3d-poster" name="pr3d[poster_url]" class="widefat" value="<?php echo esc_attr( $model['poster_url'] ); ?>">
							<button type="button" class="button" data-pr3d-media="pr3d-poster" data-pr3d-kind="image"><?php esc_html_e( 'Choose image', 'prevel-3d-viewer' ); ?></button>
						</span>
						<span class="description"><?php esc_html_e( 'Shown until the model has loaded.', 'prevel-3d-viewer' ); ?></span>
					</p>
					<p class="pr3d-box__row">
						<label for="pr3d-camera-position"><?php esc_html_e( 'Camera position', 'prevel-3d-viewer' ); ?></label>
						<input type="text" id="pr3d-camera-position" name="pr3d[camera_position]" value="<?php echo esc_attr( $model['camera_position'] ); ?>" placeholder="0,0,3.75">
					</p>
					<p class="pr3d-box__row">
						<label for="pr3d-camera-target"><?php esc_html_e( 'Camera looks at', 'prevel-3d-viewer' ); ?></label>
						<input type="text" id="pr3d-camera-target" name="pr3d[camera_target]" value="<?php echo esc_attr( $model['camera_target'] ); ?>" placeholder="0,0,0">
					</p>
				</div>
				<p class="description"><?php esc_html_e( 'Empty fields use the plugin settings. Camera values are x,y,z; the model is scaled to 3 units, so 0,0,3.75 is straight in front.', 'prevel-3d-viewer' ); ?></p>
			</details>

			<?php
			/**
			 * Fires at the end of the 3D Model box. Add-ons print their own fields
			 * here and save them on pr3d_model_fields_save.
			 *
			 * @param WP_Post $post  Post.
			 * @param array   $model Model data.
			 */
			do_action( 'pr3d_model_fields', $post, $model );
			?>
		</div>
		<?php
	}
}
