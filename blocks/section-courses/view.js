/**
 * The course slider on the page: the previous and next arrows scroll the row of cards.
 * Plain JavaScript, no build step. Without it the row still swipes and scrolls; the arrows stay hidden.
 */
( function () {
	'use strict';

	function start( section ) {
		var track = section.querySelector( '.wso-courses__viewport' );
		var prev = section.querySelector( '.wso-courses__arrow--prev' );
		var next = section.querySelector( '.wso-courses__arrow--next' );
		var arrows = section.querySelector( '.wso-courses__arrows' );
		var list = section.querySelector( '.wso-courses__cards' );
		if ( ! track || ! prev || ! next || ! arrows || ! list ) {
			return;
		}

		var waiting = false;

		// One card and its gap: how far the row moves for each card.
		function step() {
			var cards = list.children;
			if ( cards.length > 1 ) {
				return cards[ 1 ].offsetLeft - cards[ 0 ].offsetLeft;
			}
			return cards.length ? cards[ 0 ].offsetWidth : track.clientWidth;
		}

		function showState() {
			waiting = false;
			var max = track.scrollWidth - track.clientWidth;
			// Nothing to scroll to, so no arrows.
			arrows.hidden = max <= 1;
			prev.disabled = track.scrollLeft <= 1;
			next.disabled = max <= 1 || track.scrollLeft >= max - 1;
		}

		function ask() {
			if ( ! waiting ) {
				waiting = true;
				window.requestAnimationFrame( showState );
			}
		}

		// A whole screenful of cards at a time, and always at least one.
		function move( direction ) {
			var one = step() || 1;
			var cards = Math.max( 1, Math.floor( track.clientWidth / one ) );
			var smooth = ! ( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches );
			track.scrollBy( { left: direction * cards * one, behavior: smooth ? 'smooth' : 'auto' } );
		}

		prev.addEventListener( 'click', function () { move( -1 ); } );
		next.addEventListener( 'click', function () { move( 1 ); } );
		track.addEventListener( 'scroll', ask, { passive: true } );
		window.addEventListener( 'resize', ask );
		section.classList.add( 'is-ready' );
		showState();
	}

	function init() {
		[].slice.call( document.querySelectorAll( '.wso-courses' ) ).forEach( start );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
