/**
 * Shared editor helpers for the section blocks: window.wsoBlocks.
 * Plain JavaScript on wp.element, no build step.
 */
( function () {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var c = wp.components;
	var be = wp.blockEditor;
	var D = 'blueworx-client-wso';

	// Any line ending PHP's line-ending match knows: CRLF, LF, CR, vertical tab, form feed, NEL, line and paragraph separators.
	var LINE_ENDINGS = new RegExp( '\r\n|[\n\r\v\f' + String.fromCharCode( 0x85, 0x2028, 0x2029 ) + ']' );

	// The Event Management page draws its sections with smaller text (assets/theme-names.css), marked by a
	// data attribute. On the page the server marks them; here the editor marks them the same way, so the preview
	// matches. A page is that page when it holds both the proof and the steps section, at any depth (a Group
	// around a section still counts, as on the page).
	var eventPageChecks = 0;
	function holdsBlocks( blocks, wanted ) {
		var found = {};
		eventPageChecks++;
		( function walk( list ) {
			list.forEach( function ( b ) {
				found[ b.name ] = true;
				if ( b.innerBlocks && b.innerBlocks.length ) { walk( b.innerBlocks ); }
			} );
		}( blocks ) );
		return wanted.every( function ( name ) { return found[ name ]; } );
	}

	// Every section asks whether the page is the Event Management page, on every editor update. The list of blocks
	// is the same object until something changes, so the answer is worked out once per update and shared.
	var lastBlocks = null;
	var lastAnswer = false;
	function pageHoldsEventSections( blocks ) {
		if ( blocks !== lastBlocks ) {
			lastBlocks = blocks;
			lastAnswer = holdsBlocks( blocks, [ 'wso/section-proof', 'wso/section-steps' ] );
		}
		return lastAnswer;
	}

	wp.hooks.addFilter(
		'editor.BlockListBlock',
		'blueworx-client-wso/small-text',
		wp.compose.createHigherOrderComponent( function ( BlockListBlock ) {
			return function ( props ) {
				var isEventPage = wp.data.useSelect( function ( select ) {
					return pageHoldsEventSections( select( 'core/block-editor' ).getBlocks() );
				}, [] );
				if ( ! isEventPage || 0 !== String( props.name ).indexOf( 'wso/section-' ) ) {
					return el( BlockListBlock, props );
				}
				return el( BlockListBlock, Object.assign( {}, props, {
					wrapperProps: Object.assign( {}, props.wrapperProps, { 'data-wso-small-text': 'true' } ),
				} ) );
			};
		}, 'withSmallText' )
	);

	function isText( v ) { return typeof v === 'string' || typeof v === 'number'; }

	// A list of words, from what is saved: a list, or (on a page saved before lists existed) one text with an
	// item on each line. Same reading as BlueWorx_Blocks::text_list(), except that blank rows in a list are kept
	// so a row someone has just added stays on screen while they type in it.
	function toWords( value ) {
		if ( Array.isArray( value ) ) {
			return value.map( function ( v ) { return isText( v ) ? String( v ) : ''; } );
		}
		if ( typeof value === 'string' ) {
			return value.split( LINE_ENDINGS ).map( function ( t ) { return t.trim(); } ).filter( function ( t ) { return t !== ''; } );
		}
		return [];
	}

	// A list of pairs (a tier and its price), from what is saved: a list of objects, or one text with a
	// "First | Second" line for each. A legacy line with no bar goes in the key at `bare` (0 or 1).
	function toPairs( value, keys, bare ) {
		if ( Array.isArray( value ) ) {
			return value.map( function ( raw ) {
				var pair = {};
				keys.forEach( function ( k ) { pair[ k ] = raw && isText( raw[ k ] ) ? String( raw[ k ] ) : ''; } );
				return pair;
			} );
		}
		return toWords( value ).map( function ( line ) {
			var pair = {};
			var bar = line.indexOf( '|' );
			keys.forEach( function ( k ) { pair[ k ] = ''; } );
			if ( bar === -1 ) {
				pair[ keys[ bare || 0 ] ] = line;
			} else {
				pair[ keys[ 0 ] ] = line.slice( 0, bar ).trim();
				pair[ keys[ 1 ] ] = line.slice( bar + 1 ).trim();
			}
			return pair;
		} );
	}

	function blankFor( fields ) {
		var blank = {};
		fields.forEach( function ( f ) { blank[ f.key ] = 'list' === f.type || 'pairs' === f.type ? [] : ''; } );
		return blank;
	}

	// The rows of a list edited in the sidebar, as a list of elements: each row's fields, then move up, move down
	// and remove, and an add button. o.min and o.max say how many rows there may be (the add button stops at the
	// most, the remove buttons at the least). A field of type 'list' holds a list of words inside the row, and one
	// of type 'pairs' a list of { fields } pairs, each edited the same way.
	function listBody( o ) {
		var items = Array.isArray( o.items ) ? o.items : [];
		var fields = o.fields || [];
		var min = o.min || 0;
		var max = o.max || 0;

		function update( next ) { o.onChange( next ); }
		function change( i, key, value ) {
			update( items.map( function ( item, n ) {
				if ( n !== i ) { return item; }
				var copy = Object.assign( {}, item );
				copy[ key ] = value;
				return copy;
			} ) );
		}
		function move( i, by ) {
			var j = i + by;
			if ( j < 0 || j >= items.length ) { return; }
			var next = items.slice();
			var tmp = next[ i ];
			next[ i ] = next[ j ];
			next[ j ] = tmp;
			update( next );
		}
		function add() {
			if ( max && items.length >= max ) { return; }
			update( items.concat( [ blankFor( fields ) ] ) );
		}
		function canRemove() { return items.length > min; }

		var rows = items.map( function ( item, i ) {
			return el(
				'div',
				{ key: i, className: 'wso-list__row', role: 'group', 'aria-label': ( o.itemLabel || __( 'Item', D ) ) + ' ' + ( i + 1 ), style: { marginBottom: '16px', paddingBottom: '12px', borderBottom: '1px solid #ddd' } },
				fields.map( function ( f ) {
					// A list of words inside the row.
					if ( 'list' === f.type ) {
						return el(
							'div',
							{ key: f.key, style: { margin: '8px 0' } },
							el( 'p', { style: { margin: '0 0 4px', fontWeight: 600 } }, f.label ),
							textListBody( {
								items: item[ f.key ],
								itemLabel: f.itemLabel || f.label,
								addLabel: f.addLabel,
								min: f.min,
								max: f.max,
								onChange: function ( v ) { change( i, f.key, v ); },
							} )
						);
					}
					// A list of pairs inside the row.
					if ( 'pairs' === f.type ) {
						var keys = f.fields.map( function ( x ) { return x.key; } );
						return el(
							'div',
							{ key: f.key, style: { margin: '8px 0' } },
							el( 'p', { style: { margin: '0 0 4px', fontWeight: 600 } }, f.label ),
							listBody( {
								items: toPairs( item[ f.key ], keys, f.bare ),
								fields: f.fields,
								itemLabel: f.itemLabel || f.label,
								addLabel: f.addLabel,
								min: f.min,
								max: f.max,
								onChange: function ( v ) { change( i, f.key, v ); },
							} )
						);
					}
					// A switch, saved as '1' when on and '' when off, so it reads like every other text field.
					if ( 'toggle' === f.type ) {
						return el( c.ToggleControl, {
							key: f.key,
							__nextHasNoMarginBottom: true,
							label: f.label,
							checked: '1' === item[ f.key ],
							onChange: function ( v ) { change( i, f.key, v ? '1' : '' ); },
						} );
					}
					// An image field writes imageId, imageUrl and imageAlt on the item.
					if ( 'image' === f.type ) {
						return el(
							'div',
							{ key: f.key, style: { margin: '8px 0' } },
							el( 'p', { style: { margin: '0 0 4px' } }, f.label ),
							el( be.MediaUploadCheck, null,
								el( be.MediaUpload, {
									allowedTypes: [ 'image' ],
									onSelect: function ( m ) {
										update( items.map( function ( it, n ) {
											return n === i ? Object.assign( {}, it, { imageId: m.id, imageUrl: m.url, imageAlt: m.alt || '' } ) : it;
										} ) );
									},
									render: function ( p ) {
										return el( c.Button, { variant: 'secondary', size: 'small', onClick: p.open }, item.imageUrl ? __( 'Change image', D ) : __( 'Choose image', D ) );
									},
								} )
							),
							item.imageUrl ? el( 'img', { src: item.imageUrl, alt: '', style: { display: 'block', width: '48px', margin: '8px 0' } } ) : null,
							item.imageUrl ? el( c.Button, {
								size: 'small',
								variant: 'tertiary',
								isDestructive: true,
								onClick: function () {
									update( items.map( function ( it, n ) {
										return n === i ? Object.assign( {}, it, { imageId: 0, imageUrl: '', imageAlt: '' } ) : it;
									} ) );
								},
							}, __( 'Remove image', D ) ) : null,
							el( c.TextControl, {
								__nextHasNoMarginBottom: true,
								label: __( 'Image description (alt text)', D ),
								value: item.imageAlt || '',
								onChange: function ( v ) { change( i, 'imageAlt', v ); },
							} )
						);
					}
					var Field = f.multiline ? c.TextareaControl : c.TextControl;
					return el( Field, {
						key: f.key,
						__nextHasNoMarginBottom: true,
						label: f.label,
						value: item[ f.key ] || '',
						onChange: function ( v ) { change( i, f.key, v ); },
					} );
				} ),
				el(
					'div',
					{ style: { display: 'flex', gap: '4px', marginTop: '8px' } },
					el( c.Button, { size: 'small', variant: 'secondary', disabled: i === 0, onClick: function () { move( i, -1 ); } }, __( 'Move up', D ) ),
					el( c.Button, { size: 'small', variant: 'secondary', disabled: i === items.length - 1, onClick: function () { move( i, 1 ); } }, __( 'Move down', D ) ),
					el( c.Button, {
						size: 'small',
						isDestructive: true,
						variant: 'tertiary',
						disabled: ! canRemove(),
						onClick: function () { update( items.filter( function ( _, n ) { return n !== i; } ) ); },
					}, __( 'Remove', D ) )
				)
			);
		} );

		var atMax = !! max && items.length >= max;
		return rows.concat( [
			max ? el( 'p', { key: 'limit', className: 'description', style: { margin: '0 0 8px', fontSize: '12px' } }, atMax ? __( 'That is the most this list can hold.', D ) : __( 'This list can hold up to', D ) + ' ' + max + '.' ) : null,
			el( c.Button, { key: 'add', variant: 'primary', disabled: atMax, onClick: add }, o.addLabel || __( 'Add', D ) ),
		] );
	}

	// A list of objects edited in the sidebar: add, remove, move up, move down.
	function listControl( o ) {
		return el.apply( null, [ c.PanelBody, { title: o.label, initialOpen: false } ].concat( listBody( o ) ) );
	}

	// The rows of a list of words, one text box each. onChange gets the whole list as an array of strings.
	function textListBody( o ) {
		return listBody( {
			items: toWords( o.items ).map( function ( t ) { return { text: t }; } ),
			fields: [ { key: 'text', label: o.itemLabel || __( 'Item', D ) } ],
			itemLabel: o.itemLabel,
			addLabel: o.addLabel,
			min: o.min,
			max: o.max,
			onChange: function ( rows ) { o.onChange( rows.map( function ( r ) { return r.text; } ) ); },
		} );
	}

	// A sidebar panel holding a list of words (tags, ticked items, steps), however the page was saved.
	function textListControl( o ) {
		return el.apply( null, [ c.PanelBody, { title: o.label, initialOpen: !! o.open, key: o.key } ].concat( textListBody( o ) ) );
	}

	// A sidebar panel holding a list of pairs (a price tier and its amount): o.fields are the two text boxes.
	function pairListControl( o ) {
		var keys = o.fields.map( function ( f ) { return f.key; } );
		return el.apply( null, [ c.PanelBody, { title: o.label, initialOpen: !! o.open, key: o.key } ].concat( listBody( {
			items: toPairs( o.items, keys, o.bare ),
			fields: o.fields,
			itemLabel: o.itemLabel,
			addLabel: o.addLabel,
			min: o.min,
			max: o.max,
			onChange: o.onChange,
		} ) ) );
	}

	// imageControl( { label, id, url, alt, onChange } ): id is optional (default 0). Picks an image from the media library;
	// reports { imageId, imageUrl, imageAlt }. A newly chosen image brings its own description, or none (never
	// the old image's). Editing only the alt text keeps the current id and url.
	function imageControl( o ) {
		return el(
			c.PanelBody,
			{ title: o.label, initialOpen: false },
			el( be.MediaUploadCheck, null,
				el( be.MediaUpload, {
					allowedTypes: [ 'image' ],
					onSelect: function ( m ) {
						o.onChange( { imageId: m.id, imageUrl: m.url, imageAlt: m.alt || '' } );
					},
					render: function ( p ) {
						return el( c.Button, { variant: 'secondary', onClick: p.open }, o.url ? __( 'Change image', D ) : __( 'Choose image', D ) );
					},
				} )
			),
			o.url ? el( 'img', { src: o.url, alt: '', style: { display: 'block', maxWidth: '100%', margin: '12px 0' } } ) : null,
			o.url ? el( c.Button, {
				variant: 'tertiary',
				isDestructive: true,
				onClick: function () { o.onChange( { imageId: 0, imageUrl: '', imageAlt: '' } ); },
			}, __( 'Remove image', D ) ) : null,
			el( c.TextControl, {
				__nextHasNoMarginBottom: true,
				label: __( 'Image description (alt text)', D ),
				value: o.alt || '',
				onChange: function ( v ) { o.onChange( { imageId: o.id || 0, imageUrl: o.url || '', imageAlt: v } ); },
			} )
		);
	}

	// A button or link: its words and its address.
	function linkControl( o ) {
		return el(
			c.PanelBody,
			{ title: o.label, initialOpen: false },
			el( c.TextControl, {
				__nextHasNoMarginBottom: true,
				label: __( 'Text', D ),
				value: o.text || '',
				onChange: function ( v ) { o.onChange( { text: v, url: o.url || '' } ); },
			} ),
			el( c.TextControl, {
				__nextHasNoMarginBottom: true,
				label: __( 'Address', D ),
				type: 'url',
				value: o.url || '',
				onChange: function ( v ) { o.onChange( { text: o.text || '', url: v } ); },
			} )
		);
	}

	// A sidebar panel of plain fields, each bound to one attribute: [ { key, label, multiline, number } ].
	function fieldsPanel( o ) {
		return el(
			c.PanelBody,
			{ title: o.label, initialOpen: !! o.open, key: o.key },
			o.fields.map( function ( f ) {
				var Field = f.multiline ? c.TextareaControl : c.TextControl;
				return el( Field, {
					key: f.key,
					__nextHasNoMarginBottom: true,
					label: f.label,
					help: f.help,
					type: f.number ? 'number' : undefined,
					value: undefined === o.attributes[ f.key ] || null === o.attributes[ f.key ] ? '' : String( o.attributes[ f.key ] ),
					onChange: function ( v ) {
						var next = {};
						next[ f.key ] = f.number ? ( parseInt( v, 10 ) || 0 ) : v;
						o.set( next );
					},
				} );
			} )
		);
	}

	// The SureForms form dropdown for a block's settings. The saved value stays the form's ID (a number),
	// so a page that typed an ID on an earlier version keeps working. window.wsoFormChoices comes from PHP.
	// o: { attributes, set, key, label }
	function formPicker( o ) {
		var choices = window.wsoFormChoices || { available: false, forms: [] };
		var current = parseInt( o.attributes[ o.key ], 10 ) || 0;

		if ( ! choices.available ) {
			return el(
				c.Notice,
				{ status: 'warning', isDismissible: false, className: 'wso-form-picker-note' },
				__( 'SureForms is switched off, so forms cannot be listed here. The button is shown instead.', D )
			);
		}

		var options = [ { label: __( 'No form: show the button instead', D ), value: '0' } ];
		var known = false;
		choices.forms.forEach( function ( f ) {
			if ( f.id === current ) { known = true; }
			options.push( { label: f.title, value: String( f.id ) } );
		} );
		if ( current > 0 && ! known ) {
			/* translators: %d: a form ID typed on an earlier version of the page. */
			options.push( { label: wp.i18n.sprintf( __( 'Form %d (not in the list)', D ), current ), value: String( current ) } );
		}

		return el( c.SelectControl, {
			__nextHasNoMarginBottom: true,
			label: o.label,
			value: String( current ),
			options: options,
			onChange: function ( v ) {
				var next = {};
				next[ o.key ] = parseInt( v, 10 ) || 0;
				o.set( next );
			},
		} );
	}

	// A section whose preview is drawn by its render.php, with every field in the sidebar.
	// panels( attributes, setAttributes ) returns the sidebar panels.
	// options.httpMethod: 'POST' sends the attributes in the body, for a block whose settings can be too long for a web address.
	function serverBlock( name, panels, options ) {
		wp.blocks.registerBlockType( name, {
			edit: function ( props ) {
				var blockProps = be.useBlockProps();
				return el(
					wp.element.Fragment,
					null,
					el.apply( null, [ be.InspectorControls, null ].concat( panels( props.attributes, props.setAttributes ) ) ),
					el( 'div', blockProps, el( wp.serverSideRender, { block: name, attributes: props.attributes, httpMethod: options && options.httpMethod ? options.httpMethod : undefined } ) )
				);
			},
			// Nothing is saved but the attributes: render.php draws the section.
			save: function () { return null; },
		} );
	}

	window.wsoBlocks = {
		eventPageChecks: function () { return eventPageChecks; },
		listControl: listControl,
		textListControl: textListControl,
		pairListControl: pairListControl,
		textListBody: textListBody,
		listBody: listBody,
		toWords: toWords,
		toPairs: toPairs,
		imageControl: imageControl,
		linkControl: linkControl,
		fieldsPanel: fieldsPanel,
		formPicker: formPicker,
		serverBlock: serverBlock,
	};
}() );
