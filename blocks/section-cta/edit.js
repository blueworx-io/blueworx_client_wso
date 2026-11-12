/**
 * The call to action section in the block editor.
 *
 * Plain JavaScript on the React WordPress already loads: no build step. The
 * words are edited in place; the factors and the button live in the sidebar.
 * render.php draws the page; this is a close preview of it.
 */
( function () {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var D = 'blueworx-client-wso';

	function Edit( props ) {
		var a = props.attributes;
		var set = props.setAttributes;
		var blockProps = be.useBlockProps( { className: 'wso-section wso-cta' } );
		var factors = ( Array.isArray( a.factors ) ? a.factors : [] ).filter( function ( f ) { return f && f.label; } );

		return el(
			wp.element.Fragment,
			null,
			el(
				be.InspectorControls,
				null,
				wsoBlocks.listControl( {
					label: __( 'Factors', D ),
					items: a.factors,
					addLabel: __( 'Add factor', D ),
					fields: [ { key: 'label', label: __( 'Label', D ) } ],
					onChange: function ( v ) { set( { factors: v } ); },
				} ),
				wsoBlocks.linkControl( {
					label: __( 'Button', D ),
					text: a.buttonLabel,
					url: a.buttonUrl,
					onChange: function ( v ) { set( { buttonLabel: v.text, buttonUrl: v.url } ); },
				} )
			),
			el(
				'section',
				blockProps,
				el(
					'div',
					{ className: 'wso-section__inner wso-cta__inner' },
					el(
						'div',
						{ className: 'wso-cta__main' },
						el( be.RichText, {
							tagName: 'p',
							className: 'wso-eyebrow wso-cta__eyebrow',
							placeholder: __( 'Eyebrow', D ),
							value: a.eyebrow,
							allowedFormats: [],
							// Drawn as plain text on the page, so a line break would show there as a literal <br>.
							disableLineBreaks: true,
							onChange: function ( v ) { set( { eyebrow: v } ); },
						} ),
						el( be.RichText, {
							tagName: 'h2',
							className: 'wso-cta__heading',
							placeholder: __( 'Heading', D ),
							value: a.heading,
							allowedFormats: [ 'core/italic' ],
							onChange: function ( v ) { set( { heading: v } ); },
						} ),
						el( be.RichText, {
							tagName: 'p',
							className: 'wso-cta__text',
							placeholder: __( 'Text under the heading', D ),
							value: a.text,
							allowedFormats: [ 'core/bold', 'core/italic', 'core/link' ],
							onChange: function ( v ) { set( { text: v } ); },
						} ),
						factors.length
							? el(
								'ul',
								{ className: 'wso-cta__factors' },
								factors.map( function ( f, i ) { return el( 'li', { key: i }, f.label ); } )
							)
							: null
					),
					el(
						'div',
						{ className: 'wso-cta__aside' },
						el( be.RichText, {
							tagName: 'p',
							className: 'wso-cta__side-text',
							placeholder: __( 'Text beside the button', D ),
							value: a.sideText,
							allowedFormats: [ 'core/bold', 'core/italic', 'core/link' ],
							onChange: function ( v ) { set( { sideText: v } ); },
						} ),
						a.buttonLabel && a.buttonUrl
							? el( 'span', { className: 'wso-button wso-cta__button' }, a.buttonLabel )
							: null
					)
				)
			)
		);
	}

	wp.blocks.registerBlockType( 'wso/section-cta', {
		edit: Edit,
		// Nothing is saved but the attributes: render.php draws the section.
		save: function () { return null; },
	} );
}() );
