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

	var FIELDS = [ 'title', 'intro', 'detail', 'stepsHeading', 'costLabel', 'costNote', 'costText', 'buttonLabel', 'asideHeading', 'asideText' ];

	// The steps as a list of words and the prices as a list of tier and amount, blanks dropped: the same reading the page gives them.
	function stepsOf( value ) {
		return wsoBlocks.toWords( value ).filter( function ( t ) { return t.trim() !== ''; } );
	}

	function pricesOf( value ) {
		return wsoBlocks.toPairs( value, [ 'label', 'amount', 'url' ], 1 ).filter( function ( p ) { return p.amount.trim() !== ''; } );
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
		function setKey( key, value ) {
			var next = Object.assign( {}, plainObject( props.value ) );
			next[ key ] = value;
			props.onChange( next );
		}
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
			el( 'p', { key: 'steps-label', style: { margin: '16px 0 4px', fontWeight: 600 } }, __( 'Steps', D ) ),
			el.apply( null, [ 'div', { key: 'steps' } ].concat( wsoBlocks.textListBody( {
				items: ( props.value || {} ).steps,
				itemLabel: __( 'Step', D ),
				addLabel: __( 'Add step', D ),
				max: 8,
				onChange: function ( v ) { setKey( 'steps', v ); },
			} ) ) ),
			el( 'p', { key: 'steps-help', className: 'description' }, __( 'The numbers are added for you.', D ) ),
			text( 'costLabel', __( 'Cost label', D ) ),
			text( 'costNote', __( 'Cost note', D ), { help: __( 'Shown beside the price, for example "per appraiser per day".', D ) } ),
			el( 'p', { key: 'prices-label', style: { margin: '16px 0 4px', fontWeight: 600 } }, __( 'Prices', D ) ),
			el.apply( null, [ 'div', { key: 'prices' } ].concat( wsoBlocks.listBody( {
				items: wsoBlocks.toPairs( ( props.value || {} ).prices, [ 'label', 'amount', 'url' ], 1 ),
				fields: [
					{ key: 'label', label: __( 'Tier (optional)', D ) },
					{ key: 'amount', label: __( 'Amount', D ) },
					{ key: 'url', label: __( 'Checkout link (optional)', D ) },
				],
				itemLabel: __( 'Price', D ),
				addLabel: __( 'Add price', D ),
				max: 6,
				// A price without a checkout link is saved without an empty one.
				onChange: function ( v ) {
					setKey( 'prices', v.map( function ( price ) {
						var saved = Object.assign( {}, price );
						if ( ! saved.url ) {
							delete saved.url;
						}
						return saved;
					} ) );
				},
			} ) ) ),
			el( 'p', { key: 'prices-help', className: 'description' }, __( 'A price with no tier, such as $300, is fine.', D ) ),
			el( C.ToggleControl, {
				key: 'byCountry',
				label: __( 'Show each visitor only their own country’s price', D ),
				help: __( 'Needs three prices with the tiers Tier 1, Tier 2 and Tier 3. All three are shown here in the editor.', D ),
				checked: !! plainObject( props.value ).byCountry,
				onChange: function ( v ) { setKey( 'byCountry', v ); },
			} ),
			text( 'buttonLabel', __( 'Checkout button label', D ), { help: __( 'The button shows beside a price that has a checkout link. Leave empty for no button.', D ) } ),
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
		var steps = stepsOf( plainObject( props.value ).steps );
		var prices = pricesOf( plainObject( props.value ).prices );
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
									el( 'span', { className: 'wso-options__price-amount' }, p.amount ),
									p.url.trim() && o.buttonLabel ? el( 'span', { className: 'wso-button wso-options__buy' }, o.buttonLabel ) : null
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
