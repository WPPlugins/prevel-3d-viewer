<?php
/**
 * Viewer output: shortcode, block and the scripts the page needs.
 *
 * Three.js and its loaders ship inside the plugin. Only the loader of each format
 * used on the page is added.
 *
 * @package Prevel3DViewer
 */

defined( 'ABSPATH' ) || exit;

/**
 * Frontend.
 */
final class PR3D_Frontend {

	const THREE_VERSION = '0.188.0';

	/**
	 * Whether scripts are registered this request.
	 *
	 * @var bool
	 */
	private static $registered = false;

	/**
	 * Whether the shared viewer data was printed.
	 *
	 * @var bool
	 */
	private static $data_added = false;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'init', array( __CLASS__, 'register_shortcodes_and_block' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
	}

	/**
	 * Shortcodes and the block. The names used by earlier versions (3D Viewer Engine
	 * 1.x: [tdve_viewer] and the tdve/viewer block; SPW 3D Viewer: [spw_3d_viewer])
	 * keep rendering, so content written with them does not break.
	 *
	 * @return void
	 */
	public static function register_shortcodes_and_block() {
		add_shortcode( 'prevel_3d_viewer', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'tdve_viewer', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'spw_3d_viewer', array( __CLASS__, 'shortcode' ) );

		$block = register_block_type(
			PR3D_DIR . 'assets/js/block',
			array( 'render_callback' => array( __CLASS__, 'render_block' ) )
		);
		if ( $block instanceof WP_Block_Type && ! WP_Block_Type_Registry::get_instance()->is_registered( 'tdve/viewer' ) ) {
			register_block_type(
				'tdve/viewer',
				array(
					'attributes'      => $block->attributes,
					'render_callback' => array( __CLASS__, 'render_block' ),
					'supports'        => array( 'inserter' => false ),
				)
			);
		}
		if ( $block && ! empty( $block->editor_script_handles ) ) {
			$settings = PR3D_Settings::all();
			foreach ( $block->editor_script_handles as $handle ) {
				wp_set_script_translations( $handle, 'prevel-3d-viewer', PR3D_DIR . 'languages' );
				// What an unset block uses: shown in the editor, applied on the page.
				wp_add_inline_script(
					$handle,
					'window.pr3dBlockDefaults = ' . wp_json_encode(
						array(
							'autorotate'      => ! empty( $settings['autorotate_default'] ),
							'autorotateSpeed' => (float) $settings['autorotate_speed'],
						)
					) . ';',
					'before'
				);
			}
		}
	}

	/**
	 * Register the bundled scripts and styles. Safe to call more than once.
	 *
	 * @return void
	 */
	public static function register_assets() {
		if ( self::$registered ) {
			return;
		}
		self::$registered = true;

		$vendor = PR3D_URL . 'assets/vendor/three/';
		$args   = array(
			'in_footer' => true,
			'strategy'  => 'defer',
		);

		wp_register_style( 'pr3d-viewer', PR3D_URL . 'assets/css/viewer.css', array(), PR3D_VERSION );

		wp_register_script( 'pr3d-three', $vendor . 'three.min.js', array(), self::THREE_VERSION, $args );
		wp_register_script( 'pr3d-orbit-controls', $vendor . 'OrbitControls.min.js', array( 'pr3d-three' ), self::THREE_VERSION, $args );
		wp_register_script( 'pr3d-draco', $vendor . 'DRACOLoader.min.js', array( 'pr3d-three' ), self::THREE_VERSION, $args );
		wp_register_script( 'pr3d-loader-gltf', $vendor . 'GLTFLoader.min.js', array( 'pr3d-three', 'pr3d-draco' ), self::THREE_VERSION, $args );
		wp_register_script( 'pr3d-loader-stl', $vendor . 'STLLoader.min.js', array( 'pr3d-three' ), self::THREE_VERSION, $args );
		wp_register_script( 'pr3d-loader-obj', $vendor . 'OBJLoader.min.js', array( 'pr3d-three' ), self::THREE_VERSION, $args );
		wp_register_script( 'pr3d-loader-fbx', $vendor . 'FBXLoader.min.js', array( 'pr3d-three' ), self::THREE_VERSION, $args );
		wp_register_script( 'pr3d-viewer', PR3D_URL . 'assets/js/viewer.js', array( 'pr3d-three', 'pr3d-orbit-controls' ), PR3D_VERSION, $args );
	}

