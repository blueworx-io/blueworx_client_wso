/**
 * The options section in the block editor.
 *
 * Plain JavaScript on the React WordPress already loads: no build step. The
 * eyebrow and heading are edited in place; the photograph and each option's
 * fields are edited in the sidebar, and the options are drawn here read-only.
 * render.php draws the page; this is a close preview of it.
 */
( function () {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var C = wp.components;
	var D = 'blueworx-client-wso';

	// Any line ending PHP's line-ending match knows: CRLF, LF, CR, vertical tab, form feed, NEL, line and paragraph separators.
	var LINE_ENDINGS = new RegExp( '\r\n|[\n\r\v\f' + String.fromCharCode( 0x85, 0x2028, 0x2029 ) + ']' );

	var FIELDS = [ 'title', 'intro', 'detail', 'stepsHeading', 'steps', 'costLabel', 'costNote', 'prices', 'costText', 'asideHeading', 'asideText' ];

	function linesOf( value ) {
		// Same as BlueWorx_Blocks::lines(): any line ending, trimmed, blanks dropped, "0" kept.
		if ( typeof value !== 'string' ) {
			return [];
		}
		return value
			.split( LINE_ENDINGS )
			.map( function ( t ) { return t.trim(); } )
			.filter( function ( t ) { return t !== ''; } );
	}

	// "Label | Amount", split on the first bar only; a line with no amount is skipped.
	function pricesOf( value ) {
		var out = [];
		linesOf( value ).forEach( function ( line ) {
			var bar = line.indexOf( '|' );
			var label = bar === -1 ? '' : line.slice( 0, bar ).trim();
			var amount = bar === -1 ? line : line.slice( bar + 1 ).trim();
			if ( amount !== '' ) {
				out.push( { label: label, amount: amount } );
			}
		} );
		return out;
	}

	// Typed links are shown as their words here; the page keeps the links.
	function plainText( html ) {
		var doc = new DOMParser().parseFromString( String( html || '' ), 'text/html' );
		return ( doc.body.textContent || '' ).trim();
	}

	// Only a plain object is spread when editing; a string or list stored by mistake starts again from nothing.
	function plainObject( value ) {
		return value && typeof value === 'object' && ! Array.isArray( value ) ? value : {};
	}

	// One option as the editor reads it: an object, every field trimmed text.
	function readOption( raw ) {
		var out = {};
		raw = plainObject( raw );
		FIELDS.forEach( function ( key ) {
			var v = raw[ key ];
			out[ key ] = typeof v === 'string' || typeof v === 'number' ? String( v ).trim() : '';
		} );
		return out;
	}

	function OptionPanel( props ) {
		var option = readOption( props.value );
		function text( key, label, extra ) {
			return el( C.TextControl, Object.assign( {
				key: key,
				label: label,
				value: option[ key ],
				onChange: function ( v ) {
					var next = Object.assign( {}, plainObject( props.value ) );
					next[ key ] = v;
					props.onChange( next );
				},
			}, extra || {} ) );
		}
		function area( key, label, help ) {
			return el( C.TextareaControl, {
				key: key,
				label: label,
				help: help,
				rows: 4,
				value: option[ key ],
				onChange: function ( v ) {
					var next = Object.assign( {}, plainObject( props.value ) );
					next[ key ] = v;
					props.onChange( next );
				},
			} );
		}
		return el(
			C.PanelBody,
			{ title: props.title, initialOpen: props.initialOpen },
			text( 'title', __( 'Title', D ), { help: __( 'An option with no title is not shown.', D ) } ),
			area( 'intro', __( 'Introduction', D ) ),
			area( 'detail', __( 'Smaller detail', D ) ),
			text( 'stepsHeading', __( 'Steps heading', D ) ),
			area( 'steps', __( 'Steps', D ), __( 'One step per line. The numbers are added for you.', D ) ),
			text( 'costLabel', __( 'Cost label', D ) ),
			text( 'costNote', __( 'Cost note', D ), { help: __( 'Shown beside the price, for example "per appraiser per day".', D ) } ),
			area( 'prices', __( 'Prices', D ), __( 'One price per line. Write "Label | Amount", for example "Tier 1 | $100". The label is optional: "$300" on its own is fine.', D ) ),
			area( 'costText', __( 'Text under the prices', D ) ),
			text( 'asideHeading', __( 'Note heading', D ) ),
			area( 'asideText', __( 'Note text', D ), __( 'A link can be typed as HTML, for example <a href="/page/">words</a>.', D ) )
		);
	}

	function OptionPreview( props ) {
		var o = readOption( props.value );
		if ( o.title === '' ) {
			return null;
		}
		var steps = linesOf( o.steps );
		var prices = pricesOf( o.prices );
		var tiers = prices.some( function ( p ) { return p.label !== ''; } );
		var hasCost = o.costLabel + o.costNote + o.costText !== '' || prices.length > 0;
		var hasAside = o.asideHeading + o.asideText !== '';

		return el(
			'article',
			{ className: 'wso-options__option' },
			el(
				'div',
				{ className: 'wso-options__head' },
				el( 'h3', { className: 'wso-options__title' }, o.title ),
				o.intro ? el( 'p', { className: 'wso-options__intro' }, o.intro ) : null,
				o.detail ? el( 'p', { className: 'wso-options__detail' }, o.detail ) : null
			),
			o.stepsHeading || steps.length
				? el(
					'div',
					{ className: 'wso-options__how' },
					o.stepsHeading ? el( 'h4', { className: 'wso-options__subheading' }, o.stepsHeading ) : null,
					steps.length
						? el(
							'ol',
							{ className: 'wso-options__steps', role: 'list' },
							steps.map( function ( s, i ) { return el( 'li', { key: i, className: 'wso-options__step' }, s ); } )
						)
						: null
				)
				: null,
			hasCost
				? el(
					'div',
					{ className: 'wso-options__cost' + ( tiers ? ' wso-options__cost--tiers' : '' ) },
					o.costLabel ? el( 'p', { className: 'wso-options__cost-label' }, o.costLabel ) : null,
					prices.length
						? el(
							'ul',
							{ className: 'wso-options__prices', role: 'list' },
							prices.map( function ( p, i ) {
								return el(
									'li',
									{ key: i, className: 'wso-options__price' },
									p.label ? el( 'span', { className: 'wso-options__price-label' }, p.label ) : null,
									el( 'span', { className: 'wso-options__price-amount' }, p.amount )
								);
							} )
						)
						: null,
					o.costNote ? el( 'p', { className: 'wso-options__cost-note' }, o.costNote ) : null,
					o.costText ? el( 'p', { className: 'wso-options__cost-text' }, o.costText ) : null
				)
				: null,
			hasAside
				? el(
					'div',
					{ className: 'wso-options__aside' },
					o.asideHeading ? el( 'h4', { className: 'wso-options__aside-heading' }, o.asideHeading ) : null,
					o.asideText ? el( 'p', { className: 'wso-options__aside-text' }, plainText( o.asideText ) ) : null
				)
				: null
		);
	}

	function Edit( props ) {
		var a = props.attributes;
		var set = props.setAttributes;
		var blockProps = be.useBlockProps( { className: 'wso-section wso-options' } );
		var drawn = [ a.optionOne, a.optionTwo ].filter( function ( o ) { return readOption( o ).title !== ''; } );

		return el(
			wp.element.Fragment,
			null,
			el(
				be.InspectorControls,
				null,
				wsoBlocks.imageControl( {
					label: __( 'Image', D ),
					id: a.imageId,
					url: a.imageUrl,
					alt: a.imageAlt,
					onChange: function ( v ) { set( v ); },
				} ),
				el( OptionPanel, {
					title: __( 'Option one', D ),
					initialOpen: true,
					value: a.optionOne,
					onChange: function ( v ) { set( { optionOne: v } ); },
				} ),
				el( OptionPanel, {
					title: __( 'Option two', D ),
					initialOpen: false,
					value: a.optionTwo,
					onChange: function ( v ) { set( { optionTwo: v } ); },
				} )
			),
			el(
				'section',
				blockProps,
				el(
					'div',
					{ className: 'wso-section__inner wso-options__inner' },
					el( be.RichText, {
						tagName: 'p',
						className: 'wso-eyebrow wso-options__eyebrow',
						placeholder: __( 'Eyebrow', D ),
						value: a.eyebrow,
						allowedFormats: [],
						// Drawn as plain text on the page, so a line break would show there as a literal <br>.
						disableLineBreaks: true,
						onChange: function ( v ) { set( { eyebrow: v } ); },
					} ),
					el( be.RichText, {
						tagName: 'h2',
						className: 'wso-options__heading',
						placeholder: __( 'Heading', D ),
						value: a.heading,
						allowedFormats: [ 'core/italic' ],
						onChange: function ( v ) { set( { heading: v } ); },
					} ),
					a.imageUrl
						? el(
							'div',
							{ className: 'wso-options__media' },
							el( 'img', { className: 'wso-options__image', src: a.imageUrl, alt: '' } )
						)
						: null,
					drawn.length
						? el(
							'div',
							{ className: 'wso-options__columns' + ( drawn.length === 1 ? ' wso-options__columns--single' : '' ) },
							el( OptionPreview, { value: a.optionOne } ),
							el( OptionPreview, { value: a.optionTwo } )
						)
						: null
				)
			)
		);
	}

	wp.blocks.registerBlockType( 'wso/section-options', {
		edit: Edit,
		// Nothing is saved but the attributes: render.php draws the section.
		save: function () { return null; },
	} );
}() );
