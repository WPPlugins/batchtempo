( function ( plugins, element, checkout ) {
	const el = element.createElement;

	const Summary = ( { extensions } ) => {
		const data = extensions && extensions.batchtempo;
		if ( ! data || ! data.value ) {
			return null;
		}
		return el(
			'div',
			{ className: 'wc-block-components-totals-item batchtempo-summary' },
			el( 'span', { className: 'wc-block-components-totals-item__label' }, data.label ),
			el( 'span', { className: 'wc-block-components-totals-item__value' }, data.value )
		);
	};

	const render = () => el( checkout.ExperimentalOrderMeta, null, el( Summary ) );

	if ( checkout && checkout.ExperimentalOrderMeta ) {
		plugins.registerPlugin( 'batchtempo-summary', { render, scope: 'woocommerce-checkout' } );
		plugins.registerPlugin( 'batchtempo-summary-cart', { render, scope: 'woocommerce-cart' } );
	}
} )( window.wp.plugins, window.wp.element, window.wc && window.wc.blocksCheckout );
