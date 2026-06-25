/**
 * Role → Level label relabeller.
 *
 * Ported from WSO snippet 22 (enqueue_custom_admin_script inline JS).
 *
 * Changes:
 * - Runs on DOMContentLoaded instead of jQuery(document).ready().
 * - Uses a MutationObserver that disconnects after the first successful
 *   relabel, replacing the original 1-second setInterval which ran forever.
 * - No jQuery dependency; uses plain querySelector.
 *
 * Selector preserved verbatim from snippet 22:
 *   #your-profile > table:nth-child(8) > tbody > tr.user-role-wrap > th > label
 * Text mapping preserved verbatim: "Roles" → "Level".
 */
( function () {
	'use strict';

	var SELECTOR = '#your-profile > table:nth-child(8) > tbody > tr.user-role-wrap > th > label';

	/**
	 * Attempt to relabel the element. Returns true if the relabel was applied.
	 *
	 * @returns {boolean}
	 */
	function relabelRoleToLevel() {
		var el = document.querySelector( SELECTOR );
		if ( el && el.textContent === 'Roles' ) {
			el.textContent = 'Level';
			return true;
		}
		return false;
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		// Attempt an immediate relabel on page load.
		if ( relabelRoleToLevel() ) {
			return;
		}

		// If the element is not yet in the DOM (e.g. rendered late by JS),
		// watch for DOM mutations and disconnect as soon as the relabel succeeds.
		var observer = new MutationObserver( function () {
			if ( relabelRoleToLevel() ) {
				observer.disconnect();
			}
		} );

		observer.observe( document.body, { childList: true, subtree: true } );
	} );
} )();
