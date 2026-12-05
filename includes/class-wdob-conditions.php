<?php
/**
 * Rule conditions: definitions (for the admin editor), sanitising and evaluation.
 *
 * A condition is { type, op, values[], text, min, max, base }. All conditions of a rule
 * must match. A condition whose data is unknown (e.g. no postcode yet) never matches.
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Conditions.
 */
class WDOB_Conditions {

	/**
	 * Request cache of category children.
	 *
	 * @var array
	 */
	private static $children = array();

	/**
	 * Operator labels.
	 *
	 * @return array<string,string>
	 */
	public static function operators() {
		return array(
			'in'         => __( 'is one of', '5pixel-cod-for-woocommerce' ),
			'not_in'     => __( 'is not one of', '5pixel-cod-for-woocommerce' ),
			'is'         => __( 'is', '5pixel-cod-for-woocommerce' ),
			'any'        => __( 'at least one cart item', '5pixel-cod-for-woocommerce' ),
			'all'        => __( 'every cart item', '5pixel-cod-for-woocommerce' ),
			'none'       => __( 'no cart item', '5pixel-cod-for-woocommerce' ),
			'not_all'    => __( 'not every cart item', '5pixel-cod-for-woocommerce' ),
			'between'    => __( 'is between', '5pixel-cod-for-woocommerce' ),
			'not_between'=> __( 'is not between', '5pixel-cod-for-woocommerce' ),
			'any_within' => __( 'at least one item is between', '5pixel-cod-for-woocommerce' ),
			'all_within' => __( 'every item is between', '5pixel-cod-for-woocommerce' ),
		);
	}

