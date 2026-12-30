<?php
/**
 * Dependencies of the block editor script (no build step).
 *
 * @package Prevel3DViewer
 */

defined( 'ABSPATH' ) || exit;

return array(
	'dependencies' => array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-server-side-render' ),
	'version'      => '1.3.0',
);
