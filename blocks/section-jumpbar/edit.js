/**
 * The jump links bar in the block editor: every field in the sidebar, previewed by render.php.
 * Plain JavaScript on the React WordPress already loads: no build step.
 */
( function () {
	'use strict';

	var __ = wp.i18n.__;
	var D = 'blueworx-client-wso';

	wsoBlocks.serverBlock( 'wso/section-jumpbar', function ( a, set ) {
		return [
			wsoBlocks.fieldsPanel( {
				key: 'words',
				label: __( 'Words', D ),
				open: true,
				attributes: a,
				set: set,
				fields: [
					{ key: 'label', label: __( 'Label before the links', D ) },
				],
			} ),
			wsoBlocks.listControl( {
				key: 'links',
				label: __( 'Links', D ),
				items: a.items,
				addLabel: __( 'Add link', D ),
				itemLabel: __( 'Link', D ),
				max: 6,
				fields: [
					{ key: 'label', label: __( 'Words', D ) },
					{ key: 'url', label: __( 'Address', D ) },
				],
				onChange: function ( v ) { set( { items: v } ); },
			} ),
		];
	} );
}() );
