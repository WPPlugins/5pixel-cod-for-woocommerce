<?php
/**
 * Information about cash on delivery for customers: shortcode [wdob_info],
 * Gutenberg block and Elementor widget (all render the same output).
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Info.
 */
class WDOB_Info {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_shortcode( 'wdob_info', array( __CLASS__, 'shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register_elementor' ) );
	}

	/**
	 * Shortcode.
	 *
	 * @param array $atts product (ID, empty = current product or the cart), show (both|fee|availability).
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'product' => '',
				'show'    => 'both',
			),
			$atts,
			'wdob_info'
		);
		return self::render( absint( $atts['product'] ), sanitize_key( $atts['show'] ) );
	}

	/**
	 * HTML of the information box.
	 *
	 * @param int    $product_id Product (0 = current product, else the cart).
	 * @param string $show       both|fee|availability.
	 */
	public static function render( $product_id = 0, $show = 'both' ) {
		if ( ! function_exists( 'WC' ) || ! wdob_opt( 'enabled', 1 ) || ! WDOB_Gateway::cod_enabled_global() ) {
			return '';
		}
		$ctx = self::context( $product_id );
		if ( ! $ctx ) {
			return '';
		}
		$d = WDOB_Engine::decide( $ctx );
		// Hidden prices (wholesale shop): never print the amount, a percentage fee would reveal the price.
		if ( WDOB_Compat::prices_hidden() ) {
			if ( 'fee' === $show ) {
				return '';
			}
			$show = 'availability';
		}
		if ( ! $d['available'] ) {
			if ( 'fee' === $show ) {
				return '';
			}
			$text = __( 'Cash on delivery is not available for this product.', '5pixel-cod-for-woocommerce' );
			$cls  = 'wdob-info wdob-info--off';
		} else {
			if ( $d['fee'] && $d['fee']['gross'] > 0 ) {
				$shown = 'incl' === get_option( 'woocommerce_tax_display_shop' ) ? $d['fee']['gross'] : $d['fee']['amount'];
				/* translators: %s: fee */
				$text = sprintf( __( 'Cash on delivery available, fee %s.', '5pixel-cod-for-woocommerce' ), wp_strip_all_tags( wc_price( $shown ) ) );
			} else {
				if ( 'fee' === $show ) {
					$text = __( 'Cash on delivery without a fee.', '5pixel-cod-for-woocommerce' );
				} else {
					$text = __( 'Cash on delivery available without a fee.', '5pixel-cod-for-woocommerce' );
				}
			}
			if ( 'availability' === $show ) {
				$text = __( 'Cash on delivery available.', '5pixel-cod-for-woocommerce' );
			}
			$cls = 'wdob-info wdob-info--on';
		}
		wp_enqueue_style( 'wdob-front', WDOB_URL . 'assets/css/front.css', array(), wdob_asset_ver( 'assets/css/front.css' ) );
		return '<p class="' . esc_attr( $cls ) . '">' . esc_html( $text ) . '</p>';
	}

	/**
	 * Context of one product with the customer's address, or the cart.
	 *
	 * @param int $product_id Product ID.
	 * @return WDOB_Context|null
	 */
	private static function context( $product_id ) {
		if ( ! $product_id && function_exists( 'is_product' ) && is_product() ) {
			$product_id = get_the_ID();
		}
		if ( ! $product_id ) {
			return WC()->cart ? WDOB_Context::from_cart() : null;
		}
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return null;
		}
		$ctx = WC()->cart && WC()->customer ? WDOB_Context::from_cart() : new WDOB_Context();
		if ( ! $ctx ) {
			$ctx = new WDOB_Context();
		}
		$price               = (float) wc_get_price_excluding_tax( $product );
		$ctx->items          = array(
			array(
				'product'    => $product,
				'qty'        => 1.0,
				'line_total' => $price,
				'key'        => 'preview',
				'item'       => array(),
			),
		);
		$ctx->subtotal       = $price;
		$ctx->subtotal_tax   = (float) wc_get_price_including_tax( $product ) - $price;
		$ctx->shipping       = 0.0;
		$ctx->shipping_tax   = 0.0;
		$ctx->total          = $ctx->subtotal + $ctx->subtotal_tax;
		$ctx->needs_shipping = $product->needs_shipping();
		$ctx->currency       = get_woocommerce_currency();
		return $ctx;
	}

	/**
	 * Gutenberg block (server-side rendered, no build step).
	 */
	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script(
			'wdob-block-info',
			WDOB_URL . 'assets/js/block-info.js',
			array( 'wp-blocks', 'wp-element', 'wp-i18n', 'wp-components', 'wp-block-editor', 'wp-server-side-render' ),
			wdob_asset_ver( 'assets/js/block-info.js' ),
			true
		);
		wp_set_script_translations( 'wdob-block-info', '5pixel-cod-for-woocommerce' );
		register_block_type(
			'5pixel-cod-for-woocommerce/info',
			array(
				'api_version'     => 3,
				'editor_script'   => 'wdob-block-info',
				'render_callback' => static function ( $attrs ) {
					return self::render( absint( $attrs['product'] ?? 0 ), sanitize_key( $attrs['show'] ?? 'both' ) );
				},
				'attributes'      => array(
					'product' => array(
						'type'    => 'number',
						'default' => 0,
					),
					'show'    => array(
						'type'    => 'string',
						'default' => 'both',
					),
				),
			)
		);
	}

	/**
	 * Elementor widget.
	 *
	 * @param object $widgets Widgets manager.
	 */
	public static function register_elementor( $widgets ) {
		if ( ! class_exists( '\Elementor\Widget_Base' ) || ! is_object( $widgets ) || ! method_exists( $widgets, 'register' ) ) {
			return;
		}
		require_once WDOB_DIR . 'includes/class-wdob-elementor-widget.php';
		$widgets->register( new WDOB_Elementor_Widget() );
	}
}
