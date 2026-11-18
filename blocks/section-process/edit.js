/**
 * The process section in the block editor: every field in the sidebar, previewed by render.php.
 * Plain JavaScript on the React WordPress already loads: no build step.
 */
( function () {
	'use strict';

	var __ = wp.i18n.__;
	var D = 'blueworx-client-wso';

	wsoBlocks.serverBlock( 'wso/section-process', function ( a, set ) {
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
				],
			} ),
			wsoBlocks.listControl( {
				label: __( 'Steps (numbered in order)', D ),
				items: a.steps,
				addLabel: __( 'Add step', D ),
				fields: [
					{ key: 'title', label: __( 'Title', D ) },
					{ key: 'text', label: __( 'Text', D ), multiline: true },
				],
				onChange: function ( v ) { set( { steps: v } ); },
			} ),
		];
	} );
}() );
