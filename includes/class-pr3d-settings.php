<?php
/**
 * Settings storage. One option (pr3d_options, the same name since 1.0), one sanitize
 * callback, defaults in one place.
 *
 * @package Prevel3DViewer
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings.
 */
final class PR3D_Settings {

	const OPTION = 'pr3d_options';
	const GROUP  = 'pr3d_settings_group';

	/**
	 * Light direction presets the viewer understands.
	 */
	const LIGHT_DIRECTIONS = array( 'front-right-top', 'front-left-top', 'top', 'front', 'left', 'right', 'back', 'bottom' );

	/**
	 * Defaults. Every key the plugin reads must be here.
	 *
	 * @return array
	 */
	public static function defaults() {
		$defaults = array(
			'default_height'        => '500px',
			'background_color'      => '#f8f9fa',
			'progress_bar_color'    => '#333333',
			'default_model_color'   => '#4f5257',
			'controls_position'     => 'bottom-right',
			'fullscreen_enabled'    => true,
			'allowed_formats'       => PR3D_Formats::keys(),
			'autorotate_default'    => false,
			'autorotate_speed'      => 2,
			'wc_auto_insert'        => false,
			'wc_default_position'   => 'none',
			'border_radius'         => '8px',
			'box_shadow'            => 'medium',
			'custom_box_shadow'     => '0 4px 15px rgba(0,0,0,0.2)',
			'border_width'          => '1px',
			'border_color'          => '#dee2e6',
			'lazy_loading'          => true,
			'ambient_intensity'     => 0.75,
			'directional_intensity' => 0.7,
			'light_direction'       => 'front-right-top',
			'light_color'           => '#ffffff',
			'ground_shadow'         => false,
			'shadow_opacity'        => 0.3,
			'max_upload_mb'         => 50,
			'debug_mode'            => false,
			'delete_on_uninstall'   => false,
		);

		/**
		 * Filter the default settings. Add-ons add their own keys here.
		 *
		 * @param array $defaults Defaults.
		 */
		return (array) apply_filters( 'pr3d_settings_defaults', $defaults );
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_init', array( __CLASS__, 'register_setting' ) );
	}