	/**
	 * Condition types.
	 *
	 * input: select (values from `source`), multi text lines (`lines`), `choice`, `range`, `time`, `date`, `products`, `users`.
	 *
	 * @return array<string,array>
	 */
	public static function types() {
		$dest  = __( 'Delivery address', '5pixel-cod-for-woocommerce' );
		$ship  = __( 'Shipping', '5pixel-cod-for-woocommerce' );
		$cust  = __( 'Customer', '5pixel-cod-for-woocommerce' );
		$prod  = __( 'Products', '5pixel-cod-for-woocommerce' );
		$cart  = __( 'Cart', '5pixel-cod-for-woocommerce' );
		$other = __( 'Other', '5pixel-cod-for-woocommerce' );
		$hist  = __( 'Delivery history', '5pixel-cod-for-woocommerce' );
		$in    = array( 'in', 'not_in' );
		$lines = array( 'any', 'all', 'none', 'not_all' );
		$yesno = array(
			'yes' => __( 'yes', '5pixel-cod-for-woocommerce' ),
			'no'  => __( 'no', '5pixel-cod-for-woocommerce' ),
		);

		$types = array(
			'country'         => array( 'group' => $dest, 'label' => __( 'Country', '5pixel-cod-for-woocommerce' ), 'ops' => $in, 'input' => 'select', 'source' => 'countries' ),
			'state'           => array( 'group' => $dest, 'label' => __( 'State / region', '5pixel-cod-for-woocommerce' ), 'ops' => $in, 'input' => 'select', 'source' => 'states' ),
			'postcode'        => array( 'group' => $dest, 'label' => __( 'Postcode', '5pixel-cod-for-woocommerce' ), 'ops' => $in, 'input' => 'lines', 'help' => __( 'One per line. Ranges with three dots (81101...83199), wildcard * (9*). Spaces are ignored.', '5pixel-cod-for-woocommerce' ) ),
			'city'            => array( 'group' => $dest, 'label' => __( 'City', '5pixel-cod-for-woocommerce' ), 'ops' => $in, 'input' => 'lines', 'help' => __( 'One per line. Letter case and accents are ignored.', '5pixel-cod-for-woocommerce' ) ),
			'diff_address'    => array( 'group' => $dest, 'label' => __( 'Different billing address', '5pixel-cod-for-woocommerce' ), 'ops' => array( 'is' ), 'input' => 'choice', 'choices' => $yesno, 'help' => __( 'The billing address differs from the delivery address (street, city, postcode or country).', '5pixel-cod-for-woocommerce' ) ),
			'shipping_method' => array( 'group' => $ship, 'label' => __( 'Shipping method', '5pixel-cod-for-woocommerce' ), 'ops' => $in, 'input' => 'select', 'source' => 'methods' ),
			'shipping_zone'   => array( 'group' => $ship, 'label' => __( 'Shipping zone', '5pixel-cod-for-woocommerce' ), 'ops' => $in, 'input' => 'select', 'source' => 'zones' ),
			'customer_type'   => array(
				'group'   => $cust,
				'label'   => __( 'Customer type', '5pixel-cod-for-woocommerce' ),
				'ops'     => array( 'is' ),
				'input'   => 'choice',
				'choices' => array(
					'guest'     => __( 'guest', '5pixel-cod-for-woocommerce' ),
					'logged_in' => __( 'logged in', '5pixel-cod-for-woocommerce' ),
				),
			),
			'role'            => array( 'group' => $cust, 'label' => __( 'User role', '5pixel-cod-for-woocommerce' ), 'ops' => $in, 'input' => 'select', 'source' => 'roles' ),
			'account'         => array( 'group' => $cust, 'label' => __( 'Customer account', '5pixel-cod-for-woocommerce' ), 'ops' => $in, 'input' => 'users' ),
			'email'           => array( 'group' => $cust, 'label' => __( 'E-mail', '5pixel-cod-for-woocommerce' ), 'ops' => $in, 'input' => 'lines', 'help' => __( 'One per line. Use *@domain.com for a whole domain.', '5pixel-cod-for-woocommerce' ) ),
			'phone'           => array( 'group' => $cust, 'label' => __( 'Phone', '5pixel-cod-for-woocommerce' ), 'ops' => $in, 'input' => 'lines', 'help' => __( 'One per line. The last 9 digits are compared, so +421 905 123 456 and 0905 123 456 match.', '5pixel-cod-for-woocommerce' ) ),
			'company'         => array( 'group' => $cust, 'label' => __( 'Company purchase', '5pixel-cod-for-woocommerce' ), 'ops' => array( 'is' ), 'input' => 'choice', 'choices' => $yesno, 'help' => __( 'Company name or company ID is filled in.', '5pixel-cod-for-woocommerce' ) ),
			'invoice'         => array( 'group' => $cust, 'label' => __( 'Invoice requested', '5pixel-cod-for-woocommerce' ), 'ops' => array( 'is' ), 'input' => 'choice', 'choices' => $yesno ),
			'customer_orders' => array( 'group' => $cust, 'label' => __( 'Previous orders of the customer', '5pixel-cod-for-woocommerce' ), 'ops' => array( 'between', 'not_between' ), 'input' => 'range', 'help' => __( 'Paid orders (processing, completed) of the customer account, or of the e-mail for guests. Example: 0 to 0 = first purchase.', '5pixel-cod-for-woocommerce' ) ),
			'open_cod'        => array( 'group' => $cust, 'label' => __( 'Customer\'s open COD orders', '5pixel-cod-for-woocommerce' ), 'ops' => array( 'between', 'not_between' ), 'input' => 'range', 'help' => __( 'Cash on delivery orders not finished yet (pending payment, on hold, processing). Example: from 2 = the customer already waits for two parcels.', '5pixel-cod-for-woocommerce' ) ),
			'customer_spent'  => array( 'group' => $cust, 'label' => __( 'Total spent by the customer', '5pixel-cod-for-woocommerce' ), 'ops' => array( 'between', 'not_between' ), 'input' => 'range', 'help' => __( 'Sum of paid orders minus refunds, in the store currency.', '5pixel-cod-for-woocommerce' ) ),
			'product'         => array( 'group' => $prod, 'label' => __( 'Product', '5pixel-cod-for-woocommerce' ), 'ops' => $lines, 'input' => 'products', 'help' => __( 'A parent product includes all its variations.', '5pixel-cod-for-woocommerce' ) ),
			'category'        => array( 'group' => $prod, 'label' => __( 'Product category', '5pixel-cod-for-woocommerce' ), 'ops' => $lines, 'input' => 'select', 'source' => 'categories', 'help' => __( 'Subcategories are included.', '5pixel-cod-for-woocommerce' ) ),
			'tag'             => array( 'group' => $prod, 'label' => __( 'Product tag', '5pixel-cod-for-woocommerce' ), 'ops' => $lines, 'input' => 'select', 'source' => 'tags' ),
			'shipping_class'  => array( 'group' => $prod, 'label' => __( 'Shipping class', '5pixel-cod-for-woocommerce' ), 'ops' => $lines, 'input' => 'select', 'source' => 'classes' ),
			'sku'             => array( 'group' => $prod, 'label' => __( 'SKU', '5pixel-cod-for-woocommerce' ), 'ops' => $lines, 'input' => 'lines', 'help' => __( 'One per line. A variation matches its own or its parent SKU.', '5pixel-cod-for-woocommerce' ) ),
			'product_type'    => array(
				'group'   => $prod,
				'label'   => __( 'Product kind', '5pixel-cod-for-woocommerce' ),
				'ops'     => $lines,
				'input'   => 'select',
				'choices' => array(
					'virtual'      => __( 'Virtual', '5pixel-cod-for-woocommerce' ),
					'downloadable' => __( 'Downloadable', '5pixel-cod-for-woocommerce' ),
					'subscription' => __( 'Subscription', '5pixel-cod-for-woocommerce' ),
					'booking'      => __( 'Booking (LatePoint and others)', '5pixel-cod-for-woocommerce' ),
					'voucher'      => __( 'Gift voucher', '5pixel-cod-for-woocommerce' ),
					'backorder'    => __( 'On backorder', '5pixel-cod-for-woocommerce' ),
					'on_sale'      => __( 'On sale', '5pixel-cod-for-woocommerce' ),
				),
			),
			'cart_amount'     => array(
				'group' => $cart,
				'label' => __( 'Cart amount', '5pixel-cod-for-woocommerce' ),
				'ops'   => array( 'between', 'not_between' ),
				'input' => 'range',
				'bases' => array(
					'subtotal'              => __( 'products after discounts, without tax', '5pixel-cod-for-woocommerce' ),
					'subtotal_tax'          => __( 'products with tax', '5pixel-cod-for-woocommerce' ),
					'subtotal_shipping'     => __( 'products and shipping, without tax', '5pixel-cod-for-woocommerce' ),
					'subtotal_tax_shipping' => __( 'products and shipping with tax', '5pixel-cod-for-woocommerce' ),
				),
				'help'  => __( 'Amounts in the store currency, other currencies are converted. Empty field = no limit, both limits are inclusive.', '5pixel-cod-for-woocommerce' ),
			),
			'cart_qty'        => array( 'group' => $cart, 'label' => __( 'Number of items', '5pixel-cod-for-woocommerce' ), 'ops' => array( 'between', 'not_between' ), 'input' => 'range' ),
			'cart_weight'     => array( 'group' => $cart, 'label' => __( 'Total weight', '5pixel-cod-for-woocommerce' ), 'ops' => array( 'between', 'not_between' ), 'input' => 'range', 'unit' => get_option( 'woocommerce_weight_unit' ) ),
			'item_weight'     => array( 'group' => $cart, 'label' => __( 'Weight of one product', '5pixel-cod-for-woocommerce' ), 'ops' => array( 'any_within', 'all_within' ), 'input' => 'range', 'unit' => get_option( 'woocommerce_weight_unit' ) ),
			'item_stock'      => array( 'group' => $cart, 'label' => __( 'Stock quantity of a product', '5pixel-cod-for-woocommerce' ), 'ops' => array( 'any_within', 'all_within' ), 'input' => 'range', 'help' => __( 'Only products with stock management.', '5pixel-cod-for-woocommerce' ) ),
			'coupon'          => array( 'group' => $cart, 'label' => __( 'Coupon', '5pixel-cod-for-woocommerce' ), 'ops' => array( 'any', 'all', 'none' ), 'input' => 'lines', 'help' => __( 'One code per line, * = any coupon. "At least one" = one of the codes is applied, "every" = all of them are applied.', '5pixel-cod-for-woocommerce' ) ),
			'currency'        => array( 'group' => $other, 'label' => __( 'Currency', '5pixel-cod-for-woocommerce' ), 'ops' => $in, 'input' => 'select', 'source' => 'currencies' ),
			'weekday'         => array(
				'group'   => $other,
				'label'   => __( 'Day of the week', '5pixel-cod-for-woocommerce' ),
				'ops'     => $in,
				'input'   => 'select',
				'choices' => array(
					'1' => __( 'Monday', '5pixel-cod-for-woocommerce' ),
					'2' => __( 'Tuesday', '5pixel-cod-for-woocommerce' ),
					'3' => __( 'Wednesday', '5pixel-cod-for-woocommerce' ),
					'4' => __( 'Thursday', '5pixel-cod-for-woocommerce' ),
					'5' => __( 'Friday', '5pixel-cod-for-woocommerce' ),
					'6' => __( 'Saturday', '5pixel-cod-for-woocommerce' ),
					'7' => __( 'Sunday', '5pixel-cod-for-woocommerce' ),
				),
			),
			'date'            => array( 'group' => $other, 'label' => __( 'Date', '5pixel-cod-for-woocommerce' ), 'ops' => array( 'between', 'not_between' ), 'input' => 'date', 'help' => __( 'Website time zone, both days are included. Empty field = no limit.', '5pixel-cod-for-woocommerce' ) ),
			'time'            => array( 'group' => $other, 'label' => __( 'Time of day', '5pixel-cod-for-woocommerce' ), 'ops' => array( 'between', 'not_between' ), 'input' => 'time', 'help' => __( 'Website time zone, e.g. 22:00 to 06:00.', '5pixel-cod-for-woocommerce' ) ),
			'retry'           => array( 'group' => $other, 'label' => __( 'Payment of an existing order', '5pixel-cod-for-woocommerce' ), 'ops' => array( 'is' ), 'input' => 'choice', 'choices' => $yesno, 'help' => __( 'The customer pays an order again, e.g. after a failed card payment.', '5pixel-cod-for-woocommerce' ) ),
			'refused_count'   => array( 'group' => $hist, 'label' => __( 'Uncollected parcels', '5pixel-cod-for-woocommerce' ), 'ops' => array( 'between', 'not_between' ), 'input' => 'range', 'help' => __( 'Number of uncollected cash on delivery orders of this e-mail or phone in your store.', '5pixel-cod-for-woocommerce' ) ),
			'delivered_count' => array( 'group' => $hist, 'label' => __( 'Collected parcels', '5pixel-cod-for-woocommerce' ), 'ops' => array( 'between', 'not_between' ), 'input' => 'range' ),
		);

		if ( WDOB_Compat::languages() ) {
			$types['language'] = array( 'group' => $other, 'label' => __( 'Language', '5pixel-cod-for-woocommerce' ), 'ops' => $in, 'input' => 'select', 'source' => 'languages' );
		}
		if ( WDOB_Compat::brand_taxonomy() ) {
			$types['brand'] = array( 'group' => $prod, 'label' => __( 'Product brand', '5pixel-cod-for-woocommerce' ), 'ops' => $lines, 'input' => 'select', 'source' => 'brands', 'help' => __( 'Sub-brands are included.', '5pixel-cod-for-woocommerce' ) );
		}
		if ( WDOB_Compat::has_vendors() ) {
			$types['vendor'] = array( 'group' => $prod, 'label' => __( 'Vendor (Dokan, WCFM)', '5pixel-cod-for-woocommerce' ), 'ops' => $lines, 'input' => 'users' );
		}
		if ( WDOB_Compat::wvo_groups() ) {
			$types['wvo_group'] = array( 'group' => $cust, 'label' => __( 'Wholesale group (Woo Veľkoobchod)', '5pixel-cod-for-woocommerce' ), 'ops' => $in, 'input' => 'select', 'source' => 'wvo_groups' );
		}

		return apply_filters( 'wdob_condition_types', $types );
	}

