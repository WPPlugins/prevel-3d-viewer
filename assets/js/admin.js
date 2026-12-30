/**
 * Prevel 3D Viewer - media picker for model and poster fields.
 * Buttons carry data-pr3d-media="<input id>" and data-pr3d-kind="model|image".
 */
( function () {
	'use strict';

	var settings = window.pr3dAdmin || { formats: [], modelMimes: [], strings: {} };
	var strings = settings.strings || {};

	function extensionOf( url ) {
		return ( ( url || '' ).split( '?' )[ 0 ].split( '#' )[ 0 ].split( '.' ).pop() || '' ).toLowerCase();
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-pr3d-media]' );
		if ( ! button || ! window.wp || ! window.wp.media ) {
			return;
		}
		event.preventDefault();

		var input = document.getElementById( button.getAttribute( 'data-pr3d-media' ) );
		if ( ! input ) {
			return;
		}
		var isModel = button.getAttribute( 'data-pr3d-kind' ) !== 'image';
		var frame = window.wp.media( {
			title: isModel ? strings.chooseModel : strings.chooseImage,
			button: { text: strings.use },
			multiple: false,
			library: isModel ? {} : { type: 'image' }
		} );

		frame.on( 'select', function () {
			var file = frame.state().get( 'selection' ).first().toJSON();
			if ( isModel && settings.formats.indexOf( extensionOf( file.url ) ) === -1 ) {
				window.alert( strings.wrongFormat );
				return;
			}
			input.value = file.url;
			input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		} );
		frame.open();
	} );
}() );
