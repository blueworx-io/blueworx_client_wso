/**
 * The testimonials section in the block editor: every field in the sidebar, previewed by render.php.
 * Plain JavaScript on the React WordPress already loads: no build step.
 */
( function () {
	'use strict';

	var __ = wp.i18n.__;
	var D = 'blueworx-client-wso';

	wsoBlocks.serverBlock( 'wso/section-testimonials', function ( a, set ) {
		return [
			wsoBlocks.fieldsPanel( {
				key: 'words',
				label: __( 'Words', D ),
				open: true,
				attributes: a,
				set: set,
				fields: [ { key: 'eyebrow', label: __( 'Eyebrow', D ) } ],
			} ),
			wsoBlocks.listControl( {
				label: __( 'Quotes (the first is shown large)', D ),
				items: a.quotes,
				addLabel: __( 'Add quote', D ),
				fields: [
					{ key: 'quote', label: __( 'Quote', D ), multiline: true },
					{ key: 'name', label: __( 'Name', D ) },
					{ key: 'role', label: __( 'Role or club', D ) },
					{ key: 'image', label: __( 'Logo or photo', D ), type: 'image' },
				],
				onChange: function ( v ) { set( { quotes: v } ); },
			} ),
		];
	} );
}() );
