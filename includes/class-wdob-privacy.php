<?php
/**
 * Privacy: suggested text for the privacy policy, export and erasure of the delivery history
 * (Tools → Export / Erase Personal Data).
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Privacy.
 */
class WDOB_Privacy {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	/**
	 * Suggested text in Settings → Privacy → Policy guide.
	 */
	public static function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<h2>' . esc_html__( 'Cash on delivery', '5pixel-cod-for-woocommerce' ) . '</h2>';
		$text .= '<p class="privacy-policy-tutorial">' . esc_html__( 'Adjust the text to the functions you use (delivery history, e-mail verification, decision log).', '5pixel-cod-for-woocommerce' ) . '</p>';
		$text .= '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', '5pixel-cod-for-woocommerce' ) . ' </strong>';
		$text .= esc_html__( 'When you choose cash on delivery, we check whether we can offer it for your order. For this we keep the number of collected and uncollected cash on delivery parcels linked to your e-mail address and phone number. They are stored only in a pseudonymised form (a hash), on our website, and are not passed to anyone. The legal basis is our legitimate interest in preventing uncollected parcels.', '5pixel-cod-for-woocommerce' ) . '</p>';
		$text .= '<p>' . esc_html__( 'If we ask you to confirm your e-mail address with a code, we remember the confirmation for a limited time. The record of checkout checks contains no e-mail addresses or phone numbers and is deleted automatically after a few days.', '5pixel-cod-for-woocommerce' ) . '</p>';
		$text .= '<p>' . esc_html__( 'You can ask us for a copy or the deletion of this data.', '5pixel-cod-for-woocommerce' ) . '</p>';
		wp_add_privacy_policy_content( __( '5pixel COD for WooCommerce', '5pixel-cod-for-woocommerce' ), wp_kses_post( $text ) );
	}

	/**
	 * Register the exporter.
	 *
	 * @param array $exporters Exporters.
	 */
	public static function register_exporter( $exporters ) {
		$exporters['5pixel-cod-for-woocommerce'] = array(
			'exporter_friendly_name' => __( 'Cash on delivery history', '5pixel-cod-for-woocommerce' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array $erasers Erasers.
	 */
	public static function register_eraser( $erasers ) {
		$erasers['5pixel-cod-for-woocommerce'] = array(
			'eraser_friendly_name' => __( 'Cash on delivery history', '5pixel-cod-for-woocommerce' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Hashes of the e-mail and of the phones used in its orders and account.
	 *
	 * @param string $email E-mail.
	 * @return array<int,array{type:string,hash:string,label:string}>
	 */
	public static function hashes( $email ) {
		$out    = array();
		$phones = array();
		$user   = get_user_by( 'email', $email );
		if ( $user ) {
			$phones[] = (string) get_user_meta( $user->ID, 'billing_phone', true );
		}
		if ( function_exists( 'wc_get_orders' ) ) {
			$orders = wc_get_orders(
				array(
					'billing_email' => $email,
					'limit'         => 100,
					'type'          => 'shop_order',
				)
			);
			foreach ( $orders as $order ) {
				$phones[] = (string) $order->get_billing_phone();
				$phones[] = (string) $order->get_shipping_phone();
			}
		}
		$hash = wdob_hash( 'email', $email );
		if ( $hash ) {
			$out[ $hash ] = array(
				'type'  => 'email',
				'hash'  => $hash,
				'label' => $email,
			);
		}
		foreach ( array_unique( array_filter( $phones ) ) as $phone ) {
			$hash = wdob_hash( 'phone', $phone );
			if ( $hash ) {
				$out[ $hash ] = array(
					'type'  => 'phone',
					'hash'  => $hash,
					'label' => $phone,
				);
			}
		}
		return array_values( $out );
	}

	/**
	 * Export the history of an e-mail.
	 *
	 * @param string $email E-mail.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function export( $email, $page = 1 ) {
		$items = array();
		foreach ( self::hashes( $email ) as $h ) {
			$row = WDOB_History::row( $h['type'], $h['hash'] );
			if ( ! $row ) {
				continue;
			}
			$data = array(
				array(
					'name'  => 'email' === $h['type'] ? __( 'E-mail', '5pixel-cod-for-woocommerce' ) : __( 'Phone', '5pixel-cod-for-woocommerce' ),
					'value' => $h['label'],
				),
				array(
					'name'  => __( 'Collected parcels', '5pixel-cod-for-woocommerce' ),
					'value' => (int) $row['delivered'],
				),
				array(
					'name'  => __( 'Uncollected parcels', '5pixel-cod-for-woocommerce' ),
					'value' => (int) $row['refused'],
				),
			);
			if ( ! empty( $row['verified_until'] ) && '0000-00-00 00:00:00' !== $row['verified_until'] ) {
				$data[] = array(
					'name'  => __( 'E-mail confirmed until', '5pixel-cod-for-woocommerce' ),
					'value' => get_date_from_gmt( $row['verified_until'], get_option( 'date_format' ) ),
				);
			}
			$items[] = array(
				'group_id'    => 'wdob-history',
				'group_label' => __( 'Cash on delivery history', '5pixel-cod-for-woocommerce' ),
				'item_id'     => 'wdob-' . $h['type'] . '-' . substr( $h['hash'], 0, 12 ),
				'data'        => $data,
			);
		}
		return array(
			'data' => $items,
			'done' => true,
		);
	}

	/**
	 * Erase the history of an e-mail. The block list stays: it is kept to prevent losses,
	 * the administrator can remove the customer from it.
	 *
	 * @param string $email E-mail.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function erase( $email, $page = 1 ) {
		global $wpdb;
		$removed = 0;
		foreach ( self::hashes( $email ) as $h ) {
			$removed += (int) $wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prefix . 'wdob_history',
				array(
					'type' => $h['type'],
					'hash' => $h['hash'],
				),
				array( '%s', '%s' )
			);
		}
		$messages = array();
		$retained = false;
		$ctx        = new WDOB_Context();
		$ctx->email = $email;
		if ( WDOB_Engine::blocked( $ctx, WDOB_Settings::all() ) ) {
			$retained   = true;
			$messages[] = __( 'The e-mail is on the cash on delivery block list. It was kept to prevent uncollected parcels; remove it in the plugin settings if it should be deleted too.', '5pixel-cod-for-woocommerce' );
		}
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => $retained,
			'messages'       => $messages,
			'done'           => true,
		);
	}
}
