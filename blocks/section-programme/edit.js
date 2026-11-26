/**
 * The programme section in the block editor: every field in the sidebar, previewed by render.php.
 * Plain JavaScript on the React WordPress already loads: no build step.
 */
( function () {
	'use strict';

	var __ = wp.i18n.__;
	var D = 'blueworx-client-wso';

	wsoBlocks.serverBlock( 'wso/section-programme', function ( a, set ) {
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
					{ key: 'note', label: __( 'Note beside the button', D ) },
					{ key: 'anchor', label: __( 'Link name', D ), help: __( 'Lets a button elsewhere jump here: link to #name.', D ) },
				],
			} ),
			wsoBlocks.textListControl( {
				key: 'ticks',
				label: __( 'Ticked items', D ),
				itemLabel: __( 'Ticked item', D ),
				addLabel: __( 'Add ticked item', D ),
				items: a.ticks,
				max: 8,
				onChange: function ( v ) { set( { ticks: v } ); },
			} ),
			wsoBlocks.linkControl( {
				label: __( 'Button', D ),
				text: a.buttonLabel,
				url: a.buttonUrl,
				onChange: function ( v ) { set( { buttonLabel: v.text, buttonUrl: v.url } ); },
			} ),
			wsoBlocks.imageControl( {
				label: __( 'Image', D ),
				id: a.imageId,
				url: a.imageUrl,
				alt: a.imageAlt,
				onChange: function ( v ) { set( v ); },
			} ),
		];
	} );
}() );
