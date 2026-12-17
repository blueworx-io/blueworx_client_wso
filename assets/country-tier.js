/**
 * Shows each visitor the prices for their own country. The page they are given can be a stored copy made
 * for a visitor from somewhere else, so the tier on it is checked with the server, which is never stored.
 * Asks only on a page that has country prices.
 *
 * Until there is an answer no country price opens the checkout: its link is put aside (by the server on the
 * WSO sections, here on the Pricing pages), and pressing it asks
 * again, then goes to the checkout for the visitor's own price. Printed in the page's head, so each link is put
 * aside as it arrives, before it can be pressed.
 */
( function () {
	'use strict';

	var settings = window.blueworxCountryTier;
	if ( ! settings || ! window.fetch ) {
		return;
	}

	var PRICES = '[data-wso-tier], #tier-1-content, #tier-2-content, #tier-3-content';
	var LINKS  = '#tier-1-content a[href], #tier-2-content a[href], #tier-3-content a[href]';
	var HELD   = PRICES.split( ', ' ).map( function ( list ) { return list + ' a[data-wso-href]'; } ).join( ', ' );
	var tier   = '';
	var asking = null;
	var asked  = false;

	function showTier() {
		document.body.classList.remove( 'tier-1', 'tier-2', 'tier-3' );
		document.body.classList.add( tier, 'wso-tier-known' );
		document.querySelectorAll( HELD ).forEach( function ( item ) {
			item.setAttribute( 'href', item.getAttribute( 'data-wso-href' ) );
			[ 'data-wso-href', 'role', 'tabindex', 'aria-disabled' ].forEach( function ( name ) { item.removeAttribute( name ); } );
		} );
	}

	function ask() {
		asking = asking || window.fetch( settings.url, { cache: 'no-store', credentials: 'same-origin' } )
			.then( function ( response ) { return response.ok ? response.json() : null; } )
			.then( function ( answer ) {
				var found = answer && answer.data && answer.data.tier;
				if ( ! tier && /^tier-[123]$/.test( found || '' ) ) {
					tier = found;
					showTier();
				}
			} )
			.catch( function () {} )
			.then( function () { asking = null; } );

		return asking;
	}

	/** The link to follow once the tier is known: the one pressed, if it is the visitor's own, or the matching button. */
	function getOwnLink( link ) {
		var number = tier.slice( -1 );
		var list   = link.closest( '.wso-options__prices' );
		if ( list ) {
			return list.querySelector( '[data-wso-tier="' + number + '"] .wso-options__buy' );
		}
		// On the pricing pages each tier has a list of its own, and the right one is now in view.
		return link.closest( '#tier-' + number + '-content' ) ? link : null;
	}

	function follow( link ) {
		var own = tier && getOwnLink( link );
		if ( own ) {
			window.location.assign( own.href );
		} else if ( tier && document.readyState === 'loading' ) {
			// The visitor's own price has not arrived yet.
			document.addEventListener( 'DOMContentLoaded', function () { follow( link ); } );
		}
	}

	function press( event ) {
		var link = event.target.closest ? event.target.closest( HELD ) : null;
		if ( link && ( event.type === 'click' || event.key === 'Enter' ) ) {
			event.preventDefault();
			ask().then( function () { follow( link ); } );
		}
	}

	function hold( link ) {
		if ( tier || link.href.indexOf( 'price_id' ) === -1 ) {
			return;
		}

		link.setAttribute( 'data-wso-href', link.getAttribute( 'href' ) );
		link.removeAttribute( 'href' );
		link.setAttribute( 'role', 'link' );
		link.setAttribute( 'tabindex', '0' );
		link.setAttribute( 'aria-disabled', 'true' );
	}

	function read() {
		document.querySelectorAll( LINKS ).forEach( hold );
		if ( tier ) {
			showTier();
		}
		if ( ! tier && ! asked && document.querySelector( PRICES ) ) {
			asked = true;
			ask();
		}
	}

	document.addEventListener( 'click', press );
	document.addEventListener( 'keydown', press );

	var arriving = new MutationObserver( read );
	arriving.observe( document.documentElement, { childList: true, subtree: true } );
	document.addEventListener( 'DOMContentLoaded', function () {
		arriving.disconnect();
		read();
	} );
}() );