	/**
	 * Enqueue the viewer and the loader of one format. Extensions call this for any
	 * other model they show.
	 *
	 * @param string $format Format key, such as glb.
	 * @return void
	 */
	public static function enqueue_format( $format ) {
		self::register_assets();

		wp_enqueue_style( 'pr3d-viewer' );
		wp_enqueue_script( 'pr3d-viewer' );

		if ( ! self::$data_added ) {
			self::$data_added = true;
			$data             = array(
				'dracoPath' => PR3D_URL . 'assets/vendor/three/draco/',
				'strings'   => array(
					'error'       => __( 'The 3D model could not be loaded.', 'prevel-3d-viewer' ),
					'noUrl'       => __( 'No 3D model is set.', 'prevel-3d-viewer' ),
					'unsupported' => __( 'This 3D file format is not supported.', 'prevel-3d-viewer' ),
					'noWebgl'     => __( 'Your browser cannot show 3D content (it needs WebGL 2).', 'prevel-3d-viewer' ),
					'timeout'     => __( 'The 3D viewer did not start. Please reload the page.', 'prevel-3d-viewer' ),
				),
			);
			wp_add_inline_script( 'pr3d-viewer', 'window.pr3dViewerData = ' . wp_json_encode( $data ) . ';', 'before' );
		}

		$all = PR3D_Formats::all();
		if ( isset( $all[ $format ] ) ) {
			wp_enqueue_script( 'pr3d-loader-' . $all[ $format ]['loader'] );
		}
	}

	/**
	 * [prevel_3d_viewer] shortcode.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		return (string) PR3D_Plugin::guard(
			static function () use ( $atts ) {
				return self::render( is_array( $atts ) ? $atts : array() );
			},
			''
		);
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_block( $attributes ) {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$atts       = array(
			'url'        => isset( $attributes['url'] ) ? (string) $attributes['url'] : '',
			'height'     => isset( $attributes['height'] ) ? (string) $attributes['height'] : '',
			'background' => isset( $attributes['background'] ) ? (string) $attributes['background'] : '',
			// Auto-rotate and its speed are sent only when the block sets them; otherwise the plugin settings apply.
			'autorotate' => isset( $attributes['autorotate'] ) ? ( $attributes['autorotate'] ? 'true' : 'false' ) : '',
			'fullscreen' => ! isset( $attributes['fullscreen'] ) || ! empty( $attributes['fullscreen'] ) ? 'true' : 'false',
		);
		if ( isset( $attributes['autorotateSpeed'] ) ) {
			$atts['autorotate_speed'] = (string) $attributes['autorotateSpeed'];
		}
		$atts = array_filter(
			$atts,
			static function ( $value ) {
				return '' !== $value;
			}
		);

		// Inside the editor the viewer scripts do not run; show what will be there.
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return self::editor_preview( isset( $atts['url'] ) ? $atts['url'] : '' );
		}

		$html = (string) PR3D_Plugin::guard(
			static function () use ( $atts ) {
				return self::render( $atts );
			},
			''
		);
		if ( '' === $html ) {
			return '';
		}
		return '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
	}

	/**
	 * Static stand-in for the block editor.
	 *
	 * @param string $url Model URL.
	 * @return string
	 */
	private static function editor_preview( $url ) {
		$format = PR3D_Formats::from_url( $url );
		$name   = '' !== $format ? wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) : '';
		if ( '' !== $name ) {
			/* translators: %s: model file name. */
			$text = sprintf( __( '3D model: %s. The interactive viewer shows on the published page.', 'prevel-3d-viewer' ), $name );
		} else {
			$text = __( 'Choose a GLB, glTF, STL, OBJ or FBX file in the block settings.', 'prevel-3d-viewer' );
		}

