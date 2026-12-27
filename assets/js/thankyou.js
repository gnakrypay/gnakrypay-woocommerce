( function () {
	var c = window.gnakrypayThankyou, p = document.getElementById( 'gnakrypay-status' );
	if ( ! c || ! p ) { return; }
	var t0 = Date.now();
	function tick() {
		var u = c.url + ( c.url.indexOf( '?' ) > -1 ? '&' : '?' ) + 'order_id=' + encodeURIComponent( c.orderId ) + '&key=' + encodeURIComponent( c.key );
		fetch( u, { credentials: 'same-origin' } ).then( function ( r ) { return r.json(); } ).then( function ( j ) {
			if ( j && j.paid ) { p.textContent = c.paid; return; }
			if ( Date.now() - t0 > 60000 ) { p.textContent = c.late; return; }
			setTimeout( tick, 3000 );
		} ).catch( function () {
			if ( Date.now() - t0 > 60000 ) { p.textContent = c.late; return; }
			setTimeout( tick, 3000 );
		} );
	}
	tick();
} )();
