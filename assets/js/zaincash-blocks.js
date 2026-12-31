( function () {
	var registerPaymentMethod = window.wc && window.wc.wcBlocksRegistry && window.wc.wcBlocksRegistry.registerPaymentMethod;
	var getSetting = window.wc && window.wc.wcSettings && window.wc.wcSettings.getSetting;
	var createElement = window.wp && window.wp.element && window.wp.element.createElement;
	var decodeEntities = window.wp && window.wp.htmlEntities && window.wp.htmlEntities.decodeEntities;

	if ( ! registerPaymentMethod || ! getSetting || ! createElement ) {
		return;
	}

	var settings = getSetting( 'zaincash_v2_data', {} );
	var titleText = decodeEntities ? decodeEntities( settings.title || 'ZainCash' ) : ( settings.title || 'ZainCash' );
	var descText = decodeEntities ? decodeEntities( settings.description || '' ) : ( settings.description || '' );

	var Label = function () {
		var children = [
			createElement( 'span', { key: 'label', style: { fontWeight: 600 } }, titleText )
		];
		if ( settings.icon ) {
			children.push(
				createElement( 'img', {
					key: 'icon',
					src: settings.icon,
					alt: titleText,
					style: { height: '26px', width: 'auto', borderRadius: '6px', marginInlineStart: '8px', verticalAlign: 'middle' }
				} )
			);
		}
		return createElement( 'span', { className: 'zc-v2-blocks-label', style: { display: 'inline-flex', alignItems: 'center' } }, children );
	};

	var Content = function () {
		var children = [
			createElement( 'div', { key: 'desc', style: { whiteSpace: 'pre-line' } }, descText )
		];
		if ( settings.buttonUrl ) {
			children.push(
				createElement( 'div', { key: 'btn-wrap', style: { marginTop: '10px' } },
					createElement( 'button', {
						type: 'button',
						onClick: function ( e ) {
							e.preventDefault();
							var btn = e.currentTarget;
							var img = btn.querySelector( 'img' );
							if ( img && settings.buttonDisabledUrl ) {
								img.src = settings.buttonDisabledUrl;
								setTimeout( function () { img.src = settings.buttonUrl; }, 4000 );
							}
							var submitBtn = document.querySelector( '.wc-block-components-checkout-place-order-button' );
							if ( submitBtn ) {
								submitBtn.click();
							}
						},
						style: { background: 'none', border: 0, padding: 0, cursor: 'pointer', display: 'inline-flex', alignItems: 'center' }
					},
						createElement( 'img', {
							src: settings.buttonUrl,
							alt: 'Pay with ZainCash',
							style: { maxHeight: '46px', height: '46px', width: 'auto', display: 'block' }
						} )
					)
				)
			);
		}
		return createElement( 'div', { className: 'zc-v2-blocks-content' }, children );
	};

	registerPaymentMethod( {
		name: 'zaincash_v2',
		label: createElement( Label, null ),
		content: createElement( Content, null ),
		edit: createElement( Content, null ),
		canMakePayment: function () { return true; },
		ariaLabel: titleText,
		supports: {
			features: settings.supports || [ 'products' ]
		}
	} );
} )();
