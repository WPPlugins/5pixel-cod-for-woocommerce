<?php
/**
 * Elementor widget "Cash on delivery info".
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Widget.
 */
class WDOB_Elementor_Widget extends \Elementor\Widget_Base {

	/**
	 * Name.
	 */
	public function get_name() {
		return 'wdob_info';
	}

	/**
	 * Title.
	 */
	public function get_title() {
		return __( 'Cash on delivery info', '5pixel-cod-for-woocommerce' );
	}

	/**
	 * Icon.
	 */
	public function get_icon() {
		return 'eicon-price-list';
	}

	/**
	 * Categories (WooCommerce elements when Elementor Pro / JetWooBuilder add them, else general).
	 */
	public function get_categories() {
		return array( 'woocommerce-elements-single', 'woocommerce-elements', 'general' );
	}

	/**
	 * Keywords.
	 */
	public function get_keywords() {
		return array( 'cod', 'dobierka', 'dobírka', 'cash on delivery', 'payment' );
	}

	/**
	 * Controls.
	 */
	protected function register_controls() {
		$this->start_controls_section(
			'content',
			array( 'label' => __( 'Content', '5pixel-cod-for-woocommerce' ) )
		);
		$this->add_control(
			'product',
			array(
				'label'       => __( 'Product ID', '5pixel-cod-for-woocommerce' ),
				'type'        => \Elementor\Controls_Manager::NUMBER,
				'default'     => '',
				'description' => __( 'Empty = current product, outside a product page the cart.', '5pixel-cod-for-woocommerce' ),
			)
		);
		$this->add_control(
			'show',
			array(
				'label'   => __( 'Show', '5pixel-cod-for-woocommerce' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'both',
				'options' => array(
					'both'         => __( 'Availability and fee', '5pixel-cod-for-woocommerce' ),
					'fee'          => __( 'Fee only', '5pixel-cod-for-woocommerce' ),
					'availability' => __( 'Availability only', '5pixel-cod-for-woocommerce' ),
				),
			)
		);
		$this->end_controls_section();
	}

	/**
	 * Output.
	 */
	protected function render() {
		$s = $this->get_settings_for_display();
		echo WDOB_Info::render( absint( $s['product'] ?? 0 ), sanitize_key( $s['show'] ?? 'both' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render().
	}
}
