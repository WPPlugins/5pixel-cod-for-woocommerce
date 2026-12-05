<?php
/**
 * Checkout context: everything the rules look at, read from the cart or from an existing order.
 *
 * Missing data stays null, so a condition can tell "unknown" from "no".
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Context.
 */
class WDOB_Context {

	/** @var string cart|order */
	public $source = 'cart';
	/** @var WC_Order|null */
	public $order = null;
	/** @var string|null */
	public $country = null;
	/** @var string|null */
	public $state = null;
	/** @var string|null */
	public $postcode = null;
	/** @var string|null */
	public $city = null;
	/** @var string|null Street of the delivery address (for the delivery history). */
	public $address = null;
	/** @var string|null */
	public $email = null;
	/** @var string|null */
	public $phone = null;
	/** @var bool */
	public $company = false;
	/** @var bool */
	public $invoice = false;
	/** @var int */
	public $user_id = 0;
	/** @var string[] */
	public $roles = array();
	/** @var array<int,array{product:WC_Product,qty:float,line_total:float,key:string,item:mixed}> */
	public $items = array();
	/** @var float Subtotal after coupons, without tax. */
	public $subtotal = 0.0;
	/** @var float Tax of the products. */
	public $subtotal_tax = 0.0;
	/** @var float */
	public $shipping = 0.0;
	/** @var float */
	public $shipping_tax = 0.0;
	/** @var float Discounts added as negative fees (loyalty rewards…), with tax, positive number. */
	public $discount_fees = 0.0;
	/** @var float Order total without the COD fee. */
	public $total = 0.0;
	/** @var string[] Chosen shipping rates, e.g. flat_rate:3. */
	public $methods = array();
	/** @var int[]|null */
	public $zones = null;
	/** @var string[] */
	public $coupons = array();
	/** @var string */
	public $currency = '';
	/** @var bool */
	public $needs_shipping = true;
	/** @var bool Payment of an existing order (order-pay). */
	public $retry = false;
	/** @var bool|null Billing address differs from the delivery address, null = not filled in yet. */
	public $diff_address = null;

