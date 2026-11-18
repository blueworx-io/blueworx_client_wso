/**
 * The request section in the block editor: every field in the sidebar, previewed by render.php.
 * Plain JavaScript on the React WordPress already loads: no build step.
 */
( function () {
	'use strict';

	var __ = wp.i18n.__;
	var D = 'blueworx-client-wso';

	wsoBlocks.serverBlock( 'wso/section-request', function ( a, set ) {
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
					{ key: 'anchor', label: __( 'Link name', D ), help: __( 'Lets a button elsewhere jump here: link to #name.', D ) },
				],
			} ),
			wsoBlocks.fieldsPanel( {
				key: 'form',
				label: __( 'Form', D ),
				open: true,
				attributes: a,
				set: set,
				fields: [
					{
						key: 'formId',
						label: __( 'SureForms form ID', D ),
						number: true,
						help: __( 'The number in the form\'s shortcode, e.g. [sureforms id="123"]. Leave at 0 to show the button below instead.', D ),
					},
				],
			} ),
			wsoBlocks.linkControl( {
				label: __( 'Button when there is no form', D ),
				text: a.buttonLabel,
				url: a.buttonUrl,
				onChange: function ( v ) { set( { buttonLabel: v.text, buttonUrl: v.url } ); },
			} ),
		];
	} );
}() );