	/**
	 * Sanitise a list of conditions.
	 *
	 * @param mixed $conds Raw list.
	 * @return array
	 */
	public static function sanitize_list( $conds ) {
		if ( ! is_array( $conds ) ) {
			return array();
		}
		$types = self::types();
		$out   = array();
		foreach ( array_slice( array_values( $conds ), 0, 30 ) as $cond ) {
			if ( ! is_array( $cond ) || empty( $cond['type'] ) ) {
				continue;
			}
			$type = sanitize_key( $cond['type'] );
			if ( ! isset( $types[ $type ] ) ) {
				// Keep conditions of a plugin that is inactive right now (e.g. vendor), unchanged in shape.
				if ( ! in_array( $type, array( 'language', 'vendor', 'wvo_group', 'brand' ), true ) ) {
					continue;
				}
				$def = array( 'ops' => array( 'in', 'not_in', 'any', 'all', 'none', 'not_all' ) );
			} else {
				$def = $types[ $type ];
			}
			$op    = isset( $cond['op'] ) ? sanitize_key( $cond['op'] ) : '';
			$clean = array(
				'type'   => $type,
				'op'     => in_array( $op, $def['ops'], true ) ? $op : $def['ops'][0],
				'values' => array(),
				'text'   => '',
				'min'    => '',
				'max'    => '',
				'base'   => '',
			);
			if ( ! empty( $cond['values'] ) ) {
				$clean['values'] = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', array_map( 'strval', (array) $cond['values'] ) ), 'strlen' ) ) );
			}
			if ( isset( $cond['text'] ) ) {
				$clean['text'] = implode( "\n", array_map( 'sanitize_text_field', wdob_lines( (string) $cond['text'] ) ) );
			}
			if ( isset( $def['input'] ) && 'date' === $def['input'] ) {
				foreach ( array( 'min', 'max' ) as $k ) {
					$clean[ $k ] = isset( $cond[ $k ] ) && preg_match( '/^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', (string) $cond[ $k ] ) ? (string) $cond[ $k ] : '';
				}
			} elseif ( isset( $def['input'] ) && 'time' === $def['input'] ) {
				foreach ( array( 'min', 'max' ) as $k ) {
					$clean[ $k ] = isset( $cond[ $k ] ) && preg_match( '/^([01]?\d|2[0-3]):[0-5]\d$/', (string) $cond[ $k ] ) ? (string) $cond[ $k ] : '';
				}
			} else {
				$clean['min'] = wdob_number( $cond['min'] ?? '' );
				$clean['max'] = wdob_number( $cond['max'] ?? '' );
			}
			if ( isset( $def['bases'] ) ) {
				$clean['base'] = isset( $cond['base'] ) && isset( $def['bases'][ $cond['base'] ] ) ? $cond['base'] : 'subtotal';
			}
			$out[] = $clean;
		}
		return $out;
	}

