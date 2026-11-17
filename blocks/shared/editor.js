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

	// A list of objects edited in the sidebar: add, remove, move up, move down.
	function listControl( o ) {
		var items = Array.isArray( o.items ) ? o.items : [];
		var fields = o.fields || [];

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
			var blank = {};
			fields.forEach( function ( f ) { blank[ f.key ] = ''; } );
			update( items.concat( [ blank ] ) );
		}

		return el(
			c.PanelBody,
			{ title: o.label, initialOpen: false },
			items.map( function ( item, i ) {
				return el(
					'div',
					{ key: i, style: { marginBottom: '16px', paddingBottom: '12px', borderBottom: '1px solid #ddd' } },
					fields.map( function ( f ) {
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
							onClick: function () { update( items.filter( function ( _, n ) { return n !== i; } ) ); },
						}, __( 'Remove', D ) )
					)
				);
			} ),
			el( c.Button, { variant: 'primary', onClick: add }, o.addLabel || __( 'Add', D ) )
		);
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

	// A section whose preview is drawn by its render.php, with every field in the sidebar.
	// panels( attributes, setAttributes ) returns the sidebar panels.
	function serverBlock( name, panels ) {
		wp.blocks.registerBlockType( name, {
			edit: function ( props ) {
				var blockProps = be.useBlockProps();
				return el(
					wp.element.Fragment,
					null,
					el.apply( null, [ be.InspectorControls, null ].concat( panels( props.attributes, props.setAttributes ) ) ),
					el( 'div', blockProps, el( wp.serverSideRender, { block: name, attributes: props.attributes } ) )
				);
			},
			// Nothing is saved but the attributes: render.php draws the section.
			save: function () { return null; },
		} );
	}

	window.wsoBlocks = {
		listControl: listControl,
		imageControl: imageControl,
		linkControl: linkControl,
		fieldsPanel: fieldsPanel,
		serverBlock: serverBlock,
	};
}() );
