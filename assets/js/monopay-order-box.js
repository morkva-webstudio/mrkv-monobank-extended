( function () {
	// Plata by mono order box: finalize or cancel a hold, "Check payment status" (both reload the page to show
	// the new order state: the status check updates the order the same way as before, without an answer of its own).
	const cfg = window.MrkvMonoOrder || {};

	document.querySelectorAll( '.mrkv-mono-hold' ).forEach( ( box ) => {
		box.querySelectorAll( 'button[data-mrkv-hold]' ).forEach( ( button ) => {
			button.addEventListener( 'click', () => {
				const final = 'final' === button.dataset.mrkvHold;
				const body = new URLSearchParams( {
					action: final ? 'mrkv_mono_final_payment_hold' : 'mrkv_mono_cancel_payment_hold',
					order_id: box.dataset.mrkvOrder,
					nonce: box.dataset.mrkvNonce,
				} );
				if ( final ) {
					body.set( 'finalization_amount', box.querySelector( 'input[name="finalization_amount"]' ).value );
				}

				box.querySelectorAll( 'button' ).forEach( ( b ) => ( b.disabled = true ) );
				fetch( cfg.ajaxUrl, { method: 'POST', body, credentials: 'same-origin' } ).finally( () => window.location.reload() );
			} );
		} );
	} );

	document.querySelectorAll( '.mrkv-mono-status button' ).forEach( ( button ) => {
		const result = button.parentNode.querySelector( '.mrkv-mono-status__result' );

		button.addEventListener( 'click', () => {
			button.disabled = true;
			result.textContent = cfg.checking || '…';

			const body = new URLSearchParams( {
				action: 'mrkv_mono_accuiring_status_check',
				nonce: button.dataset.mrkvNonce,
				order_id: button.dataset.mrkvOrder,
			} );

			fetch( cfg.ajaxUrl, { method: 'POST', body, credentials: 'same-origin' } ).finally( () => window.location.reload() );
		} );
	} );
} )();
