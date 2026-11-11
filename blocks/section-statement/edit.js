/**
 * The statement section in the block editor.
 *
 * Plain JavaScript on the React WordPress already loads: no build step. The
 * words are edited in place; the cards are edited in the sidebar and drawn
 * here read-only. render.php draws the page; this is a close preview of it.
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
		var blockProps = be.useBlockProps( { className: 'wso-section wso-statement' } );
		var cards = ( Array.isArray( a.cards ) ? a.cards : [] ).filter( function ( c ) { return c && ( c.label || c.text ); } );

		return el(
			wp.element.Fragment,
			null,
			el(
				be.InspectorControls,
				null,
				wsoBlocks.listControl( {
					label: __( 'Cards', D ),
					items: a.cards,
					addLabel: __( 'Add card', D ),
					fields: [
						{ key: 'label', label: __( 'Label', D ) },
						{ key: 'text', label: __( 'Text', D ), multiline: true },
					],
					onChange: function ( v ) { set( { cards: v } ); },
				} )
			),
			el(
				'section',
				blockProps,
				el(
					'div',
					{ className: 'wso-section__inner' },
					el( be.RichText, {
						tagName: 'p',
						className: 'wso-eyebrow wso-statement__eyebrow',
						placeholder: __( 'Eyebrow', D ),
						value: a.eyebrow,
						allowedFormats: [],
						// Drawn as plain text on the page, so a line break would show there as a literal <br>.
						disableLineBreaks: true,
						onChange: function ( v ) { set( { eyebrow: v } ); },
					} ),
					// Bold marks the blue highlighted words.
					el( be.RichText, {
						tagName: 'h2',
						className: 'wso-statement__heading',
						placeholder: __( 'The statement (bold words are highlighted)', D ),
						value: a.heading,
						allowedFormats: [ 'core/bold' ],
						onChange: function ( v ) { set( { heading: v } ); },
					} ),
					el(
						'div',
						{ className: 'wso-statement__columns' },
						el( be.RichText, {
							tagName: 'p',
							className: 'wso-statement__text',
							placeholder: __( 'First column', D ),
							value: a.textOne,
							allowedFormats: [ 'core/bold', 'core/italic', 'core/link' ],
							onChange: function ( v ) { set( { textOne: v } ); },
						} ),
						el( be.RichText, {
							tagName: 'p',
							className: 'wso-statement__text',
							placeholder: __( 'Second column', D ),
							value: a.textTwo,
							allowedFormats: [ 'core/bold', 'core/italic', 'core/link' ],
							onChange: function ( v ) { set( { textTwo: v } ); },
						} )
					),
					cards.length
						? el(
							'div',
							{ className: 'wso-statement__cards' },
							cards.map( function ( c, i ) {
								return el(
									'div',
									{ key: i, className: 'wso-statement__card' },
									c.label ? el( 'h3', { className: 'wso-statement__card-label' }, c.label ) : null,
									c.text ? el( 'p', { className: 'wso-statement__card-text' }, c.text ) : null
								);
							} )
						)
						: null
				)
			)
		);
	}

	wp.blocks.registerBlockType( 'wso/section-statement', {
		edit: Edit,
		// Nothing is saved but the attributes: render.php draws the section.
		save: function () { return null; },
	} );
}() );
