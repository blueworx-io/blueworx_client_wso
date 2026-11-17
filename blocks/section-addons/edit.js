/**
 * The add-ons section in the block editor: every field in the sidebar, previewed by render.php.
 * Plain JavaScript on the React WordPress already loads: no build step.
 */
( function () {
	'use strict';

	var __ = wp.i18n.__;
	var D = 'blueworx-client-wso';

	wsoBlocks.serverBlock( 'wso/section-addons', function ( a, set ) {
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
					{ key: 'note', label: __( 'Note', D ), multiline: true },
				],
			} ),
			wsoBlocks.listControl( {
				label: __( 'Add-ons', D ),
				items: a.items,
				addLabel: __( 'Add an add-on', D ),
				fields: [
					{ key: 'title', label: __( 'Title', D ) },
					{ key: 'text', label: __( 'Text', D ), multiline: true },
				],
				onChange: function ( v ) { set( { items: v } ); },
			} ),
			wsoBlocks.fieldsPanel( {
				key: 'more',
				label: __( 'Last row (marked +)', D ),
				attributes: a,
				set: set,
				fields: [
					{ key: 'moreTitle', label: __( 'Title', D ) },
					{ key: 'moreText', label: __( 'Text', D ), multiline: true },
				],
			} ),
		];
	} );
}() );
