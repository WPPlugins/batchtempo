( function () {
	// Page caches can keep a date after its cutoff. Ask the store for the current one when that happens.
	const MAX_TIMEOUT = 2147483647;

	const refresh = async ( node ) => {
		try {
			const response = await fetch( node.dataset.batchtempoUrl, { cache: 'no-store', credentials: 'omit' } );
			if ( ! response.ok ) {
				throw new Error( response.status );
			}
			const data = await response.json();
			node.textContent = data.text;
			node.hidden = ! data.applies;
			node.dataset.batchtempoUntil = data.valid_until || '';
			watch( node, 60000 ); // Never faster than once a minute, even if this device's clock is wrong.
		} catch ( error ) {
			node.hidden = true; // No date is better than a wrong one.
		}
	};

	const watch = ( node, minWait = 0 ) => {
		const until = parseInt( node.dataset.batchtempoUntil, 10 ) * 1000;
		if ( until ) {
			const wait = Math.max( minWait, until - Date.now() );
			if ( wait <= MAX_TIMEOUT ) {
				setTimeout( () => refresh( node ), wait ? wait + 500 : 0 );
			}
		}
	};

	const nodes = document.querySelectorAll( '.batchtempo-date[data-batchtempo-url]' );
	nodes.forEach( ( node ) => watch( node ) );

	// Variable products: each variation has its own text, and virtual ones have none.
	if ( window.jQuery ) {
		window.jQuery( document.body ).on( 'found_variation', '.variations_form', ( event, variation ) => {
			nodes.forEach( ( node ) => {
				node.textContent = variation.batchtempo_text || '';
				node.hidden = ! variation.batchtempo_text;
			} );
		} );
	}
} )();
