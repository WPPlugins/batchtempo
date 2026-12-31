( function ( blocks, element, blockEditor, components, i18n ) {
	const el = element.createElement;
	const __ = i18n.__;

	blocks.registerBlockType( 'batchtempo/next-date', {
		edit( props ) {
			const id = props.attributes.productId;
			return el(
				element.Fragment,
				null,
				el(
					blockEditor.InspectorControls,
					null,
					el(
						components.PanelBody,
						{ title: __( 'Product', 'batchtempo' ) },
						el( components.TextControl, {
							label: __( 'Product ID', 'batchtempo' ),
							help: __( 'Leave it empty to use the product of the current page.', 'batchtempo' ),
							type: 'number',
							min: 0,
							value: id || '',
							onChange: ( value ) => props.setAttributes( { productId: Math.max( 0, parseInt( value, 10 ) || 0 ) } ),
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
						} )
					)
				),
				el(
					'div',
					blockEditor.useBlockProps(),
					__( 'The next planned date appears here in the store.', 'batchtempo' )
				)
			);
		},
		save: () => null,
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.i18n );
