/**
 * The steps section in the block editor.
 *
 * Plain JavaScript on the React WordPress already loads: no build step. The
 * words are edited in place; the steps and the photograph are edited in the
 * sidebar, and the steps are drawn here read-only. render.php draws the page;
 * this is a close preview of it.
 */
( function () {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var D = 'blueworx-client-wso';

	// The ticked items of a step as a list of words, blanks dropped: the same reading the page gives them.
	function ticksOf( value ) {
		return wsoBlocks.toWords( value ).filter( function ( t ) { return t.trim() !== ''; } );
	}

	function Edit( props ) {
		var a = props.attributes;
		var set = props.setAttributes;
		var blockProps = be.useBlockProps( { className: 'wso-section wso-steps' } );
		var steps = ( Array.isArray( a.steps ) ? a.steps : [] ).filter( function ( s ) {
			return s && ( s.title || s.text || ticksOf( s.ticks ).length );
		} );

		return el(
			wp.element.Fragment,
			null,
			el(
				be.InspectorControls,
				null,
				wsoBlocks.listControl( {
					label: __( 'Steps', D ),
					items: a.steps,
					addLabel: __( 'Add step', D ),
					itemLabel: __( 'Step', D ),
					max: 8,
					fields: [
						{ key: 'title', label: __( 'Title', D ) },
						{ key: 'text', label: __( 'Text', D ), multiline: true },
						{ key: 'ticks', type: 'list', label: __( 'Ticked items', D ), itemLabel: __( 'Ticked item', D ), addLabel: __( 'Add ticked item', D ), max: 8 },
					],
					onChange: function ( v ) { set( { steps: v } ); },
				} ),
				wsoBlocks.imageControl( {
					label: __( 'Image', D ),
					id: a.imageId,
					url: a.imageUrl,
					alt: a.imageAlt,
					onChange: function ( v ) { set( v ); },
				} )
			),
			el(
				'section',
				blockProps,
				el(
					'div',
					{ className: 'wso-section__inner wso-section__inner--wide wso-steps__inner' },
					el( be.RichText, {
						tagName: 'p',
						className: 'wso-eyebrow wso-steps__eyebrow',
						placeholder: __( 'Eyebrow', D ),
						value: a.eyebrow,
						allowedFormats: [],
						// Drawn as plain text on the page, so a line break would show there as a literal <br>.
						disableLineBreaks: true,
						onChange: function ( v ) { set( { eyebrow: v } ); },
					} ),
					// A line break splits the heading over two lines.
					el( be.RichText, {
						tagName: 'h2',
						className: 'wso-steps__heading',
						placeholder: __( 'Heading', D ),
						value: a.heading,
						allowedFormats: [ 'core/italic' ],
						onChange: function ( v ) { set( { heading: v } ); },
					} ),
					el( be.RichText, {
						tagName: 'p',
						className: 'wso-steps__text',
						placeholder: __( 'A line of text', D ),
						value: a.text,
						allowedFormats: [ 'core/bold', 'core/italic', 'core/link' ],
						onChange: function ( v ) { set( { text: v } ); },
					} ),
					steps.length
						? el(
							'ol',
							{ className: 'wso-steps__list', role: 'list' },
							steps.map( function ( s, i ) {
								var ticks = ticksOf( s.ticks );
								return el(
									'li',
									{ key: i, className: 'wso-steps__step' },
									s.title ? el( 'h3', { className: 'wso-steps__title' }, s.title ) : null,
									s.text ? el( 'p', { className: 'wso-steps__step-text' }, s.text ) : null,
									ticks.length
										? el(
											'ul',
											{ className: 'wso-steps__ticks', role: 'list' },
											ticks.map( function ( t, j ) { return el( 'li', { key: j }, t ); } )
										)
										: null
								);
							} )
						)
						: null
				),
				a.imageUrl
					? el(
						'div',
						{ className: 'wso-steps__media' },
						el( 'img', { className: 'wso-steps__image', src: a.imageUrl, alt: '' } )
					)
					: null
			)
		);
	}

	wp.blocks.registerBlockType( 'wso/section-steps', {
		edit: Edit,
		// Nothing is saved but the attributes: render.php draws the section.
		save: function () { return null; },
	} );
}() );
