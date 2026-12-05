/**
 * 5pixel COD for WooCommerce – Cart & Checkout blocks.
 *
 * - tells the server which payment method is selected, so the COD fee follows the choice;
 * - shows the reason when cash on delivery is not available;
 * - e-mail verification box under the payment methods.
 *
 * No build step: plain wp.element / wp.data.
 */
( function () {
	'use strict';

	var wc = window.wc || {};
	var wp = window.wp || {};
	if ( ! wc.blocksCheckout || ! wp.data || ! wp.element ) {
		return;
	}

	var NS = '5pixel-cod-for-woocommerce';
	var CONTEXT = 'wc/checkout/payments';
	var __ = wp.i18n ? wp.i18n.__ : function ( s ) { return s; };
	var settings = ( wc.wcSettings && wc.wcSettings.getSetting ) ? wc.wcSettings.getSetting( NS + '_data', {} ) : {};
	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var select = wp.data.select;
	var dispatch = wp.data.dispatch;

	var lastMethod = null;
	var lastNotice = {};
	var root = null;
	var mounted = null;

	function ext() {
		var cart = select( 'wc/store/cart' );
		if ( ! cart || ! cart.getCartData ) {
			return null;
		}
		var data = cart.getCartData();
		return data && data.extensions ? data.extensions[ NS ] : null;
	}

	function activeMethod() {
		var payment = select( 'wc/store/payment' );
		return payment && payment.getActivePaymentMethod ? payment.getActivePaymentMethod() : '';
	}

	function update( method ) {
		try {
			wc.blocksCheckout.extensionCartUpdate( { namespace: NS, data: { payment_method: method } } );
		} catch ( e ) {}
	}

	function notice( id, text ) {
		var notices = dispatch( 'core/notices' );
		if ( ! notices ) {
			return;
		}
		var store = select( 'core/notices' );
		var exists = store && store.getNotices ? store.getNotices( CONTEXT ).some( function ( n ) { return n.id === id; } ) : !! lastNotice[ id ];
		// WooCommerce clears the payment notices after a failed checkout, so a missing notice is shown again.
		if ( lastNotice[ id ] === text && ( ! text || exists ) ) {
			return;
		}
		if ( exists ) {
			notices.removeNotice( id, CONTEXT );
		}
		lastNotice[ id ] = text;
		if ( text ) {
			notices.createNotice( 'info', text, { id: id, context: CONTEXT, isDismissible: false } );
		}
	}

	function post( endpoint, body ) {
		var form = new window.FormData();
		Object.keys( body ).forEach( function ( k ) { form.append( k, body[ k ] ); } );
		return window.fetch( String( settings.ajax || '' ).replace( '%%endpoint%%', endpoint ), { method: 'POST', body: form, credentials: 'same-origin' } )
			.then( function ( r ) { return r.json(); } );
	}

	function customerEmail() {
		var cart = select( 'wc/store/cart' );
		var data = cart && cart.getCustomerData ? cart.getCustomerData() : {};
		return ( data && data.billingAddress && data.billingAddress.email ) || '';
	}

	function VerifyBox() {
		var s1 = useState( '' );
		var s2 = useState( '' );
		var s3 = useState( false );
		var s4 = useState( false );
		var code = s1[ 0 ], setCode = s1[ 1 ];
		var msg = s2[ 0 ], setMsg = s2[ 1 ];
		var busy = s3[ 0 ], setBusy = s3[ 1 ];
		var isError = s4[ 0 ], setError = s4[ 1 ];

		function send() {
			var email = customerEmail();
			if ( ! email ) {
				setError( true );
				setMsg( __( 'Fill in your e-mail address first.', NS ) );
				return;
			}
			setBusy( true );
			setError( false );
			setMsg( __( 'Sending…', NS ) );
			post( 'wdob_send_code', { nonce: settings.nonce, email: email } ).then( function ( res ) {
				setError( ! ( res && res.success ) );
				setMsg( res && res.data ? res.data.message : __( 'Something went wrong. Please try again.', NS ) );
			} ).catch( function () {
				setError( true );
				setMsg( __( 'Something went wrong. Please try again.', NS ) );
			} ).then( function () { setBusy( false ); } );
		}

		function check() {
			setBusy( true );
			setError( false );
			setMsg( __( 'Checking…', NS ) );
			post( 'wdob_check_code', { nonce: settings.nonce, email: customerEmail(), code: code } ).then( function ( res ) {
				setError( ! ( res && res.success ) );
				setMsg( res && res.data ? res.data.message : __( 'Something went wrong. Please try again.', NS ) );
				if ( res && res.success ) {
					update( activeMethod() );
				}
			} ).catch( function () {
				setError( true );
				setMsg( __( 'Something went wrong. Please try again.', NS ) );
			} ).then( function () { setBusy( false ); } );
		}

		return el( 'div', { className: 'wdob-verify wdob-verify--block' },
			el( 'p', null, __( 'To pay cash on delivery, confirm your e-mail address. We will send you a code.', NS ) ),
			el( 'p', { className: 'wdob-verify__row' },
				el( 'button', { type: 'button', className: 'wc-block-components-button wp-element-button wdob-verify__send', onClick: send, disabled: busy }, __( 'Send code', NS ) )
			),
			el( 'p', { className: 'wdob-verify__row' },
				el( 'label', { htmlFor: 'wdob-code' }, __( 'Code from the e-mail', NS ) ),
				el( 'input', {
					id: 'wdob-code',
					type: 'text',
					inputMode: 'numeric',
					autoComplete: 'one-time-code',
					maxLength: 6,
					value: code,
					className: 'wdob-verify__code',
					onChange: function ( e ) { setCode( e.target.value ); },
					onKeyDown: function ( e ) { if ( e.key === 'Enter' ) { e.preventDefault(); check(); } }
				} ),
				el( 'button', { type: 'button', className: 'wc-block-components-button wp-element-button wdob-verify__check', onClick: check, disabled: busy || ! code }, __( 'Confirm', NS ) )
			),
			el( 'p', { className: 'wdob-verify__msg' + ( isError ? ' is-error' : '' ), role: 'status', 'aria-live': 'polite' }, msg )
		);
	}

	function verifyContainer() {
		var host = document.querySelector( '.wp-block-woocommerce-checkout-payment-block, .wc-block-checkout__payment-method' );
		if ( ! host ) {
			return null;
		}
		var box = document.getElementById( 'wdob-verify-root' );
		if ( ! box ) {
			box = document.createElement( 'div' );
			box.id = 'wdob-verify-root';
			host.appendChild( box );
		}
		return box;
	}

	function renderVerify( show ) {
		var box = verifyContainer();
		if ( ! box ) {
			return;
		}
		if ( show === mounted ) {
			return;
		}
		mounted = show;
		if ( wp.element.createRoot ) {
			if ( ! root ) {
				root = wp.element.createRoot( box );
			}
			root.render( show ? el( VerifyBox ) : null );
		} else if ( wp.element.render ) {
			wp.element.render( show ? el( VerifyBox ) : el( 'span' ), box );
		}
	}

	var scheduled = false;

	function sync() {
		scheduled = false;
		var method = activeMethod();
		if ( method && method !== lastMethod ) {
			lastMethod = method;
			update( method );
		}
		var data = ext();
		if ( ! data ) {
			return;
		}
		var isCod = method === 'cod';
		// The payment block may mount later, so the verification box is checked every time (it guards itself).
		renderVerify( !! ( data.available && isCod && data.verify ) );
		notice( 'wdob-reason', ! data.available && data.notice && data.message ? data.message : '' );
	}

	// Store changes fire many times in a row; handle them once, outside the dispatch that triggered them.
	wp.data.subscribe( function () {
		if ( scheduled ) {
			return;
		}
		scheduled = true;
		window.setTimeout( sync, 50 );
	} );
}() );
