<?php
/**
 * Viewer markup.
 *
 * Variables: $view (array) from PR3D_Frontend::build_view().
 *
 * @package Prevel3DViewer
 */

defined( 'ABSPATH' ) || exit;

if ( ! isset( $view ) || ! is_array( $view ) ) {
	return;
}

$pr3d_classes = array_merge( array( 'pr3d-viewer-container' ), array_map( 'sanitize_html_class', (array) $view['classes'] ) );
?>
<div id="<?php echo esc_attr( $view['id'] ); ?>" class="<?php echo esc_attr( implode( ' ', $pr3d_classes ) ); ?>"<?php echo PR3D_Frontend::data_attributes( $view ) . PR3D_Frontend::style_attribute( $view ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Both helpers escape every value. ?> role="region" tabindex="0" aria-label="<?php esc_attr_e( '3D model viewer', 'prevel-3d-viewer' ); ?>">
	<?php if ( '' !== (string) $view['poster'] ) : ?>
		<img class="pr3d-poster" src="<?php echo esc_url( $view['poster'] ); ?>" alt="" loading="lazy" decoding="async">
	<?php endif; ?>

	<div class="pr3d-loading-overlay">
		<div class="pr3d-loading-spinner"></div>
		<div class="pr3d-loading-text"><?php esc_html_e( 'Loading 3D model...', 'prevel-3d-viewer' ); ?></div>
		<div class="pr3d-progress-bar"><div class="pr3d-progress-fill"></div></div>
	</div>

	<div class="pr3d-error-overlay" hidden>
		<div class="pr3d-error-message" role="alert"></div>
	</div>

	<div class="pr3d-canvas-container"></div>

	<?php
	/**
	 * Fires inside the viewer box, after the canvas. Extensions can print their
	 * own controls here.
	 *
	 * @param array $view Viewer settings.
	 */
	do_action( 'pr3d_viewer_inside', $view );
	?>

	<div class="pr3d-controls pr3d-controls-<?php echo esc_attr( $view['controls_position'] ); ?>">
		<?php if ( $view['zoom'] ) : ?>
			<button type="button" class="pr3d-btn pr3d-btn-zoom-in" aria-label="<?php esc_attr_e( 'Zoom in', 'prevel-3d-viewer' ); ?>" title="<?php esc_attr_e( 'Zoom in', 'prevel-3d-viewer' ); ?>">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/><line x1="11" y1="8" x2="11" y2="14"/><line x1="8" y1="11" x2="14" y2="11"/></svg>
			</button>
			<button type="button" class="pr3d-btn pr3d-btn-zoom-out" aria-label="<?php esc_attr_e( 'Zoom out', 'prevel-3d-viewer' ); ?>" title="<?php esc_attr_e( 'Zoom out', 'prevel-3d-viewer' ); ?>">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/><line x1="8" y1="11" x2="14" y2="11"/></svg>
			</button>
		<?php endif; ?>

		<button type="button" class="pr3d-btn pr3d-btn-reset" aria-label="<?php esc_attr_e( 'Reset view', 'prevel-3d-viewer' ); ?>" title="<?php esc_attr_e( 'Reset view', 'prevel-3d-viewer' ); ?>">
			<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>
		</button>

		<?php if ( $view['fullscreen'] ) : ?>
			<button type="button" class="pr3d-btn pr3d-btn-fullscreen" aria-label="<?php esc_attr_e( 'Fullscreen', 'prevel-3d-viewer' ); ?>" title="<?php esc_attr_e( 'Fullscreen', 'prevel-3d-viewer' ); ?>">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><polyline points="15 3 21 3 21 9"/><polyline points="9 21 3 21 3 15"/><line x1="21" y1="3" x2="14" y2="10"/><line x1="3" y1="21" x2="10" y2="14"/></svg>
			</button>
		<?php endif; ?>
	</div>
</div>
