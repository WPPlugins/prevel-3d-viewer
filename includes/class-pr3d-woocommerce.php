<?php
/**
 * WooCommerce product pages: show the product's 3D model above or below the
 * gallery, or in place of it.
 *
 * Classic themes: the single product hooks. Block themes: WooCommerce draws the
 * page with blocks and fires the classic hooks only for compatibility, in a place
 * that is not next to the gallery; there the viewer is attached to the product
 * image gallery block instead.
 *
 * @package Prevel3DViewer
 */

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce placement.
 */
final class PR3D_WooCommerce {

	/**
	 * Hooks. Does nothing when WooCommerce is not active.
	 *
	 * @return void
	 */
	public static function register() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		add_action( 'woocommerce_before_single_product_summary', array( __CLASS__, 'before_summary' ), 5 );
		add_action( 'woocommerce_after_single_product_summary', array( __CLASS__, 'after_summary' ), 5 );
		foreach ( self::GALLERY_BLOCKS as $block ) {
			add_filter( 'render_block_' . $block, array( __CLASS__, 'gallery_block' ), 10, 2 );
		}
	}

	/**
	 * Product gallery blocks of WooCommerce (the older and the newer one).
	 */
	const GALLERY_BLOCKS = array( 'woocommerce/product-image-gallery', 'woocommerce/product-gallery' );

	/**
	 * Whether the product page is drawn with blocks.
	 *
	 * @return bool
	 */
	private static function block_template() {
		return function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();
	}

	/**
	 * Block themes: put the viewer above, below or in place of the gallery block.
	 *
	 * @param string $content Block HTML.
	 * @param array  $block   Block data.
	 * @return string
	 */
	public static function gallery_block( $content, $block ) {
		unset( $block );
		return (string) PR3D_Plugin::guard(
			static function () use ( $content ) {
				$product_id = self::current_product_id();
				if ( ! $product_id || ! is_singular( 'product' ) ) {
					return $content;
				}
				$position = self::position( $product_id );
				if ( 'none' === $position ) {
					return $content;
				}
				$viewer = self::html( $product_id, $position, 'block' );
				if ( '' === $viewer ) {
					return $content;
				}
				if ( 'replace' === $position ) {
					return $viewer;
				}
				return 'below' === $position ? $content . $viewer : $viewer . $content;
			},
			$content
		);
	}

	/**
	 * Where the model of a product goes: none, above, below or replace.
	 * The product's own choice wins; "inherit" uses the settings.
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	public static function position( $product_id ) {
		$model = PR3D_Model_Fields::get( $product_id );
		if ( '' === $model['model_url'] ) {
			return 'none';
		}
		if ( 'inherit' !== $model['wc_position'] ) {
			return $model['wc_position'];
		}
		if ( ! PR3D_Settings::get( 'wc_auto_insert' ) ) {
			return 'none';
		}
		return (string) PR3D_Settings::get( 'wc_default_position' );
	}

	/**
	 * Above the gallery, or in place of it.
	 *
	 * @return void
	 */
	public static function before_summary() {
		PR3D_Plugin::guard(
			static function () {
				$product_id = self::current_product_id();
				if ( ! $product_id || self::block_template() ) {
					return;
				}
				$position = self::position( $product_id );
				if ( 'above' !== $position && 'replace' !== $position ) {
					return;
				}
				$viewer = self::html( $product_id, $position, 'classic' );
				if ( '' === $viewer ) {
					return;
				}
				remove_action( 'woocommerce_before_single_product_summary', 'woocommerce_show_product_images', 20 );
				// The column carries the theme's "images" class, so it gets the width the theme gives the gallery.
				echo '<div class="images pr3d-wc-column pr3d-wc-column--' . esc_attr( $position ) . '">';
				echo $viewer; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The viewer template escapes its output.
				if ( 'above' === $position && function_exists( 'woocommerce_show_product_images' ) ) {
					woocommerce_show_product_images();
				}
				echo '</div>';
			}
		);
	}

	/**
	 * Below the product summary.
	 *
	 * @return void
	 */
	public static function after_summary() {
		PR3D_Plugin::guard(
			static function () {
				$product_id = self::current_product_id();
				if ( $product_id && ! self::block_template() && 'below' === self::position( $product_id ) ) {
					echo self::html( $product_id, 'below', 'classic' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The viewer template escapes its output.
				}
			}
		);
	}

	/**
	 * The viewer of a product in its placement wrapper ('' when there is nothing to show).
	 *
	 * @param int    $product_id Product ID.
	 * @param string $position   Placement.
	 * @param string $template   "classic" or "block".
	 * @return string
	 */
	private static function html( $product_id, $position, $template ) {
		$html = PR3D_Frontend::render( array( 'id' => (string) $product_id ) );
		if ( '' === $html ) {
			return '';
		}
		$class = 'pr3d-wc-viewer-wrap pr3d-wc-viewer-wrap--' . sanitize_html_class( $position ) . ' pr3d-wc-viewer-wrap--' . sanitize_html_class( $template );
		return '<div class="' . esc_attr( $class ) . '">' . $html . '</div>';
	}

	/**
	 * ID of the product being shown.
	 *
	 * @return int
	 */
	private static function current_product_id() {
		global $product;
		if ( is_object( $product ) && method_exists( $product, 'get_id' ) ) {
			return (int) $product->get_id();
		}
		return is_singular( 'product' ) ? (int) get_the_ID() : 0;
	}
}
