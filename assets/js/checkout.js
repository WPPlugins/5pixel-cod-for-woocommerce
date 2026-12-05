/**
 * 5pixel COD for WooCommerce – classic checkout.
 *
 * - refreshes the order review when the payment method changes (the COD fee follows the choice);
 * - refreshes after e-mail / phone changes when rules depend on them;
 * - e-mail verification box under "Cash on delivery".
 */
( function ( $ ) {
	'use strict';

	var cfg = window.wdobCheckout || {};
	var i18n = cfg.i18n || {};
	var $body = $( document.body );

	function url( endpoint ) {
		return String( cfg.ajax || '' ).replace( '%%endpoint%%', endpoint );
	}

	function refresh() {
		$body.trigger( 'update_checkout' );
	}

	// Payment method change → recalculate (fee on/off).
	$( document ).on( 'change', 'form.checkout input[name="payment_method"]', refresh );

	// E-mail / phone change → rules (block list, history, verification) may change.
	if ( cfg.watchFields ) {
		var timer;
		$( document ).on( 'change', 'form.checkout #billing_email, form.checkout #billing_phone, form.checkout #billing_company', function () {
			clearTimeout( timer );
			timer = setTimeout( refresh, 300 );
		} );
	}

	function message( $box, text, isError ) {
		$box.find( '.wdob-verify__msg' ).text( text || '' ).toggleClass( 'is-error', !! isError );
	}

	function email() {
		return String( $( '#billing_email' ).val() || '' ).trim();
	}

	$( document ).on( 'click', '.wdob-verify__send', function ( e ) {
		e.preventDefault();
		var $btn = $( this );
		var $box = $btn.closest( '[data-wdob-verify]' );
		if ( ! email() ) {
			message( $box, i18n.noEmail, true );
			$( '#billing_email' ).trigger( 'focus' );
			return;
		}
		$btn.prop( 'disabled', true );
		message( $box, i18n.sending );
		$.post( url( 'wdob_send_code' ), { nonce: cfg.nonce, email: email() } )
			.done( function ( res ) {
				message( $box, res && res.data ? res.data.message : i18n.error, ! ( res && res.success ) );
				if ( res && res.success ) {
					$box.find( '.wdob-verify__code' ).trigger( 'focus' );
				}
			} )
			.fail( function () { message( $box, i18n.error, true ); } )
			.always( function () { setTimeout( function () { $btn.prop( 'disabled', false ); }, 3000 ); } );
	} );

	$( document ).on( 'click', '.wdob-verify__check', function ( e ) {
		e.preventDefault();
		var $btn = $( this );
		var $box = $btn.closest( '[data-wdob-verify]' );
		$btn.prop( 'disabled', true );
		message( $box, i18n.checking );
		$.post( url( 'wdob_check_code' ), { nonce: cfg.nonce, email: email(), code: $box.find( '.wdob-verify__code' ).val() } )
			.done( function ( res ) {
				message( $box, res && res.data ? res.data.message : i18n.error, ! ( res && res.success ) );
				if ( res && res.success ) {
					refresh();
				}
			} )
			.fail( function () { message( $box, i18n.error, true ); } )
			.always( function () { $btn.prop( 'disabled', false ); } );
	} );

	// Enter in the code field confirms the code instead of submitting the order.
	$( document ).on( 'keydown', '.wdob-verify__code', function ( e ) {
		if ( e.key === 'Enter' ) {
			e.preventDefault();
			$( this ).closest( '[data-wdob-verify]' ).find( '.wdob-verify__check' ).trigger( 'click' );
		}
	} );
}( jQuery ) );
