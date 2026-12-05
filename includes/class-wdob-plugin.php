<?php
/**
 * Bootstrap: loads the parts of the plugin and registers it in the 5pixel menu.
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin.
 */
final class WDOB_Plugin {

	/**
	 * Instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Singleton.
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$files = array(
			'class-px5-hub.php',
			'class-wdob-settings.php',
			'class-wdob-compat.php',
			'class-wdob-context.php',
			'class-wdob-conditions.php',
			'class-wdob-engine.php',
			'class-wdob-fee.php',
			'class-wdob-gateway.php',
			'class-wdob-blocks.php',
			'class-wdob-history.php',
			'class-wdob-verify.php',
			'class-wdob-log.php',
			'class-wdob-info.php',
			'class-wdob-customer.php',
			'class-wdob-product.php',
			'class-wdob-notify.php',
			'class-wdob-privacy.php',
		);
		foreach ( $files as $file ) {
			require_once WDOB_DIR . 'includes/' . $file;
		}


		WDOB_Install::maybe_upgrade();
		WDOB_Compat::init();
		WDOB_Fee::init();
		WDOB_Gateway::init();
		WDOB_Blocks::init();
		WDOB_History::init();
		WDOB_Verify::init();
		WDOB_Log::init();
		WDOB_Info::init();
		WDOB_Customer::init();
		WDOB_Product::init();
		WDOB_Privacy::init();

		if ( is_admin() ) {
			require_once WDOB_DIR . 'includes/class-wdob-import.php';
			require_once WDOB_DIR . 'includes/class-wdob-admin.php';
			require_once WDOB_DIR . 'includes/class-wdob-stats.php';
			WDOB_Admin::init();
		}

		add_action( 'init', array( $this, 'register_hub' ), 5 );
		add_filter( 'plugin_action_links_' . plugin_basename( WDOB_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Register in the shared 5pixel menu.
	 */
	public function register_hub() {
		PX5_Hub::register(
			array(
				'slug'         => WDOB_SLUG,
				'name'         => __( '5pixel COD for WooCommerce', '5pixel-cod-for-woocommerce' ),
				'version'      => WDOB_VERSION,
				'description'  => __( 'Fees, restrictions, e-mail verification and protection for cash on delivery.', '5pixel-cod-for-woocommerce' ),
				'settings_url' => admin_url( 'admin.php?page=' . WDOB_SLUG ),
				'docs_url'     => wdob_docs_url(),
				'support_url'  => WDOB_SUPPORT_URL,
				'buy_url'      => WDOB_PAGE_URL,
				'type'         => 'free',
				'plugin_url'   => WDOB_PAGE_URL,
				'wporg_url'    => 'https://wordpress.org/plugins/5pixel-cod-for-woocommerce/',
			)
		);
		// A free plugin: no licence, show "Free" in the 5pixel overview and footer.
		add_filter(
			'px5_license',
			static function ( $data, $slug ) {
				if ( WDOB_SLUG === $slug ) {
					$data['status'] = 'lifetime';
					$data['label']  = __( 'Free (WordPress.org)', '5pixel-cod-for-woocommerce' );
				}
				return $data;
			},
			10,
			2
		);
	}

	/**
	 * "Settings" link in the plugin list.
	 *
	 * @param array $links Links.
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . WDOB_SLUG ) ) . '">' . esc_html__( 'Settings', '5pixel-cod-for-woocommerce' ) . '</a>' );
		return $links;
	}
}
