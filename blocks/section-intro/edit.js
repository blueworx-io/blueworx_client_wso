/**
 * The intro section in the block editor: every field in the sidebar, previewed by render.php.
 * Plain JavaScript on the React WordPress already loads: no build step.
 */
( function () {
	'use strict';

	var __ = wp.i18n.__;
	var D = 'blueworx-client-wso';

	wsoBlocks.serverBlock( 'wso/section-intro', function ( a, set ) {
		return [
			wsoBlocks.fieldsPanel( {
				key: 'words',
				label: __( 'Words', D ),
				open: true,
				attributes: a,
				set: set,
				fields: [
					{ key: 'eyebrow', label: __( 'Eyebrow', D ) },
					{ key: 'heading', label: __( 'Heading', D ), multiline: true, help: __( 'Words in <strong></strong> show in blue.', D ) },
					{ key: 'tagsLabel', label: __( 'Tags label', D ) },
					{ key: 'text', label: __( 'Text', D ), multiline: true },
				],
			} ),
			wsoBlocks.textListControl( {
				key: 'tags',
				label: __( 'Tags', D ),
				itemLabel: __( 'Tag', D ),
				addLabel: __( 'Add tag', D ),
				items: a.tags,
				max: 10,
				onChange: function ( v ) { set( { tags: v } ); },
			} ),
		];
	} );
}() );
