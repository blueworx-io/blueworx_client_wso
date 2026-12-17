/**
 * Opens the end of course popup, and tells the site it has been seen so it is not shown again.
 */
( function () {
	'use strict';

	var popup = document.querySelector( 'dialog.wso-popup' );
	var settings = window.blueworxCoursePopup;
	if ( ! popup || ! popup.showModal ) {
		return;
	}

	// Closes from the cross, from "Maybe later", from the dimmed page around it, and (from the browser) the Escape key.
	popup.addEventListener( 'click', function ( event ) {
		if ( event.target === popup || event.target.closest( '[data-wso-popup-close]' ) ) {
			popup.close();
		}
	} );

	document.body.appendChild( popup );
	popup.showModal();

	if ( settings ) {
		window.fetch( settings.url, {
			method: 'POST',
			credentials: 'same-origin',
			keepalive: true,
			body: new URLSearchParams( { action: settings.action, nonce: settings.nonce, course: settings.course } ),
		} ).catch( function () {} );
	}
}() );
