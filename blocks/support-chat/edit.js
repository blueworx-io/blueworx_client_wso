/**
 * The support chat block in the block editor.
 *
 * Plain JavaScript on the React WordPress already loads: no build step. The chat itself is not
 * loaded in the editor (it is another site's page); this shows a box the same size. render.php
 * draws the real window on the page.
 */
( function () {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var D = 'blueworx-client-wso';

	function Edit() {
		var blockProps = wp.blockEditor.useBlockProps( { className: 'wso-support-chat' } );

		return el(
			'div',
			blockProps,
			el(
				'div',
				{ className: 'wso-support-chat__frame wso-support-chat__preview' },
				el( 'strong', null, __( 'Support chat', D ) ),
				el( 'span', null, __( 'The chat window shows here on the page, at the full width of the page.', D ) )
			)
		);
	}

	wp.blocks.registerBlockType( 'wso/support-chat', {
		edit: Edit,
		// Nothing is saved: render.php draws the window.
		save: function () { return null; },
	} );
}() );
