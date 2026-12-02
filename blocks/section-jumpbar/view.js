/**
 * The jump links bar on the page: underlines the link for the section being read, and leaves out the
 * link to a section that is not on this screen (hidden on a phone, say, or not on the page at all).
 * Plain JavaScript, no build step. Without it the links still jump; they just never show a current one.
 */
( function () {
	'use strict';

	// A query without the campaign and click-tracking tags that ride along on a visit, so two addresses for one page compare equal.
	function pageQuery( search ) {
		var params = new URLSearchParams( search );
		var tracking = /^(utm_|mc_|hsa_|_hs)/i;
		var named = [ 'fbclid', 'gclid', 'dclid', 'msclkid', 'yclid', 'igshid', 'gbraid', 'wbraid', 'ref' ];
		[ ...params.keys() ].forEach( function ( key ) {
			if ( tracking.test( key ) || named.indexOf( key.toLowerCase() ) !== -1 ) {
				params.delete( key );
			}
		} );
		params.sort();
		return params.toString();
	}

	// The id a link jumps to, or '' when it is not a link to a place on this page. A link written with the
	// page's own address in front of the # (such as /courses/#for-fans) counts as well as a bare #for-fans.
	function targetId( link ) {
		var url;
		try {
			url = new URL( link.getAttribute( 'href' ) || '', window.location.href );
		} catch ( e ) {
			return '';
		}
		// The same page: the same address and the same query. Campaign tags are not part of a page's address, so a
		// visit that arrived with one (/courses/?utm_source=email) is still the page /courses/ links to. Any other
		// query is: /?page_id=42 is a different page from the homepage, which /#faq belongs to.
		if ( url.origin !== window.location.origin || url.pathname !== window.location.pathname || pageQuery( url.search ) !== pageQuery( window.location.search ) ) {
			return '';
		}
		if ( url.hash.length < 2 ) {
			return '';
		}
		try {
			return decodeURIComponent( url.hash.slice( 1 ) );
		} catch ( e ) {
			return '';
		}
	}

	// Whether the section is drawn: a section hidden with display:none has no boxes, and reports a top of zero.
	function isShown( section ) {
		return !! section && section.getClientRects().length > 0;
	}

	// An old-style named anchor (<a name="faq">), which browsers jump to as they do to an id.
	function namedAnchor( name ) {
		var found = document.getElementsByName( name );
		for ( var i = 0; i < found.length; i++ ) {
			if ( found[ i ].tagName === 'A' ) {
				return found[ i ];
			}
		}
		return null;
	}

	// An empty anchor has no box of its own, so it is drawn when the element holding it is, and when nothing
	// has switched the anchor itself off: a browser cannot scroll to an anchor that has display:none.
	function anchorShown( anchor ) {
		return window.getComputedStyle( anchor ).display !== 'none' && isShown( anchor.parentElement );
	}

	function start( bar ) {
		var pairs = [].slice.call( bar.querySelectorAll( '.wso-jumpbar__links a' ) )
			.map( function ( link ) {
				var id = targetId( link );
				return { link: link, item: link.parentNode, id: id, section: null, shown: true, top: id.toLowerCase() === 'top' };
			} )
			.filter( function ( pair ) { return pair.id !== ''; } );
		if ( ! pairs.length ) {
			return;
		}

		var waiting = false;

		function update() {
			waiting = false;

			// Each link follows its section: gone from the bar when the section is not drawn. A link to #top needs no
			// section: browsers take it to the top of the page, so it stays. A named anchor works the same way as
			// an id for a browser, so its link stays while the anchor is drawn. Neither is ever the section being read.
			pairs.forEach( function ( pair ) {
				pair.section = document.getElementById( pair.id );
				var anchor = pair.section ? null : namedAnchor( pair.id );
				if ( pair.section ) {
					pair.shown = isShown( pair.section );
				} else if ( anchor ) {
					pair.shown = anchorShown( anchor );
				} else {
					pair.shown = pair.top;
				}
				pair.item.hidden = ! pair.shown;
			} );
			var shown = pairs.filter( function ( pair ) { return pair.shown && pair.section; } );

			// With no link left to offer, the empty bar goes too, rather than sticking to the top with nothing in it.
			var anyLink = [].slice.call( bar.querySelectorAll( '.wso-jumpbar__links li' ) ).some( function ( item ) { return ! item.hidden; } );
			bar.hidden = ! anyLink;

			// The section being read is the last one down the page whose top has reached just under the bar,
			// whatever order the links are in. Before the first one has, the first section down the page is.
			var line = ( bar.hidden ? 0 : bar.getBoundingClientRect().bottom ) + 100;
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
