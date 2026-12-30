<?php
/**
 * The 3D formats the plugin understands: extension, MIME type, Three.js loader.
 *
 * @package Prevel3DViewer
 */

defined( 'ABSPATH' ) || exit;

/**
 * Format registry.
 */
final class PR3D_Formats {

	/**
	 * All formats.
	 *
	 * @return array<string, array{label: string, mime: string, loader: string}>
	 */
	public static function all() {
		return array(
			'glb'  => array(
				'label'  => 'GLB',
				'mime'   => 'model/gltf-binary',
				'loader' => 'gltf',
			),
			'gltf' => array(
				'label'  => 'glTF',
				'mime'   => 'model/gltf+json',
				'loader' => 'gltf',
			),
			'stl'  => array(
				'label'  => 'STL',
				'mime'   => 'model/stl',
				'loader' => 'stl',
			),
			'obj'  => array(
				'label'  => 'OBJ',
				'mime'   => 'model/obj',
				'loader' => 'obj',
			),
			'fbx'  => array(
				'label'  => 'FBX',
				'mime'   => 'application/octet-stream',
				'loader' => 'fbx',
			),
		);
	}

	/**
	 * Format keys.
	 *
	 * @return string[]
	 */
	public static function keys() {
		return array_keys( self::all() );
	}

	/**
	 * Formats the site owner enabled in settings.
	 *
	 * @return string[]
	 */
	public static function enabled() {
		$enabled = PR3D_Settings::get( 'allowed_formats' );
		$enabled = is_array( $enabled ) ? $enabled : self::keys();
		return array_values( array_intersect( self::keys(), $enabled ) );
	}

	/**
	 * Whether a key is a known format.
	 *
	 * @param string $format Format key.
	 * @return bool
	 */
	public static function is_known( $format ) {
		return isset( self::all()[ $format ] );
	}

	/**
	 * Format key from a URL or file name, empty when unknown.
	 *
	 * @param string $url URL or file name.
	 * @return string
	 */
	public static function from_url( $url ) {
		$path = wp_parse_url( (string) $url, PHP_URL_PATH );
		if ( ! is_string( $path ) || '' === $path ) {
			return '';
		}
		$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		return self::is_known( $ext ) ? $ext : '';
	}

	/**
	 * A model URL, cleaned. Empty when the URL is not a known 3D format.
	 *
	 * @param mixed $url Raw URL.
	 * @return string
	 */
	public static function sanitize_model_url( $url ) {
		$url = esc_url_raw( trim( (string) $url ), array( 'http', 'https' ) );
		if ( '' === $url || '' === self::from_url( $url ) ) {
			return '';
		}
		return $url;
	}

	/**
	 * Accept attribute for file inputs and the media picker.
	 *
	 * @return string
	 */
	public static function accept_attribute() {
		return implode(
			',',
			array_map(
				static function ( $ext ) {
					return '.' . $ext;
				},
				self::enabled()
			)
		);
	}
}
