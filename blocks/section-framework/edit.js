/**
 * The framework section in the block editor.
 *
 * Plain JavaScript on the React WordPress already loads: no build step. The
 * words are edited in place; the notes are edited in the sidebar and drawn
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
		var blockProps = be.useBlockProps( { className: 'wso-section wso-framework' } );
		var notes = ( Array.isArray( a.notes ) ? a.notes : [] ).filter( function ( n ) { return n && ( n.label || n.text ); } );

		return el(
			wp.element.Fragment,
			null,
			el(
				be.InspectorControls,
				null,
				wsoBlocks.listControl( {
					label: __( 'Notes', D ),
					items: a.notes,
					addLabel: __( 'Add note', D ),
					fields: [
						{ key: 'label', label: __( 'Label', D ) },
						{ key: 'text', label: __( 'Text', D ), multiline: true },
					],
					onChange: function ( v ) { set( { notes: v } ); },
				} )
			),
			el(
				'section',
				blockProps,
				el(
					'div',
					{ className: 'wso-section__inner wso-framework__inner' },
					el(
						'div',
						{ className: 'wso-framework__lead' },
						el( be.RichText, {
							tagName: 'p',
							className: 'wso-eyebrow wso-framework__eyebrow',
							placeholder: __( 'Eyebrow', D ),
							value: a.eyebrow,
							allowedFormats: [],
							// Drawn as plain text on the page, so a line break would show there as a literal <br>.
							disableLineBreaks: true,
							onChange: function ( v ) { set( { eyebrow: v } ); },
						} ),
						// The two halves are one heading; the page draws a plus between them.
						el(
							'h2',
							{ className: 'wso-framework__heading' },
							el( be.RichText, {
								tagName: 'span',
								className: 'wso-framework__line',
								placeholder: __( 'First half of the heading', D ),
								value: a.headingOne,
								allowedFormats: [],
								onChange: function ( v ) { set( { headingOne: v } ); },
							} ),
							a.headingOne && a.headingTwo ? el( 'span', { className: 'wso-framework__plus', 'aria-hidden': 'true' }, '+' ) : null,
							el( be.RichText, {
								tagName: 'span',
								className: 'wso-framework__line',
								placeholder: __( 'Second half of the heading', D ),
								value: a.headingTwo,
								allowedFormats: [],
								onChange: function ( v ) { set( { headingTwo: v } ); },
							} )
						),
						el(
							'div',
							{ className: 'wso-framework__stat' },
							el( be.RichText, {
								tagName: 'span',
								className: 'wso-framework__stat-value',
								placeholder: __( 'Number', D ),
								value: a.statValue,
								allowedFormats: [],
								// Drawn as plain text on the page, so a line break would show there as a literal <br>.
								disableLineBreaks: true,
								onChange: function ( v ) { set( { statValue: v } ); },
							} ),
							el( be.RichText, {
								tagName: 'span',
								className: 'wso-framework__stat-label',
								placeholder: __( 'What it counts', D ),
								value: a.statLabel,
								allowedFormats: [],
								// Drawn as plain text on the page, so a line break would show there as a literal <br>.
								disableLineBreaks: true,
								onChange: function ( v ) { set( { statLabel: v } ); },
							} )
						)
					),
					el(
						'div',
						{ className: 'wso-framework__body' },
						el( be.RichText, {
							tagName: 'p',
							className: 'wso-framework__text',
							placeholder: __( 'A paragraph of text', D ),
							value: a.text,
							allowedFormats: [ 'core/bold', 'core/italic', 'core/link' ],
							onChange: function ( v ) { set( { text: v } ); },
						} ),
						notes.length
							? el(
								'div',
								{ className: 'wso-framework__notes' },
								notes.map( function ( n, i ) {
									return el(
										'div',
										{ key: i, className: 'wso-framework__note' },
										n.label ? el( 'h3', { className: 'wso-framework__note-label' }, n.label ) : null,
										n.text ? el( 'p', { className: 'wso-framework__note-text' }, n.text ) : null
									);
								} )
							)
							: null
					)
				)
			)
		);
	}

	wp.blocks.registerBlockType( 'wso/section-framework', {
		edit: Edit,
		// Nothing is saved but the attributes: render.php draws the section.
		save: function () { return null; },
	} );
}() );