		return '<div class="pr3d-editor-preview" style="padding:24px;border:1px dashed #8c8f94;text-align:center;">' . esc_html( $text ) . '</div>';
	}

	/**
	 * Build the viewer settings for one viewer.
	 *
	 * Order: shortcode attribute, then the model post's own values, then the
	 * plugin settings.
	 *
	 * @param array $atts Raw attributes.
	 * @return array|null Null when there is no usable model.
	 */
	public static function build_view( array $atts ) {
		$settings = PR3D_Settings::all();
		$bool     = static function ( $value ) {
			return in_array( strtolower( (string) $value ), array( '1', 'true', 'yes', 'on' ), true );
		};
		$att      = static function ( $key ) use ( $atts ) {
			return isset( $atts[ $key ] ) ? trim( (string) $atts[ $key ] ) : '';
		};

		$post_id = absint( $att( 'id' ) );
		if ( ! $post_id && '' === $att( 'url' ) ) {
			$post_id = (int) get_the_ID();
		}
		// The model, poster and options of a post are shown only to visitors who may read that post.
		if ( $post_id && ! PR3D_Model_Fields::is_readable( $post_id ) ) {
			$post_id = 0;
		}
		$model = PR3D_Model_Fields::get( $post_id );

		$url = '' !== $att( 'url' ) ? PR3D_Formats::sanitize_model_url( $att( 'url' ) ) : PR3D_Formats::sanitize_model_url( $model['model_url'] );
		if ( '' === $url ) {
			return null;
		}
		$format = PR3D_Formats::from_url( $url );
		if ( ! in_array( $format, PR3D_Formats::enabled(), true ) ) {
			return null;
		}

		$height     = '' !== $att( 'height' ) ? $att( 'height' ) : ( '' !== $model['height'] ? $model['height'] : $settings['default_height'] );
		$background = '' !== $att( 'background' ) ? $att( 'background' ) : ( '' !== $model['background'] ? $model['background'] : $settings['background_color'] );
		$color      = '' !== $att( 'color' ) ? $att( 'color' ) : ( '' !== $model['color'] ? $model['color'] : $settings['default_model_color'] );
		$autorotate = '' !== $att( 'autorotate' ) ? $bool( $att( 'autorotate' ) ) : ( '1' === $model['autorotate'] || ! empty( $settings['autorotate_default'] ) );
		$poster     = '' !== $att( 'poster' ) ? $att( 'poster' ) : $model['poster_url'];
		$position   = '' !== $att( 'controls_position' ) ? $att( 'controls_position' ) : $settings['controls_position'];

		$view = array(
			'id'                    => wp_unique_id( 'pr3d-viewer-' ),
			'post_id'               => $post_id,
			'model_url'             => $url,
			'format'                => $format,
			'width'                 => PR3D_Settings::css_length( $att( 'width' ), '100%' ),
			'height'                => PR3D_Settings::css_length( $height, $settings['default_height'] ),
			'background'            => PR3D_Settings::color( $background, $settings['background_color'] ),
			'color'                 => PR3D_Settings::color( $color, $settings['default_model_color'] ),
			'progress_color'        => $settings['progress_bar_color'],
			'autorotate'            => $autorotate,
			'autorotate_speed'      => '' !== $att( 'autorotate_speed' ) ? max( 1, min( 10, (float) $att( 'autorotate_speed' ) ) ) : (float) $settings['autorotate_speed'],
			'fullscreen'            => '' !== $att( 'fullscreen' ) ? $bool( $att( 'fullscreen' ) ) : ! empty( $settings['fullscreen_enabled'] ),
			'zoom'                  => '' !== $att( 'zoom' ) ? $bool( $att( 'zoom' ) ) : true,
			'pan'                   => '' !== $att( 'pan' ) ? $bool( $att( 'pan' ) ) : true,
			'lazy'                  => '' !== $att( 'lazy' ) ? $bool( $att( 'lazy' ) ) : ! empty( $settings['lazy_loading'] ),
			'controls_position'     => in_array( $position, array( 'bottom-right', 'bottom-left' ), true ) ? $position : 'bottom-right',
			'poster'                => esc_url_raw( $poster, array( 'http', 'https' ) ),
			'camera_position'       => PR3D_Model_Fields::vector( '' !== $att( 'camera_position' ) ? $att( 'camera_position' ) : $model['camera_position'] ),
			'camera_target'         => PR3D_Model_Fields::vector( '' !== $att( 'camera_target' ) ? $att( 'camera_target' ) : $model['camera_target'] ),
			'ambient_intensity'     => (float) $settings['ambient_intensity'],
			'directional_intensity' => (float) $settings['directional_intensity'],
			'light_direction'       => (string) $settings['light_direction'],
			'light_color'           => $settings['light_color'],
			'ground_shadow'         => ! empty( $settings['ground_shadow'] ),
			'shadow_opacity'        => (float) $settings['shadow_opacity'],
			'border_radius'         => $settings['border_radius'],
			'box_shadow'            => self::box_shadow( $settings ),
			'border'                => $settings['border_width'] . ' solid ' . $settings['border_color'],
			'debug'                 => ! empty( $settings['debug_mode'] ),
			'classes'               => array(),
		);

		/**
		 * Filter one viewer's settings before it is printed. Add-ons can change the
		 * model, add classes or switch features.
		 *
		 * @param array $view Viewer settings.
		 * @param array $atts Raw shortcode or block attributes.
		 */
		$view = (array) apply_filters( 'pr3d_viewer_attributes', $view, $atts );

		return '' === (string) $view['model_url'] ? null : $view;
	}

	/**
	 * Render one viewer.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function render( array $atts ) {
		$view = self::build_view( $atts );
		if ( null === $view ) {
			return '';
		}

		self::enqueue_format( (string) $view['format'] );

		/**
		 * Fires after the viewer's own scripts are queued. Add-ons queue theirs here.
		 *
		 * @param array $view Viewer settings.
		 */
		do_action( 'pr3d_viewer_enqueue', $view );

		ob_start();
		include PR3D_DIR . 'templates/viewer.php';
		return (string) ob_get_clean();
	}

	/**
	 * The data-* attributes of a viewer, escaped.
	 *
	 * @param array $view Viewer settings.
	 * @return string
	 */
	public static function data_attributes( array $view ) {
		$map = array(
			'post-id'               => $view['post_id'] ? (string) absint( $view['post_id'] ) : '',
			'model-url'             => esc_url( (string) $view['model_url'] ),
			'format'                => $view['format'],
			'background'            => $view['background'],
			'autorotate'            => $view['autorotate'] ? 'true' : 'false',
			'autorotate-speed'      => $view['autorotate_speed'],
			'fullscreen'            => $view['fullscreen'] ? 'true' : 'false',
			'zoom'                  => $view['zoom'] ? 'true' : 'false',
			'pan'                   => $view['pan'] ? 'true' : 'false',
			'lazy'                  => $view['lazy'] ? 'true' : 'false',
			'default-color'         => $view['color'],
			'progress-color'        => $view['progress_color'],
			'poster'                => esc_url( (string) $view['poster'] ),
			'camera-position'       => $view['camera_position'],
			'camera-target'         => $view['camera_target'],
			'ambient-intensity'     => $view['ambient_intensity'],
			'directional-intensity' => $view['directional_intensity'],
			'light-direction'       => $view['light_direction'],
			'light-color'           => $view['light_color'],
			'ground-shadow'         => $view['ground_shadow'] ? 'true' : 'false',
			'shadow-opacity'        => $view['shadow_opacity'],
			'debug'                 => $view['debug'] ? 'true' : 'false',
		);

		$out = '';
		foreach ( $map as $name => $value ) {
			if ( '' === (string) $value ) {
				continue;
			}
			$out .= ' data-' . $name . '="' . esc_attr( (string) $value ) . '"';
		}
		return $out;
	}

	/**
	 * Inline CSS custom properties of a viewer, escaped.
	 *
	 * @param array $view Viewer settings.
	 * @return string
	 */
	public static function style_attribute( array $view ) {
		$vars = array(
			'--pr3d-width'    => $view['width'],
			'--pr3d-height'   => $view['height'],
			'--pr3d-bg'       => $view['background'],
			'--pr3d-radius'   => $view['border_radius'],
			'--pr3d-shadow'   => $view['box_shadow'],
			'--pr3d-border'   => $view['border'],
			'--pr3d-progress' => $view['progress_color'],
		);
		$css  = '';
		foreach ( $vars as $name => $value ) {
			$css .= $name . ':' . $value . ';';
		}
		return ' style="' . esc_attr( $css ) . '"';
	}

	/**
	 * Box shadow value from the preset.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	private static function box_shadow( array $settings ) {
		switch ( $settings['box_shadow'] ) {
			case 'none':
				return 'none';
			case 'light':
				return '0 2px 8px rgba(0,0,0,0.1)';
			case 'heavy':
				return '0 8px 30px rgba(0,0,0,0.3)';
			case 'custom':
				return (string) $settings['custom_box_shadow'];
			default:
				return '0 4px 15px rgba(0,0,0,0.2)';
		}
	}
}
