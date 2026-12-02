/**
 * The jump links bar on the page: underlines the link for the section being read, and leaves out the
 * link to a section that is not on this screen (hidden on a phone, say, or not on the page at all).
 * Plain JavaScript, no build step. Without it the links still jump; they just never show a current one.
 */
( function () {
	'use strict';

	// The id a link jumps to, or '' when it is not a link to a place on this page.
	function targetId( link ) {
		var hash = link.getAttribute( 'href' ) || '';
		if ( hash.charAt( 0 ) !== '#' || hash.length < 2 ) {
			return '';
		}
		try {
			return decodeURIComponent( hash.slice( 1 ) );
		} catch ( e ) {
			return '';
		}
	}

	// Whether the section is drawn: a section hidden with display:none has no boxes, and reports a top of zero.
	function isShown( section ) {
		return !! section && section.getClientRects().length > 0;
	}

	function start( bar ) {
		var pairs = [].slice.call( bar.querySelectorAll( '.wso-jumpbar__links a' ) )
			.map( function ( link ) {
				var id = targetId( link );
				return { link: link, item: link.parentNode, id: id, section: null, shown: true };
			} )
			.filter( function ( pair ) { return pair.id !== ''; } );
		if ( ! pairs.length ) {
			return;
		}

		var waiting = false;

		function update() {
			waiting = false;

			// Each link follows its section: gone from the bar when the section is not drawn.
			pairs.forEach( function ( pair ) {
				pair.section = document.getElementById( pair.id );
				pair.shown = isShown( pair.section );
				pair.item.hidden = ! pair.shown;
			} );
			var shown = pairs.filter( function ( pair ) { return pair.shown; } );

			// The section being read is the last one down the page whose top has reached just under the bar,
			// whatever order the links are in. Before the first one has, the first section down the page is.
			var line = bar.getBoundingClientRect().bottom + 100;
			var current = null;
			var currentTop = -Infinity;
			var first = null;
			var firstTop = Infinity;
			shown.forEach( function ( pair ) {
				var top = pair.section.getBoundingClientRect().top;
				if ( top <= line && top > currentTop ) {
					current = pair;
					currentTop = top;
				}
				if ( top < firstTop ) {
					first = pair;
					firstTop = top;
				}
			} );
			current = current || first;

			// At the very bottom the last section down the page is the one in view, even if it is too short to reach the line.
			if ( shown.length && window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 2 ) {
				var last = shown[ 0 ];
				shown.forEach( function ( pair ) {
					if ( pair.section.getBoundingClientRect().top > last.section.getBoundingClientRect().top ) {
						last = pair;
					}
				} );
				current = last;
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
		window.addEventListener( 'orientationchange', ask );
		// A change of screen size can show or hide a section without the page resizing.
		if ( window.matchMedia ) {
			[ '(max-width: 480px)', '(max-width: 782px)', '(max-width: 1024px)' ].forEach( function ( query ) {
				var list = window.matchMedia( query );
				if ( list.addEventListener ) {
					list.addEventListener( 'change', ask );
				}
			} );
		}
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
