/**
 * The course slider section in the block editor: every field in the sidebar, previewed by render.php.
 * Plain JavaScript on the React WordPress already loads: no build step.
 */
( function () {
	'use strict';

	var __ = wp.i18n.__;
	var D = 'blueworx-client-wso';

	wsoBlocks.serverBlock( 'wso/section-courses', function ( a, set ) {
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
			wsoBlocks.listControl( {
				key: 'courses',
				label: __( 'Course cards', D ),
				items: a.items,
				addLabel: __( 'Add course', D ),
				itemLabel: __( 'Course', D ),
				max: 12,
				fields: [
					{ key: 'level', label: __( 'Level', D ) },
					{ key: 'tag', label: __( 'Tag (leave empty for none)', D ) },
					{ key: 'title', label: __( 'Title', D ) },
					{ key: 'text', label: __( 'Summary', D ), multiline: true },
					{
						type: 'pairs',
						key: 'details',
						label: __( 'Facts (format, price, benefits)', D ),
						itemLabel: __( 'Fact', D ),
						addLabel: __( 'Add fact', D ),
						fields: [
							{ key: 'label', label: __( 'Label', D ) },
							{ key: 'value', label: __( 'Value', D ) },
						],
						max: 6,
					},
					{ key: 'buttonLabel', label: __( 'Button text', D ) },
					{ key: 'buttonUrl', label: __( 'Button address', D ) },
					{ type: 'toggle', key: 'hidden', label: __( 'Hide this course', D ) },
				],
				onChange: function ( v ) { set( { items: v } ); },
			} ),
		];
	}, { httpMethod: 'POST' } );
}() );