	/**
	 * Do all conditions match? An empty list always matches.
	 *
	 * @param array        $conds Conditions.
	 * @param WDOB_Context $ctx   Context.
	 */
	public static function match_all( array $conds, WDOB_Context $ctx ) {
		foreach ( $conds as $cond ) {
			if ( ! self::match( $cond, $ctx ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Evaluate one condition.
	 *
	 * @param array        $c   Condition.
	 * @param WDOB_Context $ctx Context.
	 */
	public static function match( array $c, WDOB_Context $ctx ) {
		$op     = $c['op'] ?? 'in';
		$values = (array) ( $c['values'] ?? array() );
		$lines  = wdob_lines( $c['text'] ?? '' );
		$result = null;

		switch ( $c['type'] ) {
			case 'country':
				$result = null === $ctx->country ? null : self::in( $op, in_array( $ctx->country, $values, true ) );
				break;

			case 'state':
				$result = ( null === $ctx->country || null === $ctx->state ) ? null : self::in( $op, in_array( $ctx->country . ':' . $ctx->state, $values, true ) );
				break;

			case 'postcode':
				$result = null === $ctx->postcode ? null : self::in( $op, self::postcode_matches( $ctx->postcode, $lines ) );
				break;

			case 'city':
				if ( null !== $ctx->city ) {
					$city   = self::fold( $ctx->city );
					$result = self::in( $op, in_array( $city, array_map( array( __CLASS__, 'fold' ), $lines ), true ) );
				}
				break;

			case 'diff_address':
				if ( null !== $ctx->diff_address ) {
					$result = ( 'yes' === ( $values[0] ?? 'yes' ) ) === $ctx->diff_address;
				}
				break;

			case 'shipping_method':
				if ( $ctx->methods ) {
					$hit = false;
					foreach ( $ctx->methods as $rate ) {
						$type = strtok( $rate, ':' );
						if ( in_array( $rate, $values, true ) || in_array( 'type:' . $type, $values, true ) ) {
							$hit = true;
							break;
						}
					}
					$result = self::in( $op, $hit );
				}
				break;

			case 'shipping_zone':
				if ( null !== $ctx->zones ) {
					$result = self::in( $op, (bool) array_intersect( array_map( 'strval', $ctx->zones ), $values ) );
				}
				break;

			case 'customer_type':
				$want   = $values[0] ?? 'guest';
				$result = 'guest' === $want ? ! $ctx->user_id : (bool) $ctx->user_id;
				break;

			case 'role':
				$result = self::in( $op, (bool) array_intersect( $ctx->roles, $values ) );
				break;

			case 'account':
				$result = self::in( $op, $ctx->user_id && in_array( (string) $ctx->user_id, $values, true ) );
				break;

			case 'email':
				if ( null !== $ctx->email ) {
					$email = wdob_normalize_email( $ctx->email );
					$hit   = false;
					foreach ( $lines as $line ) {
						$line = wdob_normalize_email( $line );
						if ( $line === $email || ( 0 === strpos( $line, '*@' ) && substr( $email, -strlen( $line ) + 1 ) === substr( $line, 1 ) ) ) {
							$hit = true;
							break;
						}
					}
					$result = self::in( $op, $hit );
				}
				break;

			case 'phone':
				if ( null !== $ctx->phone ) {
					$phone  = wdob_normalize_phone( $ctx->phone );
					$result = self::in( $op, '' !== $phone && in_array( $phone, array_map( 'wdob_normalize_phone', $lines ), true ) );
				}
				break;

			case 'company':
				$result = ( 'yes' === ( $values[0] ?? 'yes' ) ) === $ctx->company;
				break;

			case 'invoice':
				$result = ( 'yes' === ( $values[0] ?? 'yes' ) ) === $ctx->invoice;
				break;

			case 'product':
				$result = self::lines_match(
					$op,
					$ctx,
					static function ( $line ) use ( $values ) {
						$p = $line['product'];
						return in_array( (string) $p->get_id(), $values, true ) || ( $p->get_parent_id() && in_array( (string) $p->get_parent_id(), $values, true ) );
					}
				);
				break;

			case 'category':
			case 'tag':
			case 'brand':
				if ( 'brand' === $c['type'] ) {
					$tax = WDOB_Compat::brand_taxonomy();
					if ( '' === $tax ) {
						break;
					}
				} else {
					$tax = 'category' === $c['type'] ? 'product_cat' : 'product_tag';
				}
				$ids    = is_taxonomy_hierarchical( $tax ) ? self::with_children( $values, $tax ) : array_map( 'intval', $values );
				$result = self::lines_match(
					$op,
					$ctx,
					static function ( $line ) use ( $tax, $ids ) {
						$p   = $line['product'];
						$pid = $p->get_parent_id() ? $p->get_parent_id() : $p->get_id();
						$own = wc_get_product_term_ids( $pid, $tax );
						return (bool) array_intersect( $own, $ids );
					}
				);
				break;

			case 'shipping_class':
				$ids    = array_map( 'intval', $values );
				$result = self::lines_match(
					$op,
					$ctx,
					static function ( $line ) use ( $ids ) {
						return in_array( (int) $line['product']->get_shipping_class_id(), $ids, true );
					}
				);
				break;

			case 'sku':
				$skus   = array_map( 'strtolower', $lines );
				$result = self::lines_match(
					$op,
					$ctx,
					static function ( $line ) use ( $skus ) {
						$p   = $line['product'];
						$own = array( strtolower( (string) $p->get_sku() ) );
						if ( $p->get_parent_id() ) {
							$parent = wc_get_product( $p->get_parent_id() );
							if ( $parent ) {
								$own[] = strtolower( (string) $parent->get_sku() );
							}
						}
						return (bool) array_intersect( array_filter( $own, 'strlen' ), $skus );
					}
				);
				break;

			case 'product_type':
				$result = self::lines_match(
					$op,
					$ctx,
					static function ( $line ) use ( $values ) {
						foreach ( $values as $kind ) {
							if ( WDOB_Conditions::is_kind( $line, $kind ) ) {
								return true;
							}
						}
						return false;
					}
				);
				break;

			case 'vendor':
				$result = self::lines_match(
					$op,
					$ctx,
					static function ( $line ) use ( $values ) {
						$vendor = WDOB_Compat::vendor_id( $line['product'] );
						return $vendor && in_array( (string) $vendor, $values, true );
					}
				);
				break;

			case 'wvo_group':
				$result = self::in( $op, in_array( WDOB_Compat::wvo_user_group( $ctx->user_id ), $values, true ) );
				break;

			case 'cart_amount':
				$amount = $ctx->subtotal;
				switch ( $c['base'] ?? 'subtotal' ) {
					case 'subtotal_tax':
						$amount += $ctx->subtotal_tax;
						break;
					case 'subtotal_shipping':
						$amount += $ctx->shipping;
						break;
					case 'subtotal_tax_shipping':
						$amount += $ctx->subtotal_tax + $ctx->shipping + $ctx->shipping_tax;
						break;
				}
				$result = self::between( $op, $amount, self::money( $c['min'] ?? '', $ctx ), self::money( $c['max'] ?? '', $ctx ) );
				break;

			case 'cart_qty':
				$result = self::between( $op, $ctx->quantity(), $c['min'] ?? '', $c['max'] ?? '' );
				break;

			case 'cart_weight':
				$weight = $ctx->weight();
				$result = null === $weight ? null : self::between( $op, $weight, $c['min'] ?? '', $c['max'] ?? '' );
				break;

			case 'item_weight':
			case 'item_stock':
				$known = array();
				foreach ( $ctx->items as $line ) {
					$p = $line['product'];
					if ( 'item_weight' === $c['type'] ) {
						$v = $p->is_virtual() ? 0.0 : ( '' === $p->get_weight() ? null : (float) $p->get_weight() );
					} else {
						$v = $p->managing_stock() ? (float) $p->get_stock_quantity() : null;
					}
					$known[] = null === $v ? null : self::between( 'between', $v, $c['min'] ?? '', $c['max'] ?? '' );
				}
				if ( $known ) {
					if ( 'all_within' === $op ) {
						$result = in_array( null, $known, true ) ? null : ! in_array( false, $known, true );
					} else {
						$result = in_array( true, $known, true ) ? true : ( in_array( null, $known, true ) ? null : false );
					}
				}
				break;

			case 'coupon':
				$codes   = array_map( 'wc_format_coupon_code', $lines );
				$any     = in_array( '*', $lines, true ) ? (bool) $ctx->coupons : (bool) array_intersect( $codes, $ctx->coupons );
				$applied = array_diff( $codes, array( '*' ) );
				if ( 'all' === $op ) {
					$result = $applied && ! array_diff( $applied, $ctx->coupons );
				} elseif ( 'none' === $op ) {
					$result = ! $any;
				} else {
					$result = $any;
				}
				break;

			case 'currency':
				$result = self::in( $op, in_array( $ctx->currency, $values, true ) );
				break;

			case 'language':
				$lang   = WDOB_Compat::current_language();
				$result = '' === $lang ? null : self::in( $op, in_array( $lang, $values, true ) );
				break;

			case 'customer_orders':
			case 'customer_spent':
				$orders = WDOB_Customer::orders( $ctx );
				if ( null !== $orders ) {
					$n      = 'customer_orders' === $c['type'] ? $orders['count'] : $orders['spent'];
					$result = self::between( $op, $n, $c['min'] ?? '', $c['max'] ?? '' );
				}
				break;

			case 'open_cod':
				$open = WDOB_Customer::open_cod( $ctx );
				if ( null !== $open ) {
					$result = self::between( $op, $open, $c['min'] ?? '', $c['max'] ?? '' );
				}
				break;

			case 'date':
				$from = (string) ( $c['min'] ?? '' );
				$to   = (string) ( $c['max'] ?? '' );
				if ( '' !== $from || '' !== $to ) {
					$today  = wp_date( 'Y-m-d' );
					$inside = ( '' === $from || $today >= $from ) && ( '' === $to || $today <= $to );
					$result = 'not_between' === $op ? ! $inside : $inside;
				}
				break;

			case 'weekday':
				$result = self::in( $op, in_array( wp_date( 'N' ), $values, true ) );
				break;

			case 'time':
				$from = (string) ( $c['min'] ?? '' );
				$to   = (string) ( $c['max'] ?? '' );
				if ( '' !== $from && '' !== $to ) {
					$now    = wp_date( 'H:i' );
					$inside = $from <= $to ? ( $now >= $from && $now < $to ) : ( $now >= $from || $now < $to );
					$result = 'not_between' === $op ? ! $inside : $inside;
				}
				break;

			case 'retry':
				$result = ( 'yes' === ( $values[0] ?? 'yes' ) ) === $ctx->retry;
				break;

			case 'refused_count':
			case 'delivered_count':
				$stats = WDOB_History::stats( $ctx );
				if ( null !== $stats ) {
					$n      = 'refused_count' === $c['type'] ? $stats['refused'] : $stats['delivered'];
					$result = self::between( $op, $n, $c['min'] ?? '', $c['max'] ?? '' );
				}
				break;

			default:
				$result = apply_filters( 'wdob_match_condition', null, $c, $ctx );
		}

		return true === $result;
	}

	/**
	 * Is the cart line of the given kind?
	 *
	 * @param array  $line Context line.
	 * @param string $kind Kind.
	 */
	public static function is_kind( array $line, $kind ) {
		$p = $line['product'];
		switch ( $kind ) {
			case 'virtual':
				return $p->is_virtual();
			case 'downloadable':
				return $p->is_downloadable();
			case 'subscription':
				return WDOB_Compat::is_subscription( $line );
			case 'booking':
				return WDOB_Compat::is_booking( $line );
			case 'voucher':
				return WDOB_Compat::is_voucher( $line );
			case 'backorder':
				return $p->managing_stock() && $p->backorders_allowed() && $p->get_stock_quantity() < $line['qty'];
			case 'on_sale':
				return $p->is_on_sale();
		}
		return (bool) apply_filters( 'wdob_is_product_kind', false, $kind, $line );
	}

	/**
	 * Apply the in / not_in operator.
	 *
	 * @param string $op  Operator.
	 * @param bool   $hit Value is in the list.
	 */
	private static function in( $op, $hit ) {
		return 'not_in' === $op ? ! $hit : $hit;
	}

	/**
	 * Cart line operators.
	 *
	 * @param string       $op   any|all|none|not_all.
	 * @param WDOB_Context $ctx  Context.
	 * @param callable     $test Line test.
	 * @return bool|null
	 */
	private static function lines_match( $op, WDOB_Context $ctx, callable $test ) {
		if ( ! $ctx->items ) {
			return null;
		}
		$hits = 0;
		foreach ( $ctx->items as $line ) {
			if ( $test( $line ) ) {
				++$hits;
			}
		}
		$count = count( $ctx->items );
		switch ( $op ) {
			case 'all':
				return $hits === $count;
			case 'none':
				return 0 === $hits;
			case 'not_all':
				return $hits < $count;
		}
		return $hits > 0;
	}

	/**
	 * Inclusive range test, empty limit = no limit.
	 *
	 * @param string       $op    between|not_between.
	 * @param float        $value Value.
	 * @param string|float $min   Lower limit.
	 * @param string|float $max   Upper limit.
	 */
	private static function between( $op, $value, $min, $max ) {
		$inside = ( '' === $min || $value >= (float) $min - 1e-9 ) && ( '' === $max || $value <= (float) $max + 1e-9 );
		return 'not_between' === $op ? ! $inside : $inside;
	}

	/**
	 * Amount in the store currency converted to the context currency.
	 *
	 * @param string       $amount Amount.
	 * @param WDOB_Context $ctx    Context.
	 * @return string|float
	 */
	private static function money( $amount, WDOB_Context $ctx ) {
		if ( '' === $amount ) {
			return '';
		}
		return WDOB_Compat::convert( (float) $amount, $ctx->currency );
	}

	/**
	 * Postcode against patterns (exact, wildcard *, range A...B).
	 *
	 * @param string   $postcode Customer postcode.
	 * @param string[] $patterns Patterns.
	 */
	public static function postcode_matches( $postcode, array $patterns ) {
		$pc = strtoupper( preg_replace( '/\s+/', '', (string) $postcode ) );
		foreach ( $patterns as $pattern ) {
			$pattern = strtoupper( preg_replace( '/\s+/', '', $pattern ) );
			if ( '' === $pattern ) {
				continue;
			}
			if ( false !== strpos( $pattern, '...' ) ) {
				list( $from, $to ) = array_pad( explode( '...', $pattern, 2 ), 2, '' );
				if ( ctype_digit( $from ) && ctype_digit( $to ) && ctype_digit( $pc ) && strlen( $pc ) === strlen( $from ) ) {
					if ( (int) $pc >= (int) $from && (int) $pc <= (int) $to ) {
						return true;
					}
				} elseif ( strcmp( $pc, $from ) >= 0 && strcmp( $pc, $to ) <= 0 ) {
					return true;
				}
				continue;
			}
			if ( false !== strpos( $pattern, '*' ) ) {
				$regex = '/^' . str_replace( '\*', '.*', preg_quote( $pattern, '/' ) ) . '$/';
				if ( preg_match( $regex, $pc ) ) {
					return true;
				}
				continue;
			}
			if ( $pattern === $pc ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Lowercase text without accents (city comparison).
	 *
	 * @param string $text Text.
	 */
	public static function fold( $text ) {
		return strtolower( remove_accents( trim( (string) $text ) ) );
	}

	/**
	 * Term IDs with all their children.
	 *
	 * @param array  $ids      Term IDs.
	 * @param string $taxonomy Taxonomy.
	 * @return int[]
	 */
	private static function with_children( array $ids, $taxonomy = 'product_cat' ) {
		$key = $taxonomy . ':' . implode( ',', $ids );
		if ( ! isset( self::$children[ $key ] ) ) {
			$all = array_map( 'intval', $ids );
			foreach ( $ids as $id ) {
				$kids = get_term_children( (int) $id, $taxonomy );
				if ( is_array( $kids ) ) {
					$all = array_merge( $all, array_map( 'intval', $kids ) );
				}
			}
			self::$children[ $key ] = array_values( array_unique( $all ) );
		}
		return self::$children[ $key ];
	}
}