	/**
	 * Register the option with WordPress.
	 *
	 * @return void
	 */
	public static function register_setting() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Read one setting, merged with defaults.
	 *
	 * @param string $key Key from defaults().
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		return wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );
	}

	/**
	 * Sanitize the whole option.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();

		$formats = isset( $input['allowed_formats'] ) ? array_map( 'sanitize_key', (array) $input['allowed_formats'] ) : array();
		$formats = array_values( array_intersect( PR3D_Formats::keys(), $formats ) );
		if ( empty( $formats ) ) {
			$formats = array( 'glb' );
		}

		// An array from the form, or the stored "a,b" string when WordPress sanitizes twice.
		$directions = isset( $input['light_direction'] ) ? $input['light_direction'] : array();
		$directions = is_array( $directions ) ? $directions : explode( ',', (string) $directions );
		$directions = array_map( 'sanitize_key', array_map( 'trim', $directions ) );
		$directions = array_slice( array_values( array_intersect( $directions, self::LIGHT_DIRECTIONS ) ), 0, 3 );
		if ( empty( $directions ) ) {
			$directions = array( 'front-right-top' );
		}

		$clean = array(
			'default_height'        => self::css_length( isset( $input['default_height'] ) ? $input['default_height'] : '', $defaults['default_height'] ),
			'background_color'      => self::color( isset( $input['background_color'] ) ? $input['background_color'] : '', $defaults['background_color'] ),
			'progress_bar_color'    => self::color( isset( $input['progress_bar_color'] ) ? $input['progress_bar_color'] : '', $defaults['progress_bar_color'] ),
			'default_model_color'   => self::color( isset( $input['default_model_color'] ) ? $input['default_model_color'] : '', $defaults['default_model_color'] ),
			'controls_position'     => self::choice( isset( $input['controls_position'] ) ? $input['controls_position'] : '', array( 'bottom-right', 'bottom-left' ), 'bottom-right' ),
			'fullscreen_enabled'    => ! empty( $input['fullscreen_enabled'] ),
			'allowed_formats'       => $formats,
			'autorotate_default'    => ! empty( $input['autorotate_default'] ),
			'autorotate_speed'      => max( 1, min( 10, absint( isset( $input['autorotate_speed'] ) ? $input['autorotate_speed'] : 2 ) ) ),
			'wc_auto_insert'        => ! empty( $input['wc_auto_insert'] ),
			'wc_default_position'   => self::choice( isset( $input['wc_default_position'] ) ? $input['wc_default_position'] : '', array( 'none', 'above', 'below', 'replace' ), 'none' ),
			'border_radius'         => self::css_length( isset( $input['border_radius'] ) ? $input['border_radius'] : '', $defaults['border_radius'], true ),
			'box_shadow'            => self::choice( isset( $input['box_shadow'] ) ? $input['box_shadow'] : '', array( 'none', 'light', 'medium', 'heavy', 'custom' ), 'medium' ),
			'custom_box_shadow'     => self::css_shadow( isset( $input['custom_box_shadow'] ) ? $input['custom_box_shadow'] : '' ),
			'border_width'          => self::css_length( isset( $input['border_width'] ) ? $input['border_width'] : '', $defaults['border_width'], true ),
			'border_color'          => self::color( isset( $input['border_color'] ) ? $input['border_color'] : '', $defaults['border_color'] ),
			'lazy_loading'          => ! empty( $input['lazy_loading'] ),
			'ambient_intensity'     => self::number( isset( $input['ambient_intensity'] ) ? $input['ambient_intensity'] : 0.75, 0, 2 ),
			'directional_intensity' => self::number( isset( $input['directional_intensity'] ) ? $input['directional_intensity'] : 0.7, 0, 2 ),
			'light_direction'       => implode( ',', $directions ),
			'light_color'           => self::color( isset( $input['light_color'] ) ? $input['light_color'] : '', $defaults['light_color'] ),
			'ground_shadow'         => ! empty( $input['ground_shadow'] ),
			'shadow_opacity'        => self::number( isset( $input['shadow_opacity'] ) ? $input['shadow_opacity'] : 0.3, 0, 1 ),
			'max_upload_mb'         => min( 2048, absint( isset( $input['max_upload_mb'] ) ? $input['max_upload_mb'] : 50 ) ),
			'debug_mode'            => ! empty( $input['debug_mode'] ),
			'delete_on_uninstall'   => ! empty( $input['delete_on_uninstall'] ),
		);

		/**
		 * Filter the sanitized settings. Add-ons sanitize their own keys here.
		 *
		 * @param array $clean Sanitized values.
		 * @param array $input Raw form input.
		 */
		return (array) apply_filters( 'pr3d_settings_sanitize', $clean, $input );
	}

	/**
	 * Hex color or the fallback.
	 *
	 * @param mixed  $value    Raw value.
	 * @param string $fallback Fallback.
	 * @return string
	 */
	public static function color( $value, $fallback ) {
		$color = sanitize_hex_color( (string) $value );
		return $color ? $color : $fallback;
	}

	/**
	 * One of the allowed values or the fallback.
	 *
	 * @param mixed  $value    Raw value.
	 * @param array  $allowed  Allowed values.
	 * @param string $fallback Fallback.
	 * @return string
	 */
	public static function choice( $value, array $allowed, $fallback ) {
		$value = sanitize_key( (string) $value );
		return in_array( $value, $allowed, true ) ? $value : $fallback;
	}

	/**
	 * Number clamped to a range.
	 *
	 * @param mixed $value Raw value.
	 * @param float $min   Minimum.
	 * @param float $max   Maximum.
	 * @return float
	 */
	public static function number( $value, $min, $max ) {
		return round( max( (float) $min, min( (float) $max, (float) $value ) ), 2 );
	}

	/**
	 * CSS length such as 500px, 60vh or 100%. A bare number becomes pixels.
	 *
	 * @param mixed  $value      Raw value.
	 * @param string $fallback   Fallback when invalid.
	 * @param bool   $allow_zero Whether 0 is acceptable.
	 * @return string
	 */
	public static function css_length( $value, $fallback, $allow_zero = false ) {
		$value = strtolower( trim( (string) $value ) );
		if ( is_numeric( $value ) ) {
			$value .= 'px';
		}
		if ( ! preg_match( '/^(\d{1,5}(\.\d{1,2})?)(px|em|rem|vh|vw|%)$/', $value, $m ) ) {
			return $fallback;
		}
		if ( ! $allow_zero && 0.0 === (float) $m[1] ) {
			return $fallback;
		}
		return $value;
	}

	/**
	 * A box-shadow value made only of lengths, numbers, commas and colors.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function css_shadow( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value || ! preg_match( '/^[a-z0-9#.,()%\s\-]{1,200}$/i', $value ) ) {
			return '0 4px 15px rgba(0,0,0,0.2)';
		}
		return $value;
	}
}
