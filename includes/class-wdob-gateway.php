<?php
/**
 * Cash on delivery in the classic checkout and on the order-pay page:
 * availability, fee in the title, reason, final validation.
 *
 * The plugin extends the core WooCommerce gateway `cod`, it does not add a new one.
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Gateway.
 */
class WDOB_Gateway {

	/**
	 * Last decision of this request (for the notice under payment methods).
	 *
	 * @var array|null
	 */
	public static $last = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_available_payment_gateways', array( __CLASS__, 'filter_gateways' ), 100 );
		add_filter( 'woocommerce_gateway_title', array( __CLASS__, 'gateway_title' ), 20, 2 );
		add_action( 'woocommerce_review_order_before_payment', array( __CLASS__, 'unavailable_notice' ) );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate_checkout' ), 20, 2 );
		add_action( 'woocommerce_before_pay_action', array( __CLASS__, 'validate_pay_action' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Is the core COD gateway enabled and available on its own terms?
	 */
	public static function cod_enabled() {
		$gateways = WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
		return isset( $gateways['cod'] ) && 'yes' === $gateways['cod']->enabled && $gateways['cod']->is_available();
	}

	/**
	 * Is the core COD gateway switched on (regardless of the current cart)?
	 */
	public static function cod_enabled_global() {
		$gateways = WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
		return isset( $gateways['cod'] ) && 'yes' === $gateways['cod']->enabled;
	}

	/**
	 * Context of the current checkout (cart or the order being paid).
	 *
	 * @return WDOB_Context|null
	 */
	public static function current_context() {
		$order = self::pay_order();
		if ( $order ) {
			$ctx        = WDOB_Context::from_order( $order );
			$ctx->retry = true;
			return $ctx;
		}
		return WDOB_Context::from_cart();
	}

	/**
	 * Order paid on the order-pay page, if any.
	 *
	 * @return WC_Order|null
	 */
	public static function pay_order() {
		global $wp;
		if ( ! function_exists( 'is_wc_endpoint_url' ) || ! is_wc_endpoint_url( 'order-pay' ) || empty( $wp->query_vars['order-pay'] ) ) {
			return null;
		}
		$order = wc_get_order( absint( $wp->query_vars['order-pay'] ) );
		return $order instanceof WC_Order ? $order : null;
	}

	/**
	 * Remove cash on delivery when a rule says so.
	 *
	 * @param array $gateways Available gateways.
	 * @return array
	 */
	public static function filter_gateways( $gateways ) {
		if ( ! isset( $gateways['cod'] ) || ( is_admin() && ! wp_doing_ajax() ) ) {
			return $gateways;
		}
		$ctx = self::current_context();
		if ( ! $ctx ) {
			return $gateways;
		}
		$d          = WDOB_Engine::decide( $ctx );
		self::$last = $d;
		WDOB_Log::maybe( $ctx, $d );
		if ( ! $d['available'] ) {
			unset( $gateways['cod'] );
		}
		return $gateways;
	}

	/**
	 * Show the fee next to the gateway name in the classic checkout.
	 *
	 * Never while the order is being created, so the order keeps the clean title.
	 *
	 * @param string $title Title.
	 * @param string $id    Gateway ID.
	 */
	public static function gateway_title( $title, $id ) {
		if ( 'cod' !== $id || ! wdob_opt( 'show_fee_title', 1 ) || ! wdob_opt( 'enabled', 1 ) || is_admin() && ! wp_doing_ajax() ) {
			return $title;
		}
		if ( did_action( 'woocommerce_checkout_process' ) || did_action( 'woocommerce_before_pay_action' ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $title;
		}
		$in_review = wp_doing_ajax() && did_action( 'woocommerce_checkout_update_order_review' );
		if ( ! $in_review && ! ( function_exists( 'is_checkout' ) && is_checkout() && ! is_wc_endpoint_url( 'order-received' ) ) ) {
			return $title;
		}
		$ctx = self::current_context();
		if ( ! $ctx || 'order' === $ctx->source ) {
			return $title;
		}
		$d = WDOB_Engine::decide( $ctx );
		if ( ! $d['fee'] || $d['fee']['gross'] <= 0 || WDOB_Compat::prices_hidden() ) {
			return $title;
		}
		$shown = 'incl' === get_option( 'woocommerce_tax_display_cart' ) ? $d['fee']['gross'] : $d['fee']['amount'];
		/* translators: 1: payment method name, 2: fee amount */
		return sprintf( __( '%1$s (+%2$s)', '5pixel-cod-for-woocommerce' ), $title, wp_strip_all_tags( wc_price( $shown ) ) );
	}

	/**
	 * Why cash on delivery is missing (option "Show the reason").
	 */
	public static function unavailable_notice() {
		if ( 'notice' !== wdob_opt( 'hide_mode', 'hide' ) ) {
			return;
		}
		$d = self::$last;
		if ( null === $d ) {
			$ctx = self::current_context();
			$d   = $ctx ? WDOB_Engine::decide( $ctx ) : null;
		}
		if ( ! $d || $d['available'] || '' === $d['message'] || ! self::cod_enabled() ) {
			return;
		}
		echo '<div class="woocommerce-info wdob-notice" role="status">' . esc_html( $d['message'] ) . '</div>';
	}

	/**
	 * Final check of the classic checkout.
	 *
	 * @param array    $data   Posted data.
	 * @param WP_Error $errors Errors.
	 */
	public static function validate_checkout( $data, $errors ) {
		if ( empty( $data['payment_method'] ) || 'cod' !== $data['payment_method'] ) {
			return;
		}
		$ctx = WDOB_Context::from_cart();
		if ( ! $ctx ) {
			return;
		}
		if ( ! empty( $data['billing_email'] ) ) {
			$ctx->email = sanitize_email( $data['billing_email'] );
		}
		if ( ! empty( $data['billing_phone'] ) ) {
			$ctx->phone = sanitize_text_field( $data['billing_phone'] );
		}
		WDOB_Engine::flush();
		$d = WDOB_Engine::decide( $ctx );
		WDOB_Log::maybe( $ctx, $d, 0, true );
		WDOB_Notify::attempt( $ctx, $d );
		$error = self::decision_error( $d );
		if ( $error ) {
			$errors->add( 'wdob', $error );
		}
	}

	/**
	 * Final check on the order-pay page.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function validate_pay_action( $order ) {
		$nonce = isset( $_POST['woocommerce-pay-nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['woocommerce-pay-nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'woocommerce-pay' ) ) {
			return;
		}
		$method = isset( $_POST['payment_method'] ) ? sanitize_key( wp_unslash( $_POST['payment_method'] ) ) : '';
		if ( 'cod' !== $method || ! $order instanceof WC_Order ) {
			return;
		}
		$ctx        = WDOB_Context::from_order( $order );
		$ctx->retry = true;
		$d          = WDOB_Engine::decide( $ctx );
		WDOB_Log::maybe( $ctx, $d, $order->get_id(), true );
		WDOB_Notify::attempt( $ctx, $d, $order->get_id() );
		$error = self::decision_error( $d );
		if ( $error ) {
			wc_add_notice( $error, 'error' );
		}
	}

	/**
	 * Error message of a decision that blocks the order, '' when it may continue.
	 *
	 * @param array $d Decision.
	 */
	public static function decision_error( array $d ) {
		if ( ! $d['available'] ) {
			return $d['message'];
		}
		if ( $d['verify'] ) {
			return __( 'To pay cash on delivery, confirm your e-mail address with the code we send you.', '5pixel-cod-for-woocommerce' );
		}
		return '';
	}

	/**
	 * Classic checkout script (refresh on payment change, e-mail verification).
	 */
	public static function enqueue() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url( 'order-received' ) || ! wdob_opt( 'enabled', 1 ) ) {
			return;
		}
		wp_enqueue_style( 'wdob-front', WDOB_URL . 'assets/css/front.css', array(), wdob_asset_ver( 'assets/css/front.css' ) );
		wp_enqueue_script( 'wdob-checkout', WDOB_URL . 'assets/js/checkout.js', array( 'jquery' ), wdob_asset_ver( 'assets/js/checkout.js' ), true );
		wp_localize_script(
			'wdob-checkout',
			'wdobCheckout',
			array(
				'ajax'        => WC_AJAX::get_endpoint( '%%endpoint%%' ),
				'nonce'       => wp_create_nonce( 'wdob-verify' ),
				'watchFields' => (bool) ( wdob_opt( 'block_emails' ) || wdob_opt( 'block_phones' ) || wdob_opt( 'history_on' ) || wdob_opt( 'verify_on' ) || self::rules_use( array( 'email', 'phone', 'company', 'invoice', 'refused_count', 'delivered_count', 'customer_orders', 'customer_spent', 'open_cod', 'diff_address' ) ) ),
				'i18n'        => array(
					'sending'  => __( 'Sending…', '5pixel-cod-for-woocommerce' ),
					'sent'     => __( 'We have sent the code to your e-mail. It is valid for a few minutes.', '5pixel-cod-for-woocommerce' ),
					'checking' => __( 'Checking…', '5pixel-cod-for-woocommerce' ),
					'error'    => __( 'Something went wrong. Please try again.', '5pixel-cod-for-woocommerce' ),
					'noEmail'  => __( 'Fill in your e-mail address first.', '5pixel-cod-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * Do any active rules use one of these condition types?
	 *
	 * @param string[] $types Condition types.
	 */
	public static function rules_use( array $types ) {
		foreach ( array( 'restrict_rules', 'fee_rules', 'verify_rules' ) as $key ) {
			foreach ( (array) wdob_opt( $key, array() ) as $rule ) {
				if ( empty( $rule['on'] ) ) {
					continue;
				}
				foreach ( (array) $rule['conds'] as $cond ) {
					if ( in_array( $cond['type'], $types, true ) ) {
						return true;
					}
				}
			}
		}
		return false;
	}
}
