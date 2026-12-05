<?php
/**
 * Delivery history of your own store: collected and uncollected COD orders per customer.
 *
 * Customers are identified by a keyed hash of the e-mail and the phone, no personal data is stored
 * in plain text and nothing leaves the website.
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * History.
 */
class WDOB_History {

	const STATUS = 'wdob-refused';

	/**
	 * Request cache of stats by context hash.
	 *
	 * @var array
	 */
	private static $cache = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_status' ) );
		add_filter( 'wc_order_statuses', array( __CLASS__, 'order_statuses' ) );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'status_changed' ), 20, 4 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'auto_refused' ), 5, 4 );
		add_action( 'woocommerce_order_status_' . self::STATUS, array( __CLASS__, 'restock' ), 10, 2 );
		add_action( 'wdob_parcel_returned', array( __CLASS__, 'parcel_returned' ), 10, 2 );
		add_filter( 'woocommerce_order_actions', array( __CLASS__, 'order_actions' ), 10, 2 );
		add_action( 'woocommerce_order_action_wdob_mark_refused', array( __CLASS__, 'mark_refused' ) );
		add_filter( 'bulk_actions-edit-shop_order', array( __CLASS__, 'bulk_actions' ), 30 );
		add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( __CLASS__, 'bulk_actions' ), 30 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ), 30 );
		add_action( 'admin_post_wdob_order_tool', array( __CLASS__, 'order_tool' ) );
		add_filter( 'woocommerce_reports_order_statuses', array( __CLASS__, 'exclude_from_reports' ) );
	}

	/**
	 * Order status "Uncollected COD".
	 */
	public static function register_status() {
		register_post_status(
			'wc-' . self::STATUS,
			array(
				'label'                     => _x( 'Uncollected COD', 'Order status', '5pixel-cod-for-woocommerce' ),
				'public'                    => false,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: number of orders */
				'label_count'               => _n_noop( 'Uncollected COD <span class="count">(%s)</span>', 'Uncollected COD <span class="count">(%s)</span>', '5pixel-cod-for-woocommerce' ),
			)
		);
	}

	/**
	 * Add the status to WooCommerce (after Cancelled).
	 *
	 * @param array $statuses Statuses.
	 */
	public static function order_statuses( $statuses ) {
		$out = array();
		foreach ( $statuses as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'wc-cancelled' === $key ) {
				$out[ 'wc-' . self::STATUS ] = _x( 'Uncollected COD', 'Order status', '5pixel-cod-for-woocommerce' );
			}
		}
		if ( ! isset( $out[ 'wc-' . self::STATUS ] ) ) {
			$out[ 'wc-' . self::STATUS ] = _x( 'Uncollected COD', 'Order status', '5pixel-cod-for-woocommerce' );
		}
		return $out;
	}

	/**
	 * Uncollected orders are not sales.
	 *
	 * @param array|false $statuses Statuses.
	 */
	public static function exclude_from_reports( $statuses ) {
		return is_array( $statuses ) ? array_diff( $statuses, array( self::STATUS ) ) : $statuses;
	}

	/**
	 * Order screen action.
	 *
	 * @param array    $actions Actions.
	 * @param WC_Order $order   Order.
	 */
	public static function order_actions( $actions, $order = null ) {
		if ( ! $order instanceof WC_Order || 'cod' === $order->get_payment_method() ) {
			$actions['wdob_mark_refused'] = __( 'Mark as uncollected COD', '5pixel-cod-for-woocommerce' );
		}
		return $actions;
	}

	/**
	 * Handle the order action.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function mark_refused( $order ) {
		$order->update_status( self::STATUS, __( 'The customer did not collect the cash on delivery parcel.', '5pixel-cod-for-woocommerce' ) );
	}

	/**
	 * Bulk action in the order list (WooCommerce handles mark_{status} itself).
	 *
	 * @param array $actions Actions.
	 */
	public static function bulk_actions( $actions ) {
		$actions[ 'mark_' . self::STATUS ] = __( 'Change status to uncollected COD', '5pixel-cod-for-woocommerce' );
		return $actions;
	}

	/**
	 * Kind of an order status for the history: refused, delivered or ''.
	 *
	 * @param string $status Status without wc-.
	 */
	public static function kind( $status ) {
		$status = 'wc-' . $status;
		if ( in_array( $status, (array) wdob_opt( 'refused_statuses', array() ), true ) ) {
			return 'refused';
		}
		if ( in_array( $status, (array) wdob_opt( 'delivered_statuses', array() ), true ) ) {
			return 'delivered';
		}
		return '';
	}

	/**
	 * Put the products of an uncollected parcel back in stock (setting "Return stock").
	 *
	 * WooCommerce does this itself only for Cancelled. Its own flag prevents a double return,
	 * and when the order goes back to Processing or Completed, WooCommerce reduces the stock again.
	 *
	 * @param int      $order_id Order ID.
	 * @param WC_Order $order    Order.
	 */
	public static function restock( $order_id, $order = null ) {
		if ( ! wdob_opt( 'refused_restock', 1 ) || ! function_exists( 'wc_maybe_increase_stock_levels' ) ) {
			return;
		}
		wc_maybe_increase_stock_levels( $order_id );
	}

	/**
	 * Statuses of carrier plugins that mean "parcel returned": switch the order to Uncollected COD.
	 *
	 * @param int      $order_id Order ID.
	 * @param string   $from     Old status.
	 * @param string   $to       New status.
	 * @param WC_Order $order    Order.
	 */
	public static function auto_refused( $order_id, $from, $to, $order = null ) {
		$map = (array) wdob_opt( 'auto_refused_from', array() );
		if ( ! $map || self::STATUS === $to || ! in_array( 'wc-' . $to, $map, true ) ) {
			return;
		}
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order || 'cod' !== $order->get_payment_method() ) {
			return;
		}
		/* translators: %s: order status */
		$order->update_status( self::STATUS, sprintf( __( 'The parcel came back (status %s), changed to uncollected COD.', '5pixel-cod-for-woocommerce' ), wc_get_order_status_name( $to ) ) );
	}

	/**
	 * For carrier integrations: do_action( 'wdob_parcel_returned', $order_id, $note ).
	 *
	 * @param int    $order_id Order ID.
	 * @param string $note     Order note.
	 */
	public static function parcel_returned( $order_id, $note = '' ) {
		$order = wc_get_order( absint( $order_id ) );
		if ( ! $order || 'cod' !== $order->get_payment_method() || $order->has_status( self::STATUS ) ) {
			return;
		}
		$order->update_status( self::STATUS, '' !== (string) $note ? sanitize_text_field( (string) $note ) : __( 'The customer did not collect the cash on delivery parcel.', '5pixel-cod-for-woocommerce' ) );
	}

	/**
	 * Count the order when it becomes collected or uncollected (and undo when the status goes back).
	 *
	 * @param int      $order_id Order ID.
	 * @param string   $from     Old status.
	 * @param string   $to       New status.
	 * @param WC_Order $order    Order.
	 */
	public static function status_changed( $order_id, $from, $to, $order = null ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order || ! wdob_opt( 'history_on', 1 ) ) {
			return;
		}
		$prev = (string) $order->get_meta( '_wdob_hist' );
		if ( 'cod' !== $order->get_payment_method() && '' === $prev ) {
			return;
		}
		$now = self::kind( $to );
		if ( $now === $prev ) {
			return;
		}
		if ( '' !== $prev ) {
			self::count( $order, $prev, -1 );
		}
		if ( '' !== $now ) {
			self::count( $order, $now, 1 );
			$order->update_meta_data( '_wdob_hist', $now );
		} else {
			$order->delete_meta_data( '_wdob_hist' );
		}
		$order->save_meta_data();
	}

	/**
	 * Change the counters of the order's customer.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $kind  refused|delivered.
	 * @param int      $step  +1 or -1.
	 */
	public static function count( WC_Order $order, $kind, $step ) {
		global $wpdb;
		$table = $wpdb->prefix . 'wdob_history';
		$now   = current_time( 'mysql', true );
		foreach ( self::order_hashes( $order ) as $type => $hash ) {
			if ( $step > 0 ) {
				if ( 'refused' === $kind ) {
					$wpdb->query( $wpdb->prepare( "INSERT INTO %i (type, hash, refused, delivered, streak, last_order, updated) VALUES (%s, %s, 1, 0, 0, %d, %s) ON DUPLICATE KEY UPDATE refused = refused + 1, streak = 0, last_order = VALUES(last_order), updated = VALUES(updated)", $table, $type, $hash, $order->get_id(), $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				} else {
					$wpdb->query( $wpdb->prepare( "INSERT INTO %i (type, hash, refused, delivered, streak, last_order, updated) VALUES (%s, %s, 0, 1, 1, %d, %s) ON DUPLICATE KEY UPDATE delivered = delivered + 1, streak = streak + 1, last_order = VALUES(last_order), updated = VALUES(updated)", $table, $type, $hash, $order->get_id(), $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				}
			} else {
				if ( 'refused' === $kind ) {
					$wpdb->query( $wpdb->prepare( "UPDATE %i SET refused = GREATEST(refused - 1, 0), updated = %s WHERE type = %s AND hash = %s", $table, $now, $type, $hash ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				} else {
					$wpdb->query( $wpdb->prepare( "UPDATE %i SET delivered = GREATEST(delivered - 1, 0), streak = GREATEST(streak - 1, 0), updated = %s WHERE type = %s AND hash = %s", $table, $now, $type, $hash ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				}
			}
		}
		self::$cache = array();
	}

	/**
	 * Hashes of an order's customer.
	 *
	 * @param WC_Order $order Order.
	 * @return array<string,string>
	 */
	public static function order_hashes( WC_Order $order ) {
		$out   = array();
		$email = wdob_hash( 'email', $order->get_billing_email() );
		$phone = wdob_hash( 'phone', $order->get_billing_phone() ? $order->get_billing_phone() : $order->get_shipping_phone() );
		if ( $email ) {
			$out['email'] = $email;
		}
		if ( $phone ) {
			$out['phone'] = $phone;
		}
		if ( wdob_opt( 'history_address', 1 ) ) {
			$street   = $order->get_shipping_address_1() ? $order->get_shipping_address_1() : $order->get_billing_address_1();
			$postcode = $order->get_shipping_address_1() ? $order->get_shipping_postcode() : $order->get_billing_postcode();
			$address  = wdob_hash( 'address', array( $street, $postcode ) );
			if ( $address ) {
				$out['address'] = $address;
			}
		}
		return $out;
	}

	/**
	 * Counters of the customer in the context (the higher of e-mail and phone), null without both.
	 *
	 * @param WDOB_Context $ctx Context.
	 * @return array{refused:int,delivered:int,streak:int}|null
	 */
	public static function stats( WDOB_Context $ctx ) {
		$hashes = array_filter(
			array(
				'email'   => $ctx->email ? wdob_hash( 'email', $ctx->email ) : '',
				'phone'   => $ctx->phone ? wdob_hash( 'phone', $ctx->phone ) : '',
				'address' => $ctx->address && wdob_opt( 'history_address', 1 ) ? wdob_hash( 'address', array( $ctx->address, (string) $ctx->postcode ) ) : '',
			)
		);
		if ( ! $hashes ) {
			return null;
		}
		$key = md5( implode( '|', $hashes ) );
		if ( isset( self::$cache[ $key ] ) ) {
			return self::$cache[ $key ];
		}
		$stats = array(
			'refused'   => 0,
			'delivered' => 0,
			'streak'    => 0,
		);
		foreach ( $hashes as $type => $hash ) {
			$row = self::row( $type, $hash );
			if ( $row ) {
				$stats['refused']   = max( $stats['refused'], (int) $row['refused'] );
				$stats['delivered'] = max( $stats['delivered'], (int) $row['delivered'] );
				$stats['streak']    = max( $stats['streak'], (int) $row['streak'] );
			}
		}
		self::$cache[ $key ] = $stats;
		return $stats;
	}

	/**
	 * One row.
	 *
	 * @param string $type email|phone.
	 * @param string $hash Hash.
	 * @return array|null
	 */
	public static function row( $type, $hash ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wdob_history WHERE type = %s AND hash = %s", $type, $hash ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return is_array( $row ) ? $row : null;
	}

	/**
	 * What the history asks for: '', hide or verify.
	 *
	 * @param WDOB_Context $ctx Context.
	 */
	public static function action( WDOB_Context $ctx ) {
		$threshold = (int) wdob_opt( 'history_threshold', 0 );
		if ( ! wdob_opt( 'history_on', 1 ) || $threshold < 1 ) {
			return '';
		}
		$stats = self::stats( $ctx );
		if ( ! $stats || $stats['refused'] < $threshold ) {
			return '';
		}
		// A good record lifts the history action (not other rules).
		$rate   = wdob_opt( 'allow_rate', '' );
		$streak = wdob_opt( 'allow_streak', '' );
		if ( '' !== $rate && $stats['delivered'] > 0 ) {
			$share = 100 * $stats['delivered'] / ( $stats['delivered'] + $stats['refused'] );
			if ( $share >= (float) $rate && ( '' === $streak || $stats['streak'] >= (int) $streak ) ) {
				return '';
			}
		} elseif ( '' === $rate && '' !== $streak && $stats['streak'] >= (int) $streak && (int) $streak > 0 ) {
			return '';
		}
		return 'verify' === wdob_opt( 'history_action', 'hide' ) ? 'verify' : 'hide';
	}

	/**
	 * Remember a verified e-mail.
	 *
	 * @param string $email E-mail.
	 * @param int    $days  Days.
	 */
	public static function set_verified( $email, $days ) {
		global $wpdb;
		$hash = wdob_hash( 'email', $email );
		if ( ! $hash ) {
			return;
		}
		$until = gmdate( 'Y-m-d H:i:s', time() + max( 1, (int) $days ) * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}wdob_history (type, hash, verified_until, updated) VALUES ('email', %s, %s, %s) ON DUPLICATE KEY UPDATE verified_until = VALUES(verified_until), updated = VALUES(updated)", $hash, $until, current_time( 'mysql', true ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Recount the history from existing orders (tool in the admin).
	 *
	 * @return int Number of counted orders.
	 */
	public static function rebuild() {
		global $wpdb;
		$wpdb->query( "UPDATE {$wpdb->prefix}wdob_history SET refused = 0, delivered = 0, streak = 0" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$statuses = array_map(
			static function ( $s ) {
				return substr( $s, 3 );
			},
			array_merge( (array) wdob_opt( 'refused_statuses', array() ), (array) wdob_opt( 'delivered_statuses', array() ) )
		);
		if ( ! $statuses ) {
			return 0;
		}
		$counted = 0;
		$page    = 1;
		do {
			$orders = wc_get_orders(
				array(
					'payment_method' => 'cod',
					'status'         => $statuses,
					'limit'          => 200,
					'page'           => $page,
					'orderby'        => 'date',
					'order'          => 'ASC',
					'type'           => 'shop_order',
				)
			);
			foreach ( $orders as $order ) {
				$kind = self::kind( $order->get_status() );
				if ( '' === $kind ) {
					continue;
				}
				self::count( $order, $kind, 1 );
				$order->update_meta_data( '_wdob_hist', $kind );
				$order->save_meta_data();
				++$counted;
			}
			++$page;
		} while ( count( $orders ) === 200 && $page < 500 );
		return $counted;
	}

	/**
	 * Delete the whole history.
	 */
	public static function clear() {
		global $wpdb;
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}wdob_history" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Number of known customers (rows with any counted order).
	 */
	public static function count_customers() {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wdob_history WHERE type = 'email' AND (refused > 0 OR delivered > 0)" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Box on the order screen.
	 */
	public static function meta_box() {
		$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'wdob-order', __( 'Cash on delivery', '5pixel-cod-for-woocommerce' ), array( __CLASS__, 'render_meta_box' ), $screen, 'side', 'default' );
	}

	/**
	 * Render the order box.
	 *
	 * @param WP_Post|WC_Order $object Order or post.
	 */
	public static function render_meta_box( $object ) {
		$order = $object instanceof WC_Order ? $object : wc_get_order( $object->ID );
		if ( ! $order ) {
			return;
		}
		$ctx   = WDOB_Context::from_order( $order );
		$stats = self::stats( $ctx );
		echo '<p>';
		if ( $stats ) {
			printf(
				/* translators: 1: collected parcels, 2: uncollected parcels */
				esc_html__( 'Customer history: %1$d collected, %2$d uncollected.', '5pixel-cod-for-woocommerce' ),
				(int) $stats['delivered'],
				(int) $stats['refused']
			);
		} else {
			esc_html_e( 'No e-mail or phone, no history.', '5pixel-cod-for-woocommerce' );
		}
		echo '</p>';
		$fee = (float) $order->get_meta( '_wdob_fee' );
		if ( $fee > 0 ) {
			/* translators: %s: amount */
			echo '<p>' . wp_kses_post( sprintf( __( 'COD fee: %s', '5pixel-cod-for-woocommerce' ), wc_price( $fee, array( 'currency' => $order->get_currency() ) ) ) ) . '</p>';
		}
		if ( ! current_user_can( 'manage_woocommerce' ) || ( ! $order->get_billing_email() && ! $order->get_billing_phone() ) ) {
			return;
		}
		$state = self::block_state( $order );
		$link  = static function ( $do ) use ( $order ) {
			return wp_nonce_url(
				add_query_arg(
					array(
						'action' => 'wdob_order_tool',
						'do'     => $do,
						'order'  => $order->get_id(),
					),
					admin_url( 'admin-post.php' )
				),
				'wdob_order_tool_' . $order->get_id()
			);
		};
		echo '<p class="wdob-order-tools">';
		if ( 'exact' === $state ) {
			echo '<strong>' . esc_html__( 'The customer is on the block list.', '5pixel-cod-for-woocommerce' ) . '</strong><br>';
			echo '<a class="button" href="' . esc_url( $link( 'unblock' ) ) . '">' . esc_html__( 'Remove from block list', '5pixel-cod-for-woocommerce' ) . '</a> ';
		} elseif ( 'rule' === $state ) {
			echo '<strong>' . esc_html__( 'Blocked by a domain or postcode in the block list.', '5pixel-cod-for-woocommerce' ) . '</strong><br>';
		} else {
			echo '<a class="button" href="' . esc_url( $link( 'block' ) ) . '" onclick="return confirm(' . esc_attr( wp_json_encode( __( 'Add the e-mail and phone of this customer to the block list?', '5pixel-cod-for-woocommerce' ) ) ) . ')">' . esc_html__( 'Add to block list', '5pixel-cod-for-woocommerce' ) . '</a> ';
		}
		if ( $stats && ( $stats['refused'] || $stats['delivered'] ) ) {
			echo '<a class="button" href="' . esc_url( $link( 'reset' ) ) . '" onclick="return confirm(' . esc_attr( wp_json_encode( __( 'Reset the delivery history of this customer to zero?', '5pixel-cod-for-woocommerce' ) ) ) . ')">' . esc_html__( 'Reset history', '5pixel-cod-for-woocommerce' ) . '</a>';
		}
		echo '</p>';
	}

	/**
	 * Is the order's customer on the block list: exact (own e-mail or phone line), rule (domain, postcode) or ''.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function block_state( WC_Order $order ) {
		$email  = wdob_normalize_email( $order->get_billing_email() );
		$phone  = wdob_normalize_phone( $order->get_billing_phone() ? $order->get_billing_phone() : $order->get_shipping_phone() );
		$emails = array_map( 'wdob_normalize_email', wdob_lines( (string) wdob_opt( 'block_emails', '' ), true ) );
		$phones = array_map( 'wdob_normalize_phone', wdob_lines( (string) wdob_opt( 'block_phones', '' ), true ) );
		if ( ( '' !== $email && in_array( $email, $emails, true ) ) || ( '' !== $phone && in_array( $phone, $phones, true ) ) ) {
			return 'exact';
		}
		return WDOB_Engine::blocked( WDOB_Context::from_order( $order ), WDOB_Settings::all() ) ? 'rule' : '';
	}

	/**
	 * Buttons of the order box: block, unblock, reset history.
	 */
	public static function order_tool() {
		$order_id = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0;
		if ( ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', '5pixel-cod-for-woocommerce' ), 403 );
		}
		check_admin_referer( 'wdob_order_tool_' . $order_id );
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_die( esc_html__( 'The order does not exist.', '5pixel-cod-for-woocommerce' ), 404 );
		}
		$do    = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		$email = sanitize_email( $order->get_billing_email() );
		$phone = sanitize_text_field( $order->get_billing_phone() ? $order->get_billing_phone() : $order->get_shipping_phone() );

		if ( 'block' === $do || 'unblock' === $do ) {
			$emails = wdob_lines( (string) wdob_opt( 'block_emails', '' ), true );
			$phones = wdob_lines( (string) wdob_opt( 'block_phones', '' ), true );
			$ne     = wdob_normalize_email( $email );
			$np     = wdob_normalize_phone( $phone );
			// Remove the customer's own lines first, so blocking twice does not duplicate them.
			$emails = array_values(
				array_filter(
					$emails,
					static function ( $line ) use ( $ne ) {
						return '' === $ne || wdob_normalize_email( $line ) !== $ne;
					}
				)
			);
			$phones = array_values(
				array_filter(
					$phones,
					static function ( $line ) use ( $np ) {
						return '' === $np || wdob_normalize_phone( $line ) !== $np;
					}
				)
			);
			if ( 'block' === $do ) {
				if ( '' !== $ne ) {
					$emails[] = $email;
				}
				if ( '' !== $np ) {
					$phones[] = $phone;
				}
			}
			WDOB_Settings::update(
				array(
					'block_emails' => WDOB_Settings::sanitize_field( 'block_emails', implode( "\n", $emails ) ),
					'block_phones' => WDOB_Settings::sanitize_field( 'block_phones', implode( "\n", $phones ) ),
				)
			);
			$order->add_order_note( 'block' === $do ? __( 'Customer added to the cash on delivery block list.', '5pixel-cod-for-woocommerce' ) : __( 'Customer removed from the cash on delivery block list.', '5pixel-cod-for-woocommerce' ), 0, true );
		} elseif ( 'reset' === $do ) {
			self::reset_customer( $order );
			$order->add_order_note( __( 'Cash on delivery history of the customer was reset.', '5pixel-cod-for-woocommerce' ), 0, true );
		}
		wp_safe_redirect( $order->get_edit_order_url() );
		exit;
	}

	/**
	 * Set the counters of the order's customer to zero (the verification stays).
	 *
	 * @param WC_Order $order Order.
	 */
	public static function reset_customer( WC_Order $order ) {
		global $wpdb;
		foreach ( self::order_hashes( $order ) as $type => $hash ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}wdob_history SET refused = 0, delivered = 0, streak = 0, updated = %s WHERE type = %s AND hash = %s", current_time( 'mysql', true ), $type, $hash ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		self::$cache = array();
	}
}
