<?php
/**
 * E-mail verification with a one-time code before a cash on delivery order.
 *
 * The code is sent by the website itself (wp_mail), stored only as a hash in a transient
 * and limited by attempts and sending frequency.
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Verify.
 */
class WDOB_Verify {

	const MAX_TRIES = 5;

	const COOKIE = 'wdob_verified';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wc_ajax_wdob_send_code', array( __CLASS__, 'ajax_send' ) );
		add_action( 'wc_ajax_wdob_check_code', array( __CLASS__, 'ajax_check' ) );
		add_filter( 'woocommerce_gateway_description', array( __CLASS__, 'gateway_description' ), 20, 2 );
	}

	/**
	 * Is the e-mail verified (in this session or remembered)?
	 *
	 * @param string $email E-mail.
	 */
	public static function is_verified( $email ) {
		$hash = wdob_hash( 'email', $email );
		if ( ! $hash ) {
			return false;
		}
		if ( function_exists( 'WC' ) && WC()->session && WC()->session->get( 'wdob_verified' ) === $hash ) {
			return true;
		}
		$bind = wdob_opt( 'verify_bind', 'account' );
		if ( 'email' === $bind ) {
			// Remembered for the e-mail on any device.
			$row = WDOB_History::row( 'email', $hash );
			return $row && ! empty( $row['verified_until'] ) && strtotime( $row['verified_until'] . ' UTC' ) > time();
		}
		if ( self::cookie_has( $hash ) ) {
			return true;
		}
		if ( 'account' === $bind && get_current_user_id() ) {
			$saved = get_user_meta( get_current_user_id(), '_wdob_verified', true );
			$key   = substr( $hash, 0, 32 );
			return is_array( $saved ) && isset( $saved[ $key ] ) && (int) $saved[ $key ] > time();
		}
		return false;
	}

	/**
	 * Remember a confirmed e-mail as the settings say: for the e-mail, in this browser, or in the browser and the account.
	 *
	 * @param string $email E-mail.
	 * @param int    $days  Days.
	 */
	public static function remember( $email, $days ) {
		$bind = wdob_opt( 'verify_bind', 'account' );
		if ( 'email' === $bind ) {
			WDOB_History::set_verified( $email, $days );
			return;
		}
		$hash  = wdob_hash( 'email', $email );
		$until = time() + max( 1, (int) $days ) * DAY_IN_SECONDS;
		if ( ! $hash ) {
			return;
		}
		$key = substr( $hash, 0, 32 );
		// Cookie: several e-mails can be remembered, each signed by the website.
		$list = self::cookie_list();
		unset( $list[ $key ] );
		$list[ $key ] = $until;
		$list         = array_slice( $list, -5, null, true );
		$parts        = array();
		foreach ( $list as $k => $u ) {
			$parts[] = $k . '.' . $u . '.' . self::sign( $k, $u );
		}
		$value               = implode( '~', $parts );
		$_COOKIE[ self::COOKIE ] = $value;
		if ( ! headers_sent() ) {
			setcookie(
				self::COOKIE,
				$value,
				array(
					'expires'  => max( $list ),
					'path'     => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
					'domain'   => defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
		if ( 'account' === $bind && get_current_user_id() ) {
			$saved = get_user_meta( get_current_user_id(), '_wdob_verified', true );
			$saved = is_array( $saved ) ? $saved : array();
			foreach ( $saved as $k => $u ) {
				if ( (int) $u < time() ) {
					unset( $saved[ $k ] );
				}
			}
			$saved[ $key ] = $until;
			update_user_meta( get_current_user_id(), '_wdob_verified', array_slice( $saved, -10, null, true ) );
		}
	}

	/**
	 * Valid entries of the browser cookie: key => until.
	 *
	 * @return array<string,int>
	 */
	private static function cookie_list() {
		$raw  = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		$list = array();
		foreach ( array_slice( explode( '~', $raw ), 0, 5 ) as $part ) {
			$bits = explode( '.', $part );
			if ( 3 !== count( $bits ) || ! preg_match( '/^[a-f0-9]{32}$/', $bits[0] ) || ! ctype_digit( $bits[1] ) ) {
				continue;
			}
			if ( (int) $bits[1] > time() && hash_equals( self::sign( $bits[0], (int) $bits[1] ), $bits[2] ) ) {
				$list[ $bits[0] ] = (int) $bits[1];
			}
		}
		return $list;
	}

	/**
	 * Does the browser cookie hold this e-mail?
	 *
	 * @param string $hash E-mail hash.
	 */
	private static function cookie_has( $hash ) {
		return isset( self::cookie_list()[ substr( $hash, 0, 32 ) ] );
	}

	/**
	 * Signature of a cookie entry.
	 *
	 * @param string $key   Key.
	 * @param int    $until Expiry.
	 */
	private static function sign( $key, $until ) {
		return substr( hash_hmac( 'sha256', $key . '|' . (int) $until, wp_salt( 'auth' ) . '|wdob' ), 0, 32 );
	}

	/**
	 * Verification box under "Cash on delivery" in the classic checkout.
	 *
	 * @param string $description Description.
	 * @param string $id          Gateway ID.
	 */
	public static function gateway_description( $description, $id ) {
		if ( 'cod' !== $id || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( is_admin() && ! wp_doing_ajax() ) ) {
			return $description;
		}
		if ( ! wdob_opt( 'enabled', 1 ) || ! ( wdob_opt( 'verify_on' ) || 'verify' === wdob_opt( 'history_action' ) ) ) {
			return $description;
		}
		$ctx = WDOB_Gateway::current_context();
		if ( ! $ctx ) {
			return $description;
		}
		$d = WDOB_Engine::decide( $ctx );
		if ( $d['verified'] ) {
			return $description . '<p class="wdob-verified">' . esc_html__( 'Your e-mail address is confirmed.', '5pixel-cod-for-woocommerce' ) . '</p>';
		}
		if ( ! $d['verify'] ) {
			return $description;
		}
		$html  = '<div class="wdob-verify" data-wdob-verify>';
		$html .= '<p>' . esc_html__( 'To pay cash on delivery, confirm your e-mail address. We will send you a code.', '5pixel-cod-for-woocommerce' ) . '</p>';
		$html .= '<p class="wdob-verify__row"><button type="button" class="button wdob-verify__send">' . esc_html__( 'Send code', '5pixel-cod-for-woocommerce' ) . '</button></p>';
		$html .= '<p class="wdob-verify__row"><label for="wdob_code">' . esc_html__( 'Code from the e-mail', '5pixel-cod-for-woocommerce' ) . '</label> ';
		$html .= '<input type="text" id="wdob_code" class="input-text wdob-verify__code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" /> ';
		$html .= '<button type="button" class="button wdob-verify__check">' . esc_html__( 'Confirm', '5pixel-cod-for-woocommerce' ) . '</button></p>';
		$html .= '<p class="wdob-verify__msg" role="status" aria-live="polite"></p>';
		$html .= '</div>';
		return $description . $html;
	}

	/**
	 * AJAX: send a code.
	 */
	public static function ajax_send() {
		check_ajax_referer( 'wdob-verify', 'nonce' );
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		if ( ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Enter a valid e-mail address.', '5pixel-cod-for-woocommerce' ) ) );
		}
		$hash = wdob_hash( 'email', $email );

		// A code is sent only when the visitor's own cart needs the verification for this e-mail.
		$ctx = WDOB_Context::from_cart();
		if ( ! $ctx || ! $ctx->items ) {
			wp_send_json_error( array( 'message' => __( 'Your cart is empty.', '5pixel-cod-for-woocommerce' ) ) );
		}
		$ctx->email = $email;
		WDOB_Engine::flush();
		$d = WDOB_Engine::decide( $ctx );
		if ( ! $d['available'] || ! $d['verify'] || $d['verified'] ) {
			wp_send_json_error( array( 'message' => __( 'This order does not need a code.', '5pixel-cod-for-woocommerce' ) ) );
		}

		// Limits: one code per minute per e-mail, 5 per hour per e-mail, 15 per hour per visitor, 100 per hour for the website.
		if ( get_transient( 'wdob_otp_wait_' . $hash ) ) {
			wp_send_json_error( array( 'message' => __( 'Wait a minute before asking for a new code.', '5pixel-cod-for-woocommerce' ) ) );
		}
		$ip_key  = 'wdob_otp_ip_' . md5( self::visitor_ip() );
		$sent    = (int) get_transient( 'wdob_otp_n_' . $hash );
		$by_ip   = (int) get_transient( $ip_key );
		$by_site = (int) get_transient( 'wdob_otp_site' );
		$limit   = (int) apply_filters( 'wdob_verify_site_limit', 100 );
		if ( $sent >= 5 || $by_ip >= 15 || $by_site >= $limit ) {
			wp_send_json_error( array( 'message' => __( 'Too many codes. Try again later or choose another payment method.', '5pixel-cod-for-woocommerce' ) ) );
		}

		$code   = str_pad( (string) random_int( 0, 999999 ), 6, '0', STR_PAD_LEFT );
		$expiry = max( 5, (int) wdob_opt( 'verify_expiry', 15 ) );
		set_transient(
			'wdob_otp_' . $hash,
			array(
				'code'  => hash_hmac( 'sha256', $code, $hash ),
				'tries' => 0,
			),
			$expiry * MINUTE_IN_SECONDS
		);
		set_transient( 'wdob_otp_wait_' . $hash, 1, MINUTE_IN_SECONDS );
		set_transient( 'wdob_otp_n_' . $hash, $sent + 1, HOUR_IN_SECONDS );
		set_transient( $ip_key, $by_ip + 1, HOUR_IN_SECONDS );
		set_transient( 'wdob_otp_site', $by_site + 1, HOUR_IN_SECONDS );

		if ( ! self::send_mail( $email, $code, $expiry ) ) {
			wp_send_json_error( array( 'message' => __( 'The e-mail could not be sent. Choose another payment method or contact us.', '5pixel-cod-for-woocommerce' ) ) );
		}
		wp_send_json_success( array( 'message' => __( 'We have sent the code to your e-mail. It is valid for a few minutes.', '5pixel-cod-for-woocommerce' ) ) );
	}

	/**
	 * AJAX: check a code.
	 */
	public static function ajax_check() {
		check_ajax_referer( 'wdob-verify', 'nonce' );
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$code  = isset( $_POST['code'] ) ? preg_replace( '/\D+/', '', sanitize_text_field( wp_unslash( $_POST['code'] ) ) ) : '';
		if ( ! is_email( $email ) || '' === $code ) {
			wp_send_json_error( array( 'message' => __( 'Enter the code from the e-mail.', '5pixel-cod-for-woocommerce' ) ) );
		}
		if ( ! self::check( $email, $code ) ) {
			wp_send_json_error( array( 'message' => __( 'The code is not valid or has expired.', '5pixel-cod-for-woocommerce' ) ) );
		}
		wp_send_json_success( array( 'message' => __( 'Your e-mail address is confirmed.', '5pixel-cod-for-woocommerce' ) ) );
	}

	/**
	 * Check a code; on success the e-mail is verified for this session and remembered.
	 *
	 * @param string $email E-mail.
	 * @param string $code  Code.
	 */
	public static function check( $email, $code ) {
		$hash  = wdob_hash( 'email', $email );
		$key   = 'wdob_otp_' . $hash;
		$saved = get_transient( $key );
		if ( ! $hash || ! is_array( $saved ) ) {
			return false;
		}
		if ( $saved['tries'] >= self::MAX_TRIES ) {
			delete_transient( $key );
			return false;
		}
		if ( ! hash_equals( (string) $saved['code'], hash_hmac( 'sha256', (string) $code, $hash ) ) ) {
			++$saved['tries'];
			set_transient( $key, $saved, max( 5, (int) wdob_opt( 'verify_expiry', 15 ) ) * MINUTE_IN_SECONDS );
			return false;
		}
		delete_transient( $key );
		if ( WC()->session ) {
			if ( ! WC()->session->has_session() ) {
				WC()->session->set_customer_session_cookie( true );
			}
			WC()->session->set( 'wdob_verified', $hash );
		}
		$days = (int) wdob_opt( 'verify_remember', 180 );
		if ( $days > 0 ) {
			self::remember( $email, $days );
		}
		WDOB_Engine::flush();
		return true;
	}

	/**
	 * Send the code (WooCommerce e-mail template).
	 *
	 * @param string $email  E-mail.
	 * @param string $code   Code.
	 * @param int    $expiry Minutes.
	 */
	private static function send_mail( $email, $code, $expiry ) {
		/* translators: %s: website name */
		$subject = sprintf( __( 'Your code for cash on delivery – %s', '5pixel-cod-for-woocommerce' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		$heading = __( 'Confirm your e-mail', '5pixel-cod-for-woocommerce' );
		$body    = '<p>' . esc_html__( 'Enter this code at checkout to pay cash on delivery:', '5pixel-cod-for-woocommerce' ) . '</p>';
		$body   .= '<p style="font-size:28px;font-weight:700;letter-spacing:6px;margin:16px 0">' . esc_html( $code ) . '</p>';
		/* translators: %d: minutes */
		$body .= '<p>' . esc_html( sprintf( _n( 'The code is valid for %d minute.', 'The code is valid for %d minutes.', $expiry, '5pixel-cod-for-woocommerce' ), $expiry ) ) . '</p>';
		$body .= '<p>' . esc_html__( 'If you did not ask for it, ignore this e-mail.', '5pixel-cod-for-woocommerce' ) . '</p>';

		$mailer = WC()->mailer();
		$html   = $mailer->wrap_message( $heading, $body );
		$email_obj = new WC_Email();
		$html      = $email_obj->style_inline( $html );
		return (bool) $mailer->send( $email, $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/**
	 * Visitor IP (only for rate limiting, never stored in plain text).
	 */
	private static function visitor_ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}
}
