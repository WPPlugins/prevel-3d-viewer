<?php
/**
 * Per-post model data: the model file and its display options, stored as post meta.
 * The meta keys are the same as in 1.0 to 1.2, so existing content keeps working.
 *
 * @package Prevel3DViewer
 */

defined( 'ABSPATH' ) || exit;

/**
 * Model fields.
 */
final class PR3D_Model_Fields {

	const NONCE_ACTION = 'pr3d_save_model_fields';
	const NONCE_NAME   = 'pr3d_model_nonce';
	const EXPIRED_FLAG = 'pr3d_box_expired_';

	/**
	 * Field key => meta key.
	 */
	const META = array(
		'model_url'       => '_pr3d_model_url',
		'color'           => '_pr3d_default_color',
		'height'          => '_pr3d_height',
		'background'      => '_pr3d_background',
		'autorotate'      => '_pr3d_autorotate',
		'wc_position'     => '_pr3d_wc_position',
		'poster_url'      => '_pr3d_poster_url',
		'camera_position' => '_pr3d_camera_position',
		'camera_target'   => '_pr3d_camera_target',
	);

	/**
	 * WooCommerce placements.
	 */
	const WC_POSITIONS = array( 'inherit', 'none', 'above', 'below', 'replace' );

	/**
	 * Post types that get the model box.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$types = array( 'post', 'page' );
		if ( post_type_exists( 'product' ) ) {
			$types[] = 'product';
		}
		/**
		 * Filter the post types that can carry a 3D model.
		 *
		 * @param string[] $types Post types.
		 */
		return array_values( array_filter( (array) apply_filters( 'pr3d_post_types', $types ), 'post_type_exists' ) );
	}

	/**
	 * Model data of a post. Empty strings for unset values.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, string>
	 */
	public static function get( $post_id ) {
		$post_id = absint( $post_id );
		$data    = array();
		foreach ( self::META as $key => $meta_key ) {
			$data[ $key ] = $post_id ? (string) get_post_meta( $post_id, $meta_key, true ) : '';
		}
		if ( '' === $data['model_url'] && $post_id ) {
			// Older SPW 3D Viewer data that was never migrated.
			$data['model_url'] = (string) get_post_meta( $post_id, '_product_3d_model_url', true );
		}
		if ( '' === $data['wc_position'] ) {
			$data['wc_position'] = 'inherit';
		}

		/**
		 * Filter the model data of a post.
		 *
		 * @param array $data    Model data.
		 * @param int   $post_id Post ID.
		 */
		return (array) apply_filters( 'pr3d_model_data', $data, $post_id );
	}

	/**
	 * Whether the current visitor may see what belongs to a post: the post is public, or
	 * the visitor is allowed to read it (its author previewing a draft, an editor). A
	 * password-protected post stays closed until its password was entered, for everyone,
	 * as its content does.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_readable( $post_id ) {
		$post_id = absint( $post_id );
		$current = get_post();
		// The post being shown is taken as WordPress shows it: preview plugins open a draft by changing that object only.
		$post = $current instanceof WP_Post && $current->ID === $post_id ? $current : get_post( $post_id );
		if ( ! $post_id || ! $post instanceof WP_Post || post_password_required( $post ) ) {
			return false;
		}
		return is_post_publicly_viewable( $post ) || current_user_can( 'read_post', $post->ID );
	}

	/**
	 * Sanitize model data from a form.
	 *
	 * @param array $input Raw values keyed like META.
	 * @return array<string, string>
	 */
	public static function sanitize( array $input ) {
		$get = static function ( $key ) use ( $input ) {
			return isset( $input[ $key ] ) ? (string) $input[ $key ] : '';
		};

		$color      = sanitize_hex_color( $get( 'color' ) );
		$background = sanitize_hex_color( $get( 'background' ) );
		$position   = sanitize_key( $get( 'wc_position' ) );

		return array(
			'model_url'       => PR3D_Formats::sanitize_model_url( $get( 'model_url' ) ),
			'color'           => $color ? $color : '',
			'height'          => '' === trim( $get( 'height' ) ) ? '' : PR3D_Settings::css_length( $get( 'height' ), '' ),
			'background'      => $background ? $background : '',
			'autorotate'      => '' !== $get( 'autorotate' ) ? '1' : '',
			'wc_position'     => in_array( $position, self::WC_POSITIONS, true ) ? $position : 'inherit',
			'poster_url'      => esc_url_raw( trim( $get( 'poster_url' ) ), array( 'http', 'https' ) ),
			'camera_position' => self::vector( $get( 'camera_position' ) ),
			'camera_target'   => self::vector( $get( 'camera_target' ) ),
		);
	}

	/**
	 * Store sanitized model data. Empty values delete the meta.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $data    Output of sanitize().
	 * @return void
	 */
	public static function store( $post_id, array $data ) {
		foreach ( self::META as $key => $meta_key ) {
			$value = isset( $data[ $key ] ) ? (string) $data[ $key ] : '';
			if ( '' === $value || ( 'wc_position' === $key && 'inherit' === $value ) ) {
				delete_post_meta( $post_id, $meta_key );
			} else {
				update_post_meta( $post_id, $meta_key, $value );
			}
		}
	}

	/**
	 * Three numbers "x,y,z", or empty.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function vector( $value ) {
		$value = preg_replace( '/\s+/', '', (string) $value );
		if ( ! is_string( $value ) || ! preg_match( '/^-?\d{1,6}(\.\d{1,4})?,-?\d{1,6}(\.\d{1,4})?,-?\d{1,6}(\.\d{1,4})?$/', $value ) ) {
			return '';
		}
		return $value;
	}

	/**
	 * Save handler for the post edit screen.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function save_post( $post_id ) {
		if ( ! isset( $_POST[ self::NONCE_NAME ] ) ) {
			return; // Not saved from the 3D Model box (quick edit, REST, code): nothing of ours to save.
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ), self::NONCE_ACTION ) ) {
			// The box was sent from an expired page: keep the old values and tell the user on the next screen.
			set_transient( self::EXPIRED_FLAG . get_current_user_id(), (int) $post_id, 10 * MINUTE_IN_SECONDS );
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$raw = isset( $_POST['pr3d'] ) && is_array( $_POST['pr3d'] ) ? wp_unslash( $_POST['pr3d'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is sanitized in sanitize().
		self::store( $post_id, self::sanitize( (array) $raw ) );

		/**
		 * Fires after the model fields of a post were saved. The nonce and the
		 * capability are already checked; add-ons save their own fields here.
		 *
		 * @param int $post_id Post ID.
		 */
		do_action( 'pr3d_model_fields_save', $post_id );
	}
}
