/**
 * The hero section in the block editor.
 *
 * Plain JavaScript on the React WordPress already loads: no build step. The
 * words are edited in place; the button and the photograph live in the
 * sidebar. render.php draws the page; this is a close preview of it.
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
		var blockProps = be.useBlockProps( { className: 'large' === a.size ? 'wso-section wso-hero wso-hero--large' : 'wso-section wso-hero' } );

		return el(
			wp.element.Fragment,
			null,
			el(
				be.InspectorControls,
				null,
				wsoBlocks.linkControl( {
					label: __( 'Button', D ),
					text: a.buttonLabel,
					url: a.buttonUrl,
					onChange: function ( v ) { set( { buttonLabel: v.text, buttonUrl: v.url } ); },
				} ),
				wsoBlocks.linkControl( {
					label: __( 'Second button', D ),
					text: a.buttonTwoLabel,
					url: a.buttonTwoUrl,
					onChange: function ( v ) { set( { buttonTwoLabel: v.text, buttonTwoUrl: v.url } ); },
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
				a.imageUrl ? el( 'img', { className: 'wso-hero__image', src: a.imageUrl, alt: '' } ) : null,
				el( 'span', { className: 'wso-hero__edge', 'aria-hidden': 'true' } ),
				el(
					'div',
					{ className: 'wso-section__inner wso-section__inner--wide wso-hero__inner' },
					// Stands in for the breadcrumb the page draws from its own title and parents.
					el( 'p', { className: 'wso-hero__breadcrumb' }, __( 'Home › Parent page › This page', D ) ),
					el( be.RichText, {
						tagName: 'p',
						className: 'wso-eyebrow wso-hero__eyebrow',
						placeholder: __( 'Eyebrow', D ),
						value: a.eyebrow,
						allowedFormats: [],
						// Drawn as plain text on the page, so a line break would show there as a literal <br>.
						disableLineBreaks: true,
						onChange: function ( v ) { set( { eyebrow: v } ); },
					} ),
					el( be.RichText, {
						tagName: 'h1',
						className: 'wso-hero__heading',
						placeholder: __( 'Heading', D ),
						value: a.heading,
						allowedFormats: [ 'core/italic' ],
						onChange: function ( v ) { set( { heading: v } ); },
					} ),
					el( be.RichText, {
						tagName: 'p',
						className: 'wso-hero__text',
						placeholder: __( 'A line of text', D ),
						value: a.text,
						allowedFormats: [ 'core/bold', 'core/italic', 'core/link' ],
						onChange: function ( v ) { set( { text: v } ); },
					} ),
					( a.buttonLabel && a.buttonUrl ) || ( a.buttonTwoLabel && a.buttonTwoUrl )
						? el(
							'div',
							{ className: 'wso-hero__buttons' },
							a.buttonLabel && a.buttonUrl
								? el( 'span', { className: 'wso-button wso-hero__button' }, a.buttonLabel )
								: null,
							a.buttonTwoLabel && a.buttonTwoUrl
								? el( 'span', { className: 'wso-button wso-button--outline wso-hero__button' }, a.buttonTwoLabel )
								: null
						)
						: null
				)
			)
		);
	}

	wp.blocks.registerBlockType( 'wso/section-hero', {
		edit: Edit,
		// Nothing is saved but the attributes: render.php draws the section.
		save: function () { return null; },
	} );
}() );
