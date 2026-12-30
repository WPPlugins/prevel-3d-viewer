<?php
/**
 * Model uploads to the media library.
 *
 * Only the formats enabled in settings are allowed, only for users who can upload
 * files, and only after the file content matches its extension. A size limit from
 * settings applies on top of the server limit.
 *
 * @package Prevel3DViewer
 */

defined( 'ABSPATH' ) || exit;

/**
 * Upload rules.
 */
final class PR3D_Upload {

	/**
	 * How many bytes of a text file are inspected.
	 */
	const HEAD_BYTES = 1048576;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'upload_mimes', array( __CLASS__, 'mimes' ) );
		add_filter( 'wp_check_filetype_and_ext', array( __CLASS__, 'check_filetype' ), 10, 3 );
		add_filter( 'wp_handle_upload_prefilter', array( __CLASS__, 'prefilter' ) );
		add_filter( 'wp_handle_sideload_prefilter', array( __CLASS__, 'prefilter' ) );
	}

	/**
	 * Add the enabled 3D formats for users who can upload.
	 *
	 * @param array $mimes Allowed MIME types.
	 * @return array
	 */
	public static function mimes( $mimes ) {
		if ( ! current_user_can( 'upload_files' ) ) {
			return $mimes;
		}
		$all = PR3D_Formats::all();
		foreach ( PR3D_Formats::enabled() as $ext ) {
			$mimes[ $ext ] = $all[ $ext ]['mime'];
		}
		return $mimes;
	}

	/**
	 * Decide the file type of a 3D model from its content, not from what the
	 * server's file info guesses (it does not know these formats).
	 *
	 * @param array  $data     Values WordPress found: ext, type, proper_filename.
	 * @param string $file     Full path to the uploaded file.
	 * @param string $filename The file name as uploaded.
	 * @return array
	 */
	public static function check_filetype( $data, $file, $filename ) {
		$ext = strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) );
		if ( ! PR3D_Formats::is_known( $ext ) ) {
			return $data;
		}

		$rejected = array(
			'ext'             => false,
			'type'            => false,
			'proper_filename' => false,
		);

		if ( ! in_array( $ext, PR3D_Formats::enabled(), true ) || ! current_user_can( 'upload_files' ) ) {
			return $rejected;
		}

		if ( ! self::content_matches( $file, $ext ) ) {
			PR3D_Plugin::log( sprintf( 'Rejected upload %s: content does not match the .%s format.', sanitize_file_name( (string) $filename ), $ext ), 'warning' );
			return $rejected;
		}

		$all = PR3D_Formats::all();
		return array(
			'ext'             => $ext,
			'type'            => $all[ $ext ]['mime'],
			'proper_filename' => false,
		);
	}

	/**
	 * Size limit from settings, with a message the user understands.
	 *
	 * @param array $file Upload array: name, size, tmp_name, error.
	 * @return array
	 */
	public static function prefilter( $file ) {
		if ( ! is_array( $file ) || ! empty( $file['error'] ) || empty( $file['name'] ) ) {
			return $file;
		}
		$ext = strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
		if ( ! PR3D_Formats::is_known( $ext ) ) {
			return $file;
		}

		$limit_mb = absint( PR3D_Settings::get( 'max_upload_mb' ) );
		$size     = isset( $file['size'] ) ? (int) $file['size'] : 0;
		if ( $limit_mb > 0 && $size > $limit_mb * MB_IN_BYTES ) {
			$file['error'] = sprintf(
				/* translators: 1: file size, 2: size limit. */
				__( 'This 3D model is %1$s. The limit set in 3D Viewer settings is %2$s.', 'prevel-3d-viewer' ),
				size_format( $size, 1 ),
				size_format( $limit_mb * MB_IN_BYTES )
			);
		}
		return $file;
	}

	/**
	 * Whether a file's content is really the format its extension says.
	 *
	 * @param string $path File path.
	 * @param string $ext  Format key.
	 * @return bool
	 */
	public static function content_matches( $path, $ext ) {
		if ( ! is_string( $path ) || '' === $path || ! is_readable( $path ) ) {
			return false;
		}
		$size = (int) filesize( $path );
		if ( $size <= 0 ) {
			return false;
		}
		$head = self::read_head( $path, self::HEAD_BYTES );
		if ( '' === $head ) {
			return false;
		}

		switch ( $ext ) {
			case 'glb':
				return self::is_glb( $head, $size );
			case 'gltf':
				return self::is_text( $head ) && self::is_gltf( $head, $path, $size );
			case 'stl':
				return self::is_stl( $head, $size );
			case 'obj':
				return self::is_text( $head ) && self::is_obj( $head );
			case 'fbx':
				return self::is_fbx( $head );
		}
		return false;
	}

	/**
	 * Read the first bytes of a file.
	 *
	 * @param string $path  File path.
	 * @param int    $bytes Byte count.
	 * @return string
	 */
	private static function read_head( $path, $bytes ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local temp file of the upload.
		$head = file_get_contents( $path, false, null, 0, $bytes );
		return is_string( $head ) ? $head : '';
	}

	/**
	 * Text file without NUL bytes and without markup or code that a browser or
	 * PHP could run if the file were served with the wrong type.
	 *
	 * @param string $head File head.
	 * @return bool
	 */
	private static function is_text( $head ) {
		if ( false !== strpos( $head, "\0" ) ) {
			return false;
		}
		return ! preg_match( '/<\?(php|=)|<script|<html|<iframe|<svg|<body/i', $head );
	}

	/**
	 * Binary glTF: "glTF" magic, version 1 or 2, declared length within the file.
	 *
	 * @param string $head File head.
	 * @param int    $size File size.
	 * @return bool
	 */
	private static function is_glb( $head, $size ) {
		if ( strlen( $head ) < 12 || 'glTF' !== substr( $head, 0, 4 ) ) {
			return false;
		}
		$header = unpack( 'Vversion/Vlength', substr( $head, 4, 8 ) );
		if ( ! is_array( $header ) ) {
			return false;
		}
		return in_array( (int) $header['version'], array( 1, 2 ), true ) && (int) $header['length'] <= $size && (int) $header['length'] >= 12;
	}

	/**
	 * JSON glTF: a JSON object with an "asset" member.
	 *
	 * @param string $head File head.
	 * @param string $path File path.
	 * @param int    $size File size.
	 * @return bool
	 */
	private static function is_gltf( $head, $path, $size ) {
		if ( '{' !== substr( ltrim( $head, "\xEF\xBB\xBF \t\r\n" ), 0, 1 ) ) {
			return false;
		}
		if ( $size <= 8 * MB_IN_BYTES ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local temp file of the upload.
			$json = json_decode( (string) file_get_contents( $path ), true );
			return is_array( $json ) && isset( $json['asset'] ) && is_array( $json['asset'] );
		}
		return false !== strpos( $head, '"asset"' );
	}

	/**
	 * STL: binary (84-byte header, 50 bytes per triangle) or ASCII (solid ... facet).
	 *
	 * @param string $head File head.
	 * @param int    $size File size.
	 * @return bool
	 */
	private static function is_stl( $head, $size ) {
		if ( strlen( $head ) >= 84 ) {
			$count = unpack( 'Vcount', substr( $head, 80, 4 ) );
			if ( is_array( $count ) && (int) $count['count'] > 0 && 84 + 50 * (int) $count['count'] === $size ) {
				return true;
			}
		}
		if ( ! self::is_text( $head ) ) {
			return false;
		}
		return 0 === stripos( ltrim( $head ), 'solid' ) && false !== stripos( $head, 'facet' );
	}

	/**
	 * Wavefront OBJ: at least one vertex line.
	 *
	 * @param string $head File head.
	 * @return bool
	 */
	private static function is_obj( $head ) {
		return (bool) preg_match( '/^\s*v\s+-?[\d.]/m', $head );
	}

	/**
	 * FBX: binary magic or the ASCII header.
	 *
	 * @param string $head File head.
	 * @return bool
	 */
	private static function is_fbx( $head ) {
		if ( 0 === strpos( $head, 'Kaydara FBX Binary' ) ) {
			return true;
		}
		return self::is_text( $head ) && ( false !== strpos( $head, 'FBXHeaderExtension' ) || 0 === strpos( ltrim( $head ), '; FBX' ) );
	}
}
