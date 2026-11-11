/**
 * The related links section in the block editor.
 *
 * Plain JavaScript on the React WordPress already loads: no build step. The
 * label is edited in place; the links are edited in the sidebar and drawn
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
		var blockProps = be.useBlockProps( { className: 'wso-section wso-related' } );
		var items = ( Array.isArray( a.items ) ? a.items : [] ).filter( function ( i ) { return i && ( i.title || i.text ); } );

		return el(
			wp.element.Fragment,
			null,
			el(
				be.InspectorControls,
				null,
				wsoBlocks.listControl( {
					label: __( 'Links', D ),
					items: a.items,
					addLabel: __( 'Add link', D ),
					fields: [
						{ key: 'title', label: __( 'Title', D ) },
						{ key: 'text', label: __( 'Text', D ) },
						{ key: 'url', label: __( 'Address', D ) },
					],
					onChange: function ( v ) { set( { items: v } ); },
				} )
			),
			el(
				'section',
				blockProps,
				el(
					'div',
					{ className: 'wso-section__inner wso-related__inner' },
					el( be.RichText, {
						tagName: 'h2',
						className: 'wso-eyebrow wso-related__label',
						placeholder: __( 'Label', D ),
						value: a.label,
						allowedFormats: [],
						// Drawn as plain text on the page, so a line break would show there as a literal <br>.
						disableLineBreaks: true,
						onChange: function ( v ) { set( { label: v } ); },
					} ),
					items.length
						? el(
							'ul',
							{ className: 'wso-related__list' },
							items.map( function ( item, i ) {
								return el(
									'li',
									{ key: i },
									el(
										'div',
										{ className: 'wso-related__item' + ( item.url ? ' wso-related__item--link' : '' ) },
										item.title ? el( 'h3', { className: 'wso-related__title' }, item.title ) : null,
										item.text ? el( 'p', { className: 'wso-related__text' }, item.text ) : null
									)
								);
							} )
						)
						: null
				)
			)
		);
	}

	wp.blocks.registerBlockType( 'wso/section-related', {
		edit: Edit,
		// Nothing is saved but the attributes: render.php draws the section.
		save: function () { return null; },
	} );
}() );
