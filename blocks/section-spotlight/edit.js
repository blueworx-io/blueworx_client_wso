/**
 * The spotlight section in the block editor: every field in the sidebar, previewed by render.php.
 * Plain JavaScript on the React WordPress already loads: no build step.
 */
( function () {
	'use strict';

	var __ = wp.i18n.__;
	var D = 'blueworx-client-wso';

	wsoBlocks.serverBlock( 'wso/section-spotlight', function ( a, set ) {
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
					{ key: 'anchor', label: __( 'Link name', D ), help: __( 'Lets a link elsewhere jump here: link to #name.', D ) },
				],
			} ),
			wsoBlocks.fieldsPanel( {
				key: 'card',
				label: __( 'Card', D ),
				open: true,
				attributes: a,
				set: set,
				fields: [
					{ key: 'cardTag', label: __( 'Tag (leave empty for none)', D ) },
					{ key: 'cardTitle', label: __( 'Title', D ) },
					{ key: 'cardText', label: __( 'Summary', D ), multiline: true },
					{ key: 'buttonLabel', label: __( 'Button text', D ) },
					{ key: 'buttonUrl', label: __( 'Button address', D ) },
				],
			} ),
			wsoBlocks.pairListControl( {
				label: __( 'Card facts', D ),
				items: a.details,
				addLabel: __( 'Add fact', D ),
				itemLabel: __( 'Fact', D ),
				fields: [
					{ key: 'label', label: __( 'Label', D ) },
					{ key: 'value', label: __( 'Value', D ) },
				],
				max: 6,
				onChange: function ( v ) { set( { details: v } ); },
			} ),
		];
	} );
}() );
