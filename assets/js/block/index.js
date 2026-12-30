/**
 * Prevel 3D Viewer - block editor script (no build step).
 *
 * The editor shows a simple preview box; the interactive viewer runs on the
 * published page.
 *
 * @package Prevel3DViewer
 */

( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var MediaUpload = wp.blockEditor.MediaUpload;
	var MediaUploadCheck = wp.blockEditor.MediaUploadCheck;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var ServerSideRender = wp.serverSideRender;
	var PanelBody = wp.components.PanelBody;
	var TextControl = wp.components.TextControl;
	var ToggleControl = wp.components.ToggleControl;
	var RangeControl = wp.components.RangeControl;
	var Button = wp.components.Button;
	var Placeholder = wp.components.Placeholder;
	// The plugin settings an unset block follows (see PR3D_Frontend::register_shortcodes_and_block).
	var defaults = window.pr3dBlockDefaults || { autorotate: false, autorotateSpeed: 2 };

	function chooser( setAttributes, label ) {
		return el( MediaUploadCheck, null,
			el( MediaUpload, {
				onSelect: function ( media ) {
					setAttributes( { url: media.url } );
				},
				render: function ( obj ) {
					return el( Button, { variant: 'secondary', onClick: obj.open }, label );
				}
			} )
		);
	}

	wp.blocks.registerBlockType( 'prevel-3d-viewer/viewer', {
		edit: function ( props ) {
			var a = props.attributes;
			var setAttributes = props.setAttributes;
			var blockProps = useBlockProps();

			var inspector = el( InspectorControls, null,
				el( PanelBody, { title: __( '3D model', 'prevel-3d-viewer' ), initialOpen: true },
					el( TextControl, {
						label: __( 'Model file URL', 'prevel-3d-viewer' ),
						value: a.url,
						onChange: function ( value ) {
							setAttributes( { url: value } );
						},
						help: __( 'GLB, glTF, STL, OBJ or FBX.', 'prevel-3d-viewer' )
					} ),
					chooser( setAttributes, __( 'Choose file', 'prevel-3d-viewer' ) ),
					el( TextControl, {
						label: __( 'Height', 'prevel-3d-viewer' ),
						value: a.height,
						onChange: function ( value ) {
							setAttributes( { height: value } );
						},
						help: __( 'For example 500px or 60vh.', 'prevel-3d-viewer' )
					} ),
					el( TextControl, {
						label: __( 'Background colour', 'prevel-3d-viewer' ),
						value: a.background,
						onChange: function ( value ) {
							setAttributes( { background: value } );
						},
						help: __( 'A hex colour such as #f8f9fa.', 'prevel-3d-viewer' )
					} )
				),
				el( PanelBody, { title: __( 'Viewer options', 'prevel-3d-viewer' ), initialOpen: false },
					el( ToggleControl, {
						label: __( 'Auto-rotate', 'prevel-3d-viewer' ),
						checked: undefined === a.autorotate ? !! defaults.autorotate : !! a.autorotate,
						help: undefined === a.autorotate && undefined === a.autorotateSpeed ? __( 'Not set here: the plugin settings apply.', 'prevel-3d-viewer' ) : null,
						onChange: function ( value ) {
							setAttributes( { autorotate: value } );
						}
					} ),
					el( RangeControl, {
						label: __( 'Rotation speed', 'prevel-3d-viewer' ),
						value: undefined === a.autorotateSpeed ? defaults.autorotateSpeed : a.autorotateSpeed,
						min: 1,
						max: 10,
						step: 1,
						onChange: function ( value ) {
							setAttributes( { autorotateSpeed: value } );
						}
					} ),
					undefined === a.autorotate && undefined === a.autorotateSpeed ? null : el( Button, {
						variant: 'link',
						onClick: function () {
							setAttributes( { autorotate: undefined, autorotateSpeed: undefined } );
						}
					}, __( 'Use the plugin settings', 'prevel-3d-viewer' ) ),
					el( ToggleControl, {
						label: __( 'Fullscreen button', 'prevel-3d-viewer' ),
						checked: !! a.fullscreen,
						onChange: function ( value ) {
							setAttributes( { fullscreen: value } );
						}
					} )
				)
			);

			var content = a.url
				? el( ServerSideRender, { block: 'prevel-3d-viewer/viewer', attributes: a } )
				: el( Placeholder, {
					icon: 'format-image',
					label: __( '3D Viewer', 'prevel-3d-viewer' ),
					instructions: __( 'Upload a 3D model or choose one from the media library.', 'prevel-3d-viewer' )
				}, chooser( setAttributes, __( 'Choose file', 'prevel-3d-viewer' ) ) );

			return el( 'div', blockProps, inspector, content );
		},

		save: function () {
			return null;
		}
	} );
}( window.wp ) );
