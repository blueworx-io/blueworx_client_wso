/**
 * The jump links bar on the page: underlines the link for the section being read.
 * Plain JavaScript, no build step. Without it the links still jump; they just never show a current one.
 */
( function () {
	'use strict';

	function target( link ) {
		var hash = link.getAttribute( 'href' ) || '';
		if ( hash.charAt( 0 ) !== '#' || hash.length < 2 ) {
			return null;
		}
		try {
			return document.getElementById( decodeURIComponent( hash.slice( 1 ) ) );
		} catch ( e ) {
			return null;
		}
	}

	function start( bar ) {
		var pairs = [].slice.call( bar.querySelectorAll( '.wso-jumpbar__links a' ) )
			.map( function ( link ) { return { link: link, section: target( link ) }; } )
			.filter( function ( pair ) { return pair.section; } );
		if ( ! pairs.length ) {
			return;
		}

		var waiting = false;

		function update() {
			waiting = false;
			// The section being read is the last one whose top has reached just under the bar.
			var line = bar.getBoundingClientRect().bottom + 100;
			var current = pairs[ 0 ];
			pairs.forEach( function ( pair ) {
				if ( pair.section.getBoundingClientRect().top <= line ) {
					current = pair;
				}
			} );
			// At the very bottom the last section is the one in view, even if it is too short to reach the line.
			if ( window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 2 ) {
				current = pairs[ pairs.length - 1 ];
			}
			pairs.forEach( function ( pair ) {
				if ( pair === current ) {
					pair.link.setAttribute( 'aria-current', 'true' );
				} else {
					pair.link.removeAttribute( 'aria-current' );
				}
			} );
		}

		function ask() {
			if ( ! waiting ) {
				waiting = true;
				window.requestAnimationFrame( update );
			}
		}

		window.addEventListener( 'scroll', ask, { passive: true } );
		window.addEventListener( 'resize', ask );
		update();
	}

	function init() {
		[].slice.call( document.querySelectorAll( '.wso-jumpbar' ) ).forEach( start );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
