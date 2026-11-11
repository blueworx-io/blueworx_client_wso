/**
 * The proof section in the block editor.
 *
 * Plain JavaScript on the React WordPress already loads: no build step. The
 * words are edited in place; the photograph lives in the sidebar. render.php
 * draws the page; this is a close preview of it.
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
		var blockProps = be.useBlockProps( { className: 'wso-section wso-proof' } );

		return el(
			wp.element.Fragment,
			null,
			el(
				be.InspectorControls,
				null,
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
					{ className: 'wso-section__inner wso-proof__inner' },
					el( be.RichText, {
						tagName: 'p',
						className: 'wso-eyebrow wso-proof__eyebrow',
						placeholder: __( 'Eyebrow', D ),
						value: a.eyebrow,
						allowedFormats: [],
						// Drawn as plain text on the page, so a line break would show there as a literal <br>.
						disableLineBreaks: true,
						onChange: function ( v ) { set( { eyebrow: v } ); },
					} ),
					el( be.RichText, {
						tagName: 'h2',
						className: 'wso-proof__heading',
						placeholder: __( 'The claim', D ),
						value: a.heading,
						allowedFormats: [ 'core/bold', 'core/italic' ],
						onChange: function ( v ) { set( { heading: v } ); },
					} ),
					el(
						'p',
						{ className: 'wso-proof__stat' },
						el( be.RichText, {
							tagName: 'span',
							className: 'wso-proof__stat-value',
							placeholder: __( 'Number', D ),
							value: a.statValue,
							allowedFormats: [],
							// Drawn as plain text on the page, so a line break would show there as a literal <br>.
							disableLineBreaks: true,
							onChange: function ( v ) { set( { statValue: v } ); },
						} ),
						el( be.RichText, {
							tagName: 'span',
							className: 'wso-proof__stat-label',
							placeholder: __( 'What the number counts', D ),
							value: a.statLabel,
							allowedFormats: [],
							// Drawn as plain text on the page, so a line break would show there as a literal <br>.
							disableLineBreaks: true,
							onChange: function ( v ) { set( { statLabel: v } ); },
						} )
					)
				),
				a.imageUrl
					? el(
						'div',
						{ className: 'wso-proof__media' },
						el( 'img', { className: 'wso-proof__image', src: a.imageUrl, alt: '' } )
					)
					: null
			)
		);
	}

	wp.blocks.registerBlockType( 'wso/section-proof', {
		edit: Edit,
		// Nothing is saved but the attributes: render.php draws the section.
		save: function () { return null; },
	} );
}() );