	/**
	 * Context of the current cart and customer.
	 *
	 * @return self|null Null when there is no cart.
	 */
	public static function from_cart() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->customer ) {
			return null;
		}
		$cart     = WC()->cart;
		$customer = WC()->customer;
		$ctx      = new self();

		$ctx->country  = self::value( $customer->get_shipping_country() ) ?? self::value( $customer->get_billing_country() );
		$ctx->state    = self::value( $customer->get_shipping_state() ) ?? self::value( $customer->get_billing_state() );
		$ctx->postcode = self::value( $customer->get_shipping_postcode() ) ?? self::value( $customer->get_billing_postcode() );
		$ctx->city     = self::value( $customer->get_shipping_city() ) ?? self::value( $customer->get_billing_city() );
		$ctx->address  = self::value( $customer->get_shipping_address_1() ) ?? self::value( $customer->get_billing_address_1() );
		$ctx->email    = self::value( $customer->get_billing_email() );
		$ctx->phone    = self::value( $customer->get_billing_phone() ) ?? self::value( $customer->get_shipping_phone() );
		$company       = self::value( $customer->get_billing_company() );

		// Classic checkout: e-mail, phone and extra fields come only with the AJAX refresh.
		$posted = self::posted_checkout_data();
		if ( $posted ) {
			foreach ( array( 'email' => 'billing_email', 'phone' => 'billing_phone' ) as $prop => $field ) {
				if ( ! empty( $posted[ $field ] ) ) {
					$ctx->$prop = sanitize_text_field( $posted[ $field ] );
				}
			}
			if ( ! empty( $posted['billing_company'] ) ) {
				$company = sanitize_text_field( $posted['billing_company'] );
			}
		}
		$ctx->company = null !== $company || self::has_company_id( $posted );
		$ctx->invoice = self::wants_invoice( $posted );

		$billing  = array( $customer->get_billing_address_1(), $customer->get_billing_city(), $customer->get_billing_postcode(), $customer->get_billing_country() );
		$shipping = array( $customer->get_shipping_address_1(), $customer->get_shipping_city(), $customer->get_shipping_postcode(), $customer->get_shipping_country() );
		if ( $posted && isset( $posted['billing_address_1'] ) ) {
			// Classic checkout: the customer object follows the form only after the refresh.
			$billing = array( $posted['billing_address_1'], $posted['billing_city'] ?? '', $posted['billing_postcode'] ?? '', $posted['billing_country'] ?? '' );
			if ( empty( $posted['ship_to_different_address'] ) ) {
				$shipping = $billing;
			} else {
				$shipping = array( $posted['shipping_address_1'] ?? '', $posted['shipping_city'] ?? '', $posted['shipping_postcode'] ?? '', $posted['shipping_country'] ?? '' );
			}
		}
		$ctx->diff_address = self::address_differs( $billing, $shipping );

		$ctx->user_id = get_current_user_id();
		$ctx->roles   = self::roles( $ctx->user_id );

		foreach ( $cart->get_cart() as $key => $item ) {
			if ( empty( $item['data'] ) || ! $item['data'] instanceof WC_Product ) {
				continue;
			}
			$ctx->items[] = array(
				'product'    => $item['data'],
				'qty'        => (float) $item['quantity'],
				'line_total' => (float) ( $item['line_total'] ?? 0 ),
				'key'        => (string) $key,
				'item'       => $item,
			);
		}

		$ctx->subtotal     = (float) $cart->get_cart_contents_total();
		$ctx->subtotal_tax = (float) $cart->get_cart_contents_tax();
		$ctx->shipping     = (float) $cart->get_shipping_total();
		$ctx->shipping_tax = (float) $cart->get_shipping_tax();
		$ctx->total        = $ctx->subtotal + $ctx->subtotal_tax + $ctx->shipping + $ctx->shipping_tax;

		// Other fees (not ours) belong to the total too.
		foreach ( $cart->get_fees() as $fee ) {
			if ( isset( $fee->id ) && WDOB_Fee::FEE_ID === $fee->id ) {
				continue;
			}
			// While the fees are being calculated, WooCommerce has filled in only the amount, not the total yet.
			$gross = ( isset( $fee->total ) && (float) $fee->total ? (float) $fee->total : (float) ( $fee->amount ?? 0 ) ) + (float) ( $fee->tax ?? 0 );
			$ctx->total += $gross;
			if ( $gross < 0 ) {
				$ctx->discount_fees -= $gross;
			}
		}

		$chosen       = WC()->session ? WC()->session->get( 'chosen_shipping_methods', array() ) : array();
		$ctx->methods = array_values( array_filter( array_map( 'strval', (array) $chosen ) ) );

		$ctx->needs_shipping = $cart->needs_shipping();
		$ctx->coupons        = array_map( 'wc_format_coupon_code', $cart->get_applied_coupons() );
		$ctx->currency       = get_woocommerce_currency();

		$packages = $cart->get_shipping_packages();
		if ( $ctx->needs_shipping && is_array( $packages ) && $packages ) {
			$ctx->zones = array();
			foreach ( $packages as $package ) {
				if ( empty( $package['destination']['country'] ) ) {
					continue;
				}
				$zone          = WC_Shipping_Zones::get_zone_matching_package( $package );
				$ctx->zones[] = (int) $zone->get_id();
			}
			$ctx->zones = $ctx->zones ? array_values( array_unique( $ctx->zones ) ) : null;
		}

		return apply_filters( 'wdob_context', $ctx );
	}

	/**
	 * Context of an existing order (order-pay page, the final check after checkout).
	 *
	 * @param WC_Order $order Order.
	 * @return self
	 */
	public static function from_order( WC_Order $order ) {
		$ctx         = new self();
		$ctx->source = 'order';
		$ctx->order  = $order;

		$ctx->country  = self::value( $order->get_shipping_country() ) ?? self::value( $order->get_billing_country() );
		$ctx->state    = self::value( $order->get_shipping_state() ) ?? self::value( $order->get_billing_state() );
		$ctx->postcode = self::value( $order->get_shipping_postcode() ) ?? self::value( $order->get_billing_postcode() );
		$ctx->city     = self::value( $order->get_shipping_city() ) ?? self::value( $order->get_billing_city() );
		$ctx->address  = self::value( $order->get_shipping_address_1() ) ?? self::value( $order->get_billing_address_1() );
		$ctx->email    = self::value( $order->get_billing_email() );
		$ctx->phone    = self::value( $order->get_billing_phone() ) ?? self::value( $order->get_shipping_phone() );

		$meta = array();
		foreach ( array( 'billing_company_wi_id', 'billing_ic', 'billing_ico', 'billing_invoice' ) as $key ) {
			$meta[ $key ] = $order->get_meta( '_' . $key );
		}
		$meta['webexpert/billing_invoice'] = $order->get_meta( '_wc_billing/webexpert/billing_invoice' );
		$ctx->company = null !== self::value( $order->get_billing_company() ) || self::has_company_id( $meta );
		$ctx->invoice = self::wants_invoice( $meta );

		$ctx->diff_address = self::address_differs(
			array( $order->get_billing_address_1(), $order->get_billing_city(), $order->get_billing_postcode(), $order->get_billing_country() ),
			array( $order->get_shipping_address_1(), $order->get_shipping_city(), $order->get_shipping_postcode(), $order->get_shipping_country() )
		);

		$ctx->user_id = (int) $order->get_customer_id();
		$ctx->roles   = self::roles( $ctx->user_id );

		foreach ( $order->get_items() as $item_id => $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$product = $item->get_product();
			if ( ! $product instanceof WC_Product ) {
				continue;
			}
			$ctx->items[] = array(
				'product'    => $product,
				'qty'        => (float) $item->get_quantity(),
				'line_total' => (float) $item->get_total(),
				'key'        => (string) $item_id,
				'item'       => $item,
			);
			$ctx->subtotal     += (float) $item->get_total();
			$ctx->subtotal_tax += (float) $item->get_total_tax();
		}

		$ctx->shipping     = (float) $order->get_shipping_total();
		$ctx->shipping_tax = (float) $order->get_shipping_tax();
		$ctx->total        = (float) $order->get_total() - WDOB_Fee::order_fee_total( $order );
		foreach ( $order->get_fees() as $fee ) {
			if ( (float) $fee->get_total() < 0 ) {
				$ctx->discount_fees -= (float) $fee->get_total() + (float) $fee->get_total_tax();
			}
		}

		foreach ( $order->get_shipping_methods() as $ship ) {
			$ctx->methods[] = $ship->get_method_id() . ':' . $ship->get_instance_id();
		}
		$ctx->needs_shipping = (bool) $order->get_shipping_methods() || $order->needs_shipping_address();
		$ctx->coupons        = array_map( 'wc_format_coupon_code', $order->get_coupon_codes() );
		$ctx->currency       = $order->get_currency();

		if ( $ctx->country ) {
			$zone       = WC_Shipping_Zones::get_zone_matching_package(
				array(
					'destination' => array(
						'country'  => $ctx->country,
						'state'    => (string) $ctx->state,
						'postcode' => (string) $ctx->postcode,
					),
				)
			);
			$ctx->zones = array( (int) $zone->get_id() );
		}

		return apply_filters( 'wdob_context', $ctx );
	}

	/**
	 * Cache key of the context (what the rules depend on).
	 */
	public function hash() {
		$items = array();
		foreach ( $this->items as $line ) {
			$items[] = $line['product']->get_id() . 'x' . $line['qty'];
		}
		return md5(
			wp_json_encode(
				array(
					$this->source,
					$this->order ? $this->order->get_id() : 0,
					$this->country,
					$this->state,
					$this->postcode,
					$this->city,
					$this->email,
					$this->phone,
					$this->company,
					$this->invoice,
					$this->diff_address,
					$this->user_id,
					$items,
					round( $this->total, 4 ),
					$this->methods,
					$this->coupons,
					$this->currency,
				)
			)
		);
	}

	/**
	 * Products of the context.
	 *
	 * @return WC_Product[]
	 */
	public function products() {
		return array_map(
			static function ( $line ) {
				return $line['product'];
			},
			$this->items
		);
	}

	/**
	 * Total weight (store unit). Null when a shippable product has no weight.
	 *
	 * @return float|null
	 */
	public function weight() {
		$weight = 0.0;
		foreach ( $this->items as $line ) {
			$product = $line['product'];
			if ( $product->is_virtual() ) {
				continue;
			}
			$w = $product->get_weight();
			if ( '' === $w || null === $w ) {
				return null;
			}
			$weight += (float) $w * $line['qty'];
		}
		return $weight;
	}

	/**
	 * Weight of the products that have one (store unit), products without weight count as 0.
	 *
	 * @return float
	 */
	public function known_weight() {
		$weight = 0.0;
		foreach ( $this->items as $line ) {
			$product = $line['product'];
			if ( ! $product->is_virtual() && is_numeric( $product->get_weight() ) ) {
				$weight += (float) $product->get_weight() * $line['qty'];
			}
		}
		return $weight;
	}

	/**
	 * Total quantity.
	 */
	public function quantity() {
		return array_sum( wp_list_pluck( $this->items, 'qty' ) );
	}

	/**
	 * Non-empty string or null.
	 *
	 * @param mixed $value Value.
	 * @return string|null
	 */
	private static function value( $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		return '' === $value ? null : $value;
	}

	/**
	 * Does the billing address differ from the delivery address?
	 *
	 * @param array $billing  Street, city, postcode, country.
	 * @param array $shipping Street, city, postcode, country.
	 * @return bool|null Null while the billing street is empty.
	 */
	private static function address_differs( array $billing, array $shipping ) {
		$fold = static function ( array $parts ) {
			$parts = array_map(
				static function ( $part ) {
					return is_scalar( $part ) ? preg_replace( '/[^a-z0-9]/', '', strtolower( remove_accents( (string) $part ) ) ) : '';
				},
				$parts
			);
			return $parts;
		};
		$billing  = $fold( $billing );
		$shipping = $fold( $shipping );
		if ( '' === $billing[0] ) {
			return null;
		}
		if ( '' === $shipping[0] ) {
			return false;
		}
		return $billing !== $shipping;
	}

	/**
	 * Roles of a user ('guest' for visitors).
	 *
	 * @param int $user_id User.
	 * @return string[]
	 */
	private static function roles( $user_id ) {
		if ( ! $user_id ) {
			return array( 'guest' );
		}
		$user = get_userdata( $user_id );
		return $user ? array_values( (array) $user->roles ) : array();
	}

	/**
	 * Checkout fields sent with the classic checkout refresh (update_order_review → post_data).
	 *
	 * @return array
	 */
	private static function posted_checkout_data() {
		// Only requests of the WooCommerce checkout: order review refresh or order submit.
		$review = isset( $_POST['security'] ) ? sanitize_text_field( wp_unslash( $_POST['security'] ) ) : '';
		$submit = isset( $_POST['woocommerce-process-checkout-nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['woocommerce-process-checkout-nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $review, 'update-order-review' ) && ! wp_verify_nonce( $submit, 'woocommerce-process_checkout' ) ) {
			return array();
		}
		if ( isset( $_POST['post_data'] ) && is_string( $_POST['post_data'] ) ) {
			$data = array();
			parse_str( wp_unslash( $_POST['post_data'] ), $data ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is sanitised below.
			return is_array( $data ) ? map_deep( $data, 'sanitize_text_field' ) : array();
		}
		if ( isset( $_POST['billing_email'] ) || isset( $_POST['billing_phone'] ) ) {
			return map_deep( wp_unslash( $_POST ), 'sanitize_text_field' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised by map_deep().
		}
		return array();
	}

	/**
	 * Company ID entered (SuperFaktúra, Woo eFakturácia and similar fields).
	 *
	 * @param array $data Fields.
	 */
	private static function has_company_id( $data ) {
		foreach ( array( 'billing_company_wi_id', 'billing_ic', 'billing_ico' ) as $key ) {
			if ( ! empty( $data[ $key ] ) && is_scalar( $data[ $key ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Customer asked for an invoice (billing_invoice checkbox in the classic or the block checkout).
	 *
	 * @param array $data Fields.
	 */
	private static function wants_invoice( $data ) {
		foreach ( array( 'billing_invoice', 'webexpert/billing_invoice' ) as $key ) {
			if ( ! empty( $data[ $key ] ) && is_scalar( $data[ $key ] ) && ! in_array( (string) $data[ $key ], array( '0', 'no', 'false' ), true ) ) {
				return true;
			}
		}
		if ( function_exists( 'WC' ) && WC()->customer ) {
			$value = WC()->customer->get_meta( '_wc_billing/webexpert/billing_invoice' );
			if ( $value && ! in_array( (string) $value, array( '0', 'no', 'false' ), true ) ) {
				return true;
			}
		}
		return false;
	}
}
