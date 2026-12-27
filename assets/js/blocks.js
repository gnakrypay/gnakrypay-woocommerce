( function () {
	var registry = window.wc && window.wc.wcBlocksRegistry;
	var settings = window.wc && window.wc.wcSettings;
	if ( ! registry || ! settings ) { return; }
	var data = settings.getSetting( 'gnakrypay_data', {} );
	var el = window.wp.element.createElement;
	var decode = window.wp.htmlEntities.decodeEntities;
	var label = decode( data.title || 'GnakryPay' );
	var content = function () { return el( 'div', null, decode( data.description || '' ) ); };
	registry.registerPaymentMethod( {
		name: 'gnakrypay',
		label: el( 'span', null, label ),
		content: el( content ),
		edit: el( content ),
		canMakePayment: function () { return true; },
		ariaLabel: label,
		supports: { features: data.supports || [ 'products' ] }
	} );
} )();
