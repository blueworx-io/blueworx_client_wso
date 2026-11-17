/**
 * The catalogue section in the block editor: every field in the sidebar, previewed by render.php.
 * Plain JavaScript on the React WordPress already loads: no build step.
 */
( function () {
	'use strict';

	var __ = wp.i18n.__;
	var D = 'blueworx-client-wso';

	wsoBlocks.serverBlock( 'wso/section-catalogue', function ( a, set ) {
		return [
			wsoBlocks.fieldsPanel( {
				key: 'words',
				label: __( 'Words', D ),
				open: true,
				attributes: a,
				set: set,
				fields: [
					{ key: 'eyebrow', label: __( 'Eyebrow', D ) },
					{ key: 'heading', label: __( 'Heading', D ) },
					{ key: 'text', label: __( 'Text', D ), multiline: true },
					{ key: 'note', label: __( 'Note under the cards', D ), multiline: true },
					{ key: 'anchor', label: __( 'Link name', D ), help: __( 'Lets a button elsewhere jump here: link to #name.', D ) },
				],
			} ),
			wsoBlocks.listControl( {
				key: 'cards',
				label: __( 'Cards', D ),
				items: a.items,
				addLabel: __( 'Add card', D ),
				fields: [
					{ key: 'number', label: __( 'Number', D ) },
					{ key: 'level', label: __( 'Level', D ) },
					{ key: 'title', label: __( 'Title', D ) },
					{ key: 'text', label: __( 'Summary', D ), multiline: true },
					{ key: 'details', label: __( 'Details (one per line, Label | Value)', D ), multiline: true },
					{ key: 'price', label: __( 'Price', D ) },
					{ key: 'buttonLabel', label: __( 'Button text', D ) },
					{ key: 'buttonUrl', label: __( 'Button address', D ) },
				],
				onChange: function ( v ) { set( { items: v } ); },
			} ),
		];
	} );
}() );
