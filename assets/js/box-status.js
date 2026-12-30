/**
 * Block editor: after the 3D Model box is saved, ask whether that save was refused
 * because the page had expired, and show the answer as an editor notice.
 * The message always comes from the server, already translated.
 */
( function () {
	'use strict';

	var data = window.pr3dBoxStatus;
	if ( ! data || ! window.wp || ! wp.data || ! window.fetch ) {
		return;
	}

	function check() {
		var body = new window.FormData();
		body.append( 'action', 'pr3d_box_status' );
		body.append( 'nonce', data.nonce );
		window.fetch( data.url, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( json ) {
				var text = json && json.data ? ( json.success ? json.data.notice : json.data.message ) : '';
				if ( text ) {
					wp.data.dispatch( 'core/notices' ).createErrorNotice( text, { id: 'pr3d-expired', isDismissible: true } );
				}
			} )
			.catch( function () {} );
	}

	wp.domReady( function () {
		var saving = false;
		check();
		wp.data.subscribe( function () {
			var editPost = wp.data.select( 'core/edit-post' );
			var now = !! ( editPost && editPost.isSavingMetaBoxes && editPost.isSavingMetaBoxes() );
			if ( saving && ! now ) {
				check();
			}
			saving = now;
		} );
	} );
}() );
