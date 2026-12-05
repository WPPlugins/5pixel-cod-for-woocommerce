/**
 * Gutenberg block "Cash on delivery info" (server-side rendered).
 */
( function ( wp ) {
	'use strict';
	if ( ! wp || ! wp.blocks ) {
		return;
	}
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var D = '5pixel-cod-for-woocommerce';
	var be = wp.blockEditor || wp.editor;
	var c = wp.components;
	var SSR = wp.serverSideRender;

	wp.blocks.registerBlockType( '5pixel-cod-for-woocommerce/info', {
		apiVersion: 3,
		title: __( 'Cash on delivery info', D ),
		description: __( 'Shows whether cash on delivery is available and its fee.', D ),
		category: 'woocommerce',
		icon: 'money-alt',
		keywords: [ 'cod', 'dobierka', 'dobírka' ],
		attributes: {
			product: { type: 'number', default: 0 },
			show: { type: 'string', default: 'both' }
		},
		edit: function ( props ) {
			var a = props.attributes;
			var blockProps = be.useBlockProps ? be.useBlockProps() : {};
			return el( 'div', blockProps,
				el( be.InspectorControls, null,
					el( c.PanelBody, { title: __( 'Settings', D ) },
						el( c.TextControl, {
							label: __( 'Product ID', D ),
							help: __( 'Empty = current product, outside a product page the cart.', D ),
							type: 'number',
							value: a.product || '',
							onChange: function ( v ) { props.setAttributes( { product: parseInt( v, 10 ) || 0 } ); }
						} ),
						el( c.SelectControl, {
							label: __( 'Show', D ),
							value: a.show,
							options: [
								{ value: 'both', label: __( 'Availability and fee', D ) },
								{ value: 'fee', label: __( 'Fee only', D ) },
								{ value: 'availability', label: __( 'Availability only', D ) }
							],
							onChange: function ( v ) { props.setAttributes( { show: v } ); }
						} )
					)
				),
				SSR ? el( SSR, { block: '5pixel-cod-for-woocommerce/info', attributes: a, EmptyResponsePlaceholder: function () {
					return el( 'p', { className: 'wdob-info' }, __( 'Cash on delivery info (shown on the website).', D ) );
				} } ) : el( 'p', null, __( 'Cash on delivery info', D ) )
			);
		},
		save: function () {
			return null;
		}
	} );
}( window.wp ) );
