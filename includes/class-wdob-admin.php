<?php
/**
 * Settings page under 5pixel → Dobierka.
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin.
 */
class WDOB_Admin {

	const CAP = 'manage_woocommerce';

	/**
	 * Page hook.
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
		add_action( 'admin_post_wdob_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_wdob_tool', array( __CLASS__, 'tool' ) );
		add_action( 'admin_notices', array( __CLASS__, 'import_notice' ) );
		add_action( 'px5_enqueue_styles_' . WDOB_SLUG, array( __CLASS__, 'enqueue_hub_styles' ) );
		add_filter( 'woocommerce_gateway_method_description', array( __CLASS__, 'cod_description_link' ), 10, 2 );
	}

	/**
	 * Submenu under 5pixel.
	 */
	public static function menu() {
		self::$hook = (string) add_submenu_page(
			PX5_Hub::MENU_SLUG,
			__( '5pixel COD for WooCommerce', '5pixel-cod-for-woocommerce' ),
			__( 'Cash on delivery', '5pixel-cod-for-woocommerce' ),
			self::CAP,
			WDOB_SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Link from WooCommerce → Payments → Cash on delivery.
	 *
	 * @param string $description Description.
	 * @param object $gateway     Gateway.
	 */
	public static function cod_description_link( $description, $gateway ) {
		if ( is_object( $gateway ) && isset( $gateway->id ) && 'cod' === $gateway->id ) {
			$description .= ' <a href="' . esc_url( admin_url( 'admin.php?page=' . WDOB_SLUG ) ) . '">' . esc_html__( 'Fees and rules for cash on delivery', '5pixel-cod-for-woocommerce' ) . ' →</a>';
		}
		return $description;
	}

	/**
	 * WooCommerce → Settings → Payments → Cash on delivery: a box with a button to the plugin settings.
	 * Works on the React payments page (WooCommerce 9.6+) and on the classic settings form.
	 */
	private static function cod_settings_button() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only decides whether to load a script.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		if ( 'checkout' !== $tab || ! current_user_can( self::CAP ) ) {
			return;
		}
		$data = array(
			'url'    => admin_url( 'admin.php?page=' . WDOB_SLUG ),
			'title'  => __( 'Fees, restrictions and protection', '5pixel-cod-for-woocommerce' ),
			'text'   => __( 'Fees for each shipping method, rules when cash on delivery is hidden, e-mail verification and protection against uncollected parcels are set in the plugin 5pixel COD for WooCommerce.', '5pixel-cod-for-woocommerce' ),
			'button' => __( 'Set up cash on delivery rules', '5pixel-cod-for-woocommerce' ),
		);
		wp_register_script( 'wdob-cod-settings', '', array(), WDOB_VERSION, true );
		wp_enqueue_script( 'wdob-cod-settings' );
		wp_add_inline_script(
			'wdob-cod-settings',
			'window.wdobCod=' . wp_json_encode( $data ) . ';' . <<<'JS'
(function () {
	var d = window.wdobCod;
	function isCod() {
		var q = new URLSearchParams( location.search );
		return q.get( 'section' ) === 'cod' || /\/cod$/.test( q.get( 'path' ) || '' );
	}
	function box() {
		var wrap = document.createElement( 'div' );
		wrap.id = 'wdob-cod-box';
		wrap.style.cssText = 'display:flex;flex-wrap:wrap;align-items:center;gap:12px 20px;margin:16px 0;padding:16px 20px;background:#fff;border:1px solid #dcdcde;border-left:4px solid #eb6a48;';
		var txt = document.createElement( 'div' );
		txt.style.cssText = 'flex:1 1 320px;';
		var b = document.createElement( 'strong' );
		b.textContent = d.title;
		b.style.cssText = 'display:block;margin-bottom:4px;font-size:14px;';
		var p = document.createElement( 'span' );
		p.textContent = d.text;
		txt.appendChild( b );
		txt.appendChild( p );
		var a = document.createElement( 'a' );
		a.href = d.url;
		a.className = 'components-button is-primary button button-primary';
		a.textContent = d.button;
		wrap.appendChild( txt );
		wrap.appendChild( a );
		return wrap;
	}
	function place() {
		var old = document.getElementById( 'wdob-cod-box' );
		if ( ! isCod() ) {
			if ( old ) { old.remove(); }
			return;
		}
		if ( old ) { return; }
		var head = document.querySelector( '.settings-payments-offline__header' );
		if ( head && head.parentNode ) {
			head.parentNode.insertBefore( box(), head.nextSibling );
			return;
		}
		var field = document.getElementById( 'woocommerce_cod_enabled' );
		var table = field ? field.closest( 'table' ) : null;
		if ( table && table.parentNode ) {
			table.parentNode.insertBefore( box(), table );
		}
	}
	new MutationObserver( place ).observe( document.body, { childList: true, subtree: true } );
	place();
})();
JS
		);
	}

	/**
	 * Shared 5pixel CSS on the overview page.
	 */
	public static function enqueue_hub_styles() {
		PX5_Hub::enqueue_styles( WDOB_URL, wdob_asset_ver( 'assets/css/admin-5pixel.css' ) );
	}

	/**
	 * Tabs.
	 *
	 * @return array<string,string>
	 */
	public static function tabs() {
		return array(
			'general'  => __( 'General', '5pixel-cod-for-woocommerce' ),
			'fees'     => __( 'Fees', '5pixel-cod-for-woocommerce' ),
			'restrict' => __( 'Restrictions', '5pixel-cod-for-woocommerce' ),
			'verify'   => __( 'E-mail verification', '5pixel-cod-for-woocommerce' ),
			'protect'  => __( 'Protection', '5pixel-cod-for-woocommerce' ),
			'log'      => __( 'Decision log', '5pixel-cod-for-woocommerce' ),
			'stats'    => __( 'Statistics', '5pixel-cod-for-woocommerce' ),
			'tools'    => __( 'Tools', '5pixel-cod-for-woocommerce' ),
			'about'    => __( 'About', '5pixel-cod-for-woocommerce' ),
		);
	}

	/**
	 * Fields saved by each tab.
	 *
	 * @return array<string,string[]>
	 */
	private static function tab_fields() {
		return array(
			'general'  => array( 'enabled', 'hide_mode', 'reason_text', 'show_fee_title', 'fee_rounding', 'fee_incl_tax', 'convert_currency' ),
			'fees'     => array( 'ship_fees', 'ship_free_from', 'free_after_fees', 'admin_recalc', 'ship_label', 'ship_taxable', 'fee_rules' ),
			'restrict' => array( 'restrict_rules', 'product_message' ),
			'verify'   => array( 'verify_on', 'verify_expiry', 'verify_remember', 'verify_bind', 'verify_rules' ),
			'protect'  => array( 'history_on', 'refused_statuses', 'delivered_statuses', 'refused_restock', 'auto_refused_from', 'history_address', 'history_threshold', 'history_action', 'allow_rate', 'allow_streak', 'block_emails', 'block_phones', 'block_postcodes', 'block_message', 'notify_blocked', 'notify_email' ),
			'log'      => array( 'log_on', 'log_days' ),
			'tools'    => array( 'delete_data' ),
		);
	}

	/**
	 * Current tab.
	 */
	private static function current_tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( self::tabs()[ $tab ] ) ? $tab : 'general';
	}

	/**
	 * Assets.
	 *
	 * @param string $hook Admin hook.
	 */
	public static function enqueue( $hook ) {
		if ( 'woocommerce_page_wc-settings' === $hook ) {
			self::cod_settings_button();
			return;
		}
		if ( ! self::$hook || $hook !== self::$hook ) {
			return;
		}
		PX5_Hub::enqueue_styles( WDOB_URL, wdob_asset_ver( 'assets/css/admin-5pixel.css' ) );
		wp_enqueue_style( 'wdob-admin', WDOB_URL . 'assets/css/admin.css', array( 'px5-admin' ), wdob_asset_ver( 'assets/css/admin.css' ) );

		$tab = self::current_tab();
		if ( ! in_array( $tab, array( 'fees', 'restrict', 'verify', 'protect' ), true ) ) {
			return;
		}
		if ( wp_style_is( 'woocommerce_admin_styles', 'registered' ) ) {
			wp_enqueue_style( 'woocommerce_admin_styles' );
		}
		$deps = array( 'jquery', 'wp-i18n' );
		if ( wp_script_is( 'selectWoo', 'registered' ) ) {
			$deps[] = 'selectWoo';
		}
		wp_enqueue_script( 'wdob-admin', WDOB_URL . 'assets/js/admin.js', $deps, wdob_asset_ver( 'assets/js/admin.js' ), true );
		wp_set_script_translations( 'wdob-admin', '5pixel-cod-for-woocommerce' );
		wp_localize_script( 'wdob-admin', 'wdobAdmin', self::editor_data() );
	}

	/**
	 * Data for the rules editor.
	 *
	 * @return array
	 */
	private static function editor_data() {
		$types = WDOB_Conditions::types();
		$s     = WDOB_Settings::all();

		// Labels of selected products and users, so the editor can show names.
		$labels = array(
			'products' => array(),
			'users'    => array(),
		);
		foreach ( array( 'restrict_rules', 'fee_rules', 'verify_rules' ) as $key ) {
			foreach ( (array) $s[ $key ] as $rule ) {
				foreach ( (array) $rule['conds'] as $cond ) {
					if ( ! isset( $types[ $cond['type'] ]['input'] ) ) {
						continue;
					}
					$input = $types[ $cond['type'] ]['input'];
					foreach ( (array) $cond['values'] as $id ) {
						if ( 'products' === $input ) {
							$p = wc_get_product( (int) $id );
							if ( $p ) {
								$labels['products'][ $id ] = wp_strip_all_tags( $p->get_formatted_name() );
							}
						} elseif ( 'users' === $input ) {
							$u = get_userdata( (int) $id );
							if ( $u ) {
								$labels['users'][ $id ] = $u->display_name . ' (' . $u->user_email . ')';
							}
						}
					}
				}
			}
		}

		$tax_classes = array( '' => __( 'Standard', '5pixel-cod-for-woocommerce' ) );
		foreach ( WC_Tax::get_tax_classes() as $name ) {
			$tax_classes[ sanitize_title( $name ) ] = $name;
		}

		return array(
			'types'      => $types,
			'operators'  => WDOB_Conditions::operators(),
			'sources'    => self::sources(),
			'labels'     => $labels,
			'taxClasses' => $tax_classes,
			'currencies' => WDOB_Compat::currencies(),
			'base'       => WDOB_Compat::base_currency(),
			'weightUnit' => (string) get_option( 'woocommerce_weight_unit', 'kg' ),
			'tax'        => array(
				'on'      => wc_tax_enabled(),
				'incl'    => self::fees_incl_tax( $s ),
				'with'    => __( 'with tax', '5pixel-cod-for-woocommerce' ),
				'without' => __( 'without tax', '5pixel-cod-for-woocommerce' ),
				'none'    => __( 'not taxed', '5pixel-cod-for-woocommerce' ),
				'hint'    => self::tax_hint( $s ),
			),
			'ajax'       => admin_url( 'admin-ajax.php' ),
			'nonces'     => array(
				'products' => wp_create_nonce( 'search-products' ),
				'users'    => wp_create_nonce( 'search-customers' ),
			),
			'rules'      => array(
				'restrict' => $s['restrict_rules'],
				'fee'      => $s['fee_rules'],
				'verify'   => $s['verify_rules'],
			),
		);
	}

	/**
	 * Option lists for select conditions.
	 *
	 * @return array<string,array<string,string>>
	 */
	private static function sources() {
		$countries = WC()->countries->get_countries();
		$states    = array();
		foreach ( WC()->countries->get_states() as $cc => $list ) {
			if ( ! is_array( $list ) || ! isset( $countries[ $cc ] ) ) {
				continue;
			}
			foreach ( $list as $code => $name ) {
				$states[ $cc . ':' . $code ] = $countries[ $cc ] . ' – ' . $name;
			}
		}

		$zones   = array();
		$methods = array();
		foreach ( WC()->shipping()->get_shipping_methods() as $id => $method ) {
			$methods[ 'type:' . $id ] = sprintf(
				/* translators: %s: shipping method type */
				__( 'Any "%s"', '5pixel-cod-for-woocommerce' ),
				wp_strip_all_tags( $method->get_method_title() )
			);
		}
		$all_zones   = WC_Shipping_Zones::get_zones();
		$rest        = new WC_Shipping_Zone( 0 );
		$all_zones[] = array(
			'id'        => 0,
			'zone_name' => $rest->get_zone_name(),
		);
		foreach ( $all_zones as $zone_data ) {
			$zone_id           = (int) ( $zone_data['id'] ?? $zone_data['zone_id'] ?? 0 );
			$zone              = new WC_Shipping_Zone( $zone_id );
			$zones[ (string) $zone_id ] = $zone->get_zone_name();
			foreach ( $zone->get_shipping_methods() as $instance_id => $method ) {
				$methods[ $method->id . ':' . $instance_id ] = $zone->get_zone_name() . ' – ' . wp_strip_all_tags( $method->get_title() );
			}
		}

		$roles = array( 'guest' => __( 'Guest (not logged in)', '5pixel-cod-for-woocommerce' ) );
		foreach ( wp_roles()->get_names() as $key => $name ) {
			$roles[ $key ] = translate_user_role( $name );
		}

		$terms = static function ( $taxonomy ) {
			$out   = array();
			$items = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'number'     => 2000,
				)
			);
			if ( is_array( $items ) ) {
				foreach ( $items as $term ) {
					$out[ (string) $term->term_id ] = $term->name;
				}
			}
			return $out;
		};

		$currencies = array();
		$names      = get_woocommerce_currencies();
		foreach ( WDOB_Compat::currencies() as $code ) {
			$currencies[ $code ] = $code . ( isset( $names[ $code ] ) ? ' – ' . $names[ $code ] : '' );
		}

		return array(
			'countries'  => $countries,
			'states'     => $states,
			'zones'      => $zones,
			'methods'    => $methods,
			'roles'      => $roles,
			'categories' => $terms( 'product_cat' ),
			'tags'       => $terms( 'product_tag' ),
			'brands'     => WDOB_Compat::brand_taxonomy() ? $terms( WDOB_Compat::brand_taxonomy() ) : array(),
			'classes'    => $terms( 'product_shipping_class' ),
			'currencies' => $currencies,
			'languages'  => WDOB_Compat::languages(),
			'wvo_groups' => WDOB_Compat::wvo_groups(),
		);
	}

	/**
	 * Save a tab.
	 */
	public static function save() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', '5pixel-cod-for-woocommerce' ), 403 );
		}
		check_admin_referer( 'wdob_save' );
		$tab    = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : '';
		$fields = self::tab_fields();
		if ( ! isset( $fields[ $tab ] ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . WDOB_SLUG ) );
			exit;
		}
		$values = array();
		foreach ( $fields[ $tab ] as $key ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised in sanitize_field().
			$raw            = isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : '';
			$values[ $key ] = WDOB_Settings::sanitize_field( $key, $raw );
		}
		WDOB_Settings::update( $values );
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => WDOB_SLUG,
					'tab'     => $tab,
					'updated' => 1,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Tools (import, export, reset, history, log).
	 */
	public static function tool() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', '5pixel-cod-for-woocommerce' ), 403 );
		}
		check_admin_referer( 'wdob_tool' );
		$action = isset( $_POST['wdob_tool'] ) ? sanitize_key( wp_unslash( $_POST['wdob_tool'] ) ) : '';
		$tab    = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'tools';
		$msg    = '';
		$type   = 'success';

		switch ( $action ) {
			case 'export':
				nocache_headers();
				header( 'Content-Type: application/json; charset=utf-8' );
				header( 'Content-Disposition: attachment; filename=5pixel-cod-for-woocommerce-' . gmdate( 'Y-m-d' ) . '.json' );
				echo wp_json_encode( WDOB_Import::export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
				exit;

			case 'import':
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, sanitised field by field.
				$json = isset( $_POST['wdob_json'] ) ? wp_unslash( $_POST['wdob_json'] ) : '';
				if ( ! empty( $_FILES['wdob_file']['tmp_name'] ) && is_uploaded_file( $_FILES['wdob_file']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
					$json = (string) file_get_contents( $_FILES['wdob_file']['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.Security.ValidatedSanitizedInput
				}
				$count = WDOB_Import::import_json( (string) $json );
				if ( $count > 0 ) {
					/* translators: %d: number of settings */
					$msg = sprintf( __( 'Imported %d settings.', '5pixel-cod-for-woocommerce' ), $count );
				} else {
					$msg  = __( 'The file does not contain settings of this plugin.', '5pixel-cod-for-woocommerce' );
					$type = 'error';
				}
				break;

			case 'smartcod':
				$result = WDOB_Import::from_smart_cod();
				if ( $result ) {
					/* translators: 1: number of restriction rules, 2: number of fee rules */
					$msg = sprintf( __( 'Imported from Smart COD: %1$d restriction rules and %2$d fee rules. Check them and keep Smart COD deactivated.', '5pixel-cod-for-woocommerce' ), $result['restrict'], $result['fee'] );
				} else {
					$msg  = __( 'No Smart COD settings were found.', '5pixel-cod-for-woocommerce' );
					$type = 'error';
				}
				break;

			case 'dismiss_import':
				delete_option( 'wdob_import_offer' );
				update_option( 'wdob_import_done', 1, false );
				wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
				exit;

			case 'reset':
				delete_option( WDOB_Settings::OPTION );
				WDOB_Settings::flush();
				$msg = __( 'Settings were reset to defaults.', '5pixel-cod-for-woocommerce' );
				break;

			case 'rebuild':
				$count = WDOB_History::rebuild();
				/* translators: %d: number of orders */
				$msg = sprintf( _n( 'History recounted from %d order.', 'History recounted from %d orders.', $count, '5pixel-cod-for-woocommerce' ), $count );
				break;

			case 'clear_history':
				WDOB_History::clear();
				$msg = __( 'Delivery history was deleted.', '5pixel-cod-for-woocommerce' );
				break;

			case 'clear_log':
				WDOB_Log::clear();
				$msg = __( 'Decision log was deleted.', '5pixel-cod-for-woocommerce' );
				break;
		}
		set_transient( 'wdob_msg_' . get_current_user_id(), array( $type, $msg ), 60 );
		wp_safe_redirect(
			add_query_arg(
				array(
					'page' => WDOB_SLUG,
					'tab'  => isset( self::tabs()[ $tab ] ) ? $tab : 'tools',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Offer the import from Smart COD.
	 */
	public static function import_notice() {
		if ( ! get_option( 'wdob_import_offer' ) || ! current_user_can( self::CAP ) ) {
			return;
		}
		// Only on the Plugins screen and on the plugin's own page, never across the whole admin.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', self::$hook ), true ) ) {
			return;
		}
		?>
		<div class="notice notice-info">
			<p><strong><?php esc_html_e( '5pixel COD for WooCommerce', '5pixel-cod-for-woocommerce' ); ?>:</strong> <?php esc_html_e( 'We found settings of Smart COD for WooCommerce. You can import its fees and restrictions as rules.', '5pixel-cod-for-woocommerce' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0 0 10px;display:flex;gap:8px">
				<?php wp_nonce_field( 'wdob_tool' ); ?>
				<input type="hidden" name="action" value="wdob_tool">
				<input type="hidden" name="tab" value="tools">
				<button class="button button-primary" name="wdob_tool" value="smartcod"><?php esc_html_e( 'Import from Smart COD', '5pixel-cod-for-woocommerce' ); ?></button>
				<button class="button" name="wdob_tool" value="dismiss_import"><?php esc_html_e( 'Not now', '5pixel-cod-for-woocommerce' ); ?></button>
			</form>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Rendering                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Page.
	 */
	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$tab    = self::current_tab();
		$plugin = array(
			'slug'        => WDOB_SLUG,
			'name'        => __( '5pixel COD for WooCommerce', '5pixel-cod-for-woocommerce' ),
			'version'     => WDOB_VERSION,
			'docs_url'    => wdob_docs_url(),
			'support_url' => WDOB_SUPPORT_URL,
			'buy_url'     => WDOB_PAGE_URL,
		);
		echo '<div class="wrap px5 wdob">';
		PX5_Hub::render_header( $plugin );
		echo '<hr class="wp-header-end">';
		PX5_Hub::render_tabs( WDOB_SLUG, self::tabs(), $tab );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['updated'] ) ) {
			echo '<div class="px5-notice px5-notice--success" role="status"><p>' . esc_html__( 'Settings are saved.', '5pixel-cod-for-woocommerce' ) . '</p></div>';
		}
		$msg = get_transient( 'wdob_msg_' . get_current_user_id() );
		if ( is_array( $msg ) && ! empty( $msg[1] ) ) {
			delete_transient( 'wdob_msg_' . get_current_user_id() );
			echo '<div class="px5-notice px5-notice--' . esc_attr( 'error' === $msg[0] ? 'error' : 'success' ) . '" role="status"><p>' . esc_html( $msg[1] ) . '</p></div>';
		}
		if ( ! WDOB_Gateway::cod_enabled_global() && 'about' !== $tab ) {
			echo '<div class="px5-notice px5-notice--warning"><p>' . wp_kses_post(
				sprintf(
					/* translators: %s: link to WooCommerce payments */
					__( 'Cash on delivery is turned off in WooCommerce. Turn it on in %s, otherwise these rules have no effect.', '5pixel-cod-for-woocommerce' ),
					'<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout&section=cod' ) ) . '">' . esc_html__( 'WooCommerce → Settings → Payments', '5pixel-cod-for-woocommerce' ) . '</a>'
				)
			) . '</p></div>';
		}

		$s = WDOB_Settings::all();
		if ( isset( self::tab_fields()[ $tab ] ) && 'tools' !== $tab ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="wdob-form">';
			wp_nonce_field( 'wdob_save' );
			echo '<input type="hidden" name="action" value="wdob_save"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
			call_user_func( array( __CLASS__, 'tab_' . $tab ), $s );
			echo '<div class="px5-savebar"><button type="submit" class="px5-btn px5-btn--primary">' . esc_html__( 'Save changes', '5pixel-cod-for-woocommerce' ) . '</button></div>';
			echo '</form>';
		} else {
			call_user_func( array( __CLASS__, 'tab_' . $tab ), $s );
		}

		PX5_Hub::render_footer( $plugin );
		echo '</div>';
	}

	/**
	 * Card start.
	 *
	 * @param string $title Title.
	 * @param string $desc  Description.
	 * @param bool   $main  Main card (pixel corner).
	 */
	private static function card( $title, $desc = '', $main = false ) {
		echo '<section class="px5-card' . ( $main ? ' px5-card--main' : '' ) . '"><div class="px5-card__head"><h2 class="px5-card__title">' . esc_html( $title ) . '</h2>';
		if ( $desc ) {
			echo '<p class="px5-card__desc">' . esc_html( $desc ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Card end.
	 */
	private static function card_end() {
		echo '</section>';
	}

	/**
	 * Field row start.
	 *
	 * @param string $id    Field ID.
	 * @param string $label Label.
	 * @param string $help  Help.
	 */
	private static function row( $id, $label, $help = '' ) {
		echo '<div class="px5-field"><div class="px5-field__label"><label class="px5-label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		if ( $help ) {
			echo '<span class="px5-help">' . esc_html( $help ) . '</span>';
		}
		echo '</div><div class="px5-field__control">';
	}

	/**
	 * Field row end.
	 */
	private static function row_end() {
		echo '</div></div>';
	}

	/**
	 * Toggle.
	 *
	 * @param string $key   Setting.
	 * @param array  $s     Settings.
	 * @param string $label Label.
	 * @param string $help  Help.
	 */
	private static function toggle( $key, array $s, $label, $help = '' ) {
		self::row( 'wdob-' . $key, $label, $help );
		echo '<span class="px5-toggle"><input type="hidden" name="' . esc_attr( $key ) . '" value="0"><input type="checkbox" id="wdob-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="1"' . checked( ! empty( $s[ $key ] ), true, false ) . '><span class="px5-toggle__track" aria-hidden="true"></span></span>';
		self::row_end();
	}

	/**
	 * Text or number input.
	 *
	 * @param string $key   Setting.
	 * @param array  $s     Settings.
	 * @param string $label Label.
	 * @param string $help  Help.
	 * @param array  $attr  type, placeholder, class, suffix.
	 */
	private static function input( $key, array $s, $label, $help = '', array $attr = array() ) {
		self::row( 'wdob-' . $key, $label, $help );
		$type = $attr['type'] ?? 'text';
		printf(
			'<input type="%1$s" id="wdob-%2$s" name="%2$s" value="%3$s" class="px5-input %4$s"%5$s%6$s>',
			esc_attr( $type ),
			esc_attr( $key ),
			esc_attr( (string) $s[ $key ] ),
			esc_attr( $attr['class'] ?? '' ),
			isset( $attr['placeholder'] ) ? ' placeholder="' . esc_attr( $attr['placeholder'] ) . '"' : '',
			'number' === $type ? ' min="0" step="' . esc_attr( $attr['step'] ?? '1' ) . '"' : ''
		);
		if ( ! empty( $attr['suffix'] ) ) {
			echo ' <span class="px5-help">' . esc_html( $attr['suffix'] ) . '</span>';
		}
		self::row_end();
	}

	/**
	 * Textarea.
	 *
	 * @param string $key   Setting.
	 * @param array  $s     Settings.
	 * @param string $label Label.
	 * @param string $help  Help.
	 */
	private static function textarea( $key, array $s, $label, $help = '' ) {
		self::row( 'wdob-' . $key, $label, $help );
		echo '<textarea id="wdob-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" class="px5-input px5-mono" rows="4">' . esc_textarea( (string) $s[ $key ] ) . '</textarea>';
		self::row_end();
	}

	/**
	 * Select (single or multiple).
	 *
	 * @param string $key      Setting.
	 * @param array  $s        Settings.
	 * @param string $label    Label.
	 * @param array  $options  value => label.
	 * @param string $help     Help.
	 * @param bool   $multiple Multiple.
	 */
	private static function select( $key, array $s, $label, array $options, $help = '', $multiple = false ) {
		self::row( 'wdob-' . $key, $label, $help );
		$current = $multiple ? (array) $s[ $key ] : (string) $s[ $key ];
		echo '<select id="wdob-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . ( $multiple ? '[]" multiple class="px5-input wdob-multi"' : '" class="px5-input"' ) . '>';
		foreach ( $options as $value => $text ) {
			$sel = $multiple ? in_array( (string) $value, array_map( 'strval', $current ), true ) : (string) $value === $current;
			echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( $sel, true, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select>';
		self::row_end();
	}

	/**
	 * Rules editor (filled by admin.js).
	 *
	 * @param string $kind restrict|fee|verify.
	 * @param array  $s    Settings.
	 */
	private static function rules_editor( $kind, array $s ) {
		$key = $kind . '_rules';
		echo '<div class="wdob-rules" data-kind="' . esc_attr( $kind ) . '">';
		echo '<textarea name="' . esc_attr( $key ) . '" class="wdob-rules__data" hidden>' . esc_textarea( (string) wp_json_encode( $s[ $key ] ) ) . '</textarea>';
		echo '<div class="wdob-rules__list"></div>';
		echo '<p class="wdob-rules__empty px5-help">' . esc_html__( 'No rules yet.', '5pixel-cod-for-woocommerce' ) . '</p>';
		echo '<p><button type="button" class="px5-btn px5-btn--secondary wdob-rules__add">' . esc_html__( 'Add rule', '5pixel-cod-for-woocommerce' ) . '</button></p>';
		echo '<noscript><p class="px5-notice px5-notice--warning">' . esc_html__( 'The rules editor needs JavaScript.', '5pixel-cod-for-woocommerce' ) . '</p></noscript>';
		echo '</div>';
	}

	/* ------------------------------------------------------------------ */
	/* Tabs                                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * General.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_general( array $s ) {
		self::card( __( 'Cash on delivery rules', '5pixel-cod-for-woocommerce' ), __( 'The plugin extends the WooCommerce "Cash on delivery" payment method. Its name, description and order status stay in WooCommerce settings.', '5pixel-cod-for-woocommerce' ), true );
		self::toggle( 'enabled', $s, __( 'Apply rules', '5pixel-cod-for-woocommerce' ), __( 'Off = cash on delivery works as in plain WooCommerce.', '5pixel-cod-for-woocommerce' ) );
		self::select(
			'hide_mode',
			$s,
			__( 'When cash on delivery is not allowed', '5pixel-cod-for-woocommerce' ),
			array(
				'hide'   => __( 'Hide it', '5pixel-cod-for-woocommerce' ),
				'notice' => __( 'Hide it and show the reason under the payment methods', '5pixel-cod-for-woocommerce' ),
			)
		);
		self::input( 'reason_text', $s, __( 'General reason', '5pixel-cod-for-woocommerce' ), __( 'Used when the rule has no own message. Empty = default text.', '5pixel-cod-for-woocommerce' ), array( 'placeholder' => __( 'Cash on delivery is not available for this order. Please choose another payment method.', '5pixel-cod-for-woocommerce' ) ) );
		self::card_end();

		self::card( __( 'Fee display and calculation', '5pixel-cod-for-woocommerce' ), __( 'Applies to all fee rules.', '5pixel-cod-for-woocommerce' ) );
		self::toggle( 'show_fee_title', $s, __( 'Show the fee next to the payment name', '5pixel-cod-for-woocommerce' ), __( 'For example "Cash on delivery (+1.50 €)" in the classic checkout. The block checkout shows the fee in the order summary.', '5pixel-cod-for-woocommerce' ) );
		self::select(
			'fee_incl_tax',
			$s,
			__( 'Entered fees are', '5pixel-cod-for-woocommerce' ),
			array(
				/* translators: %s: with tax / without tax */
				'store' => sprintf( __( 'Like product prices in WooCommerce (now %s)', '5pixel-cod-for-woocommerce' ), wc_prices_include_tax() ? __( 'with tax', '5pixel-cod-for-woocommerce' ) : __( 'without tax', '5pixel-cod-for-woocommerce' ) ),
				'yes'   => __( 'Including tax', '5pixel-cod-for-woocommerce' ),
				'no'    => __( 'Excluding tax', '5pixel-cod-for-woocommerce' ),
			),
			__( 'Applies to every amount in the plugin: the shipping table, fee rules, minimum, maximum and extra amounts. Next to each amount you see whether it is with or without tax.', '5pixel-cod-for-woocommerce' )
		);
		self::select(
			'fee_rounding',
			$s,
			__( 'Round the fee up to', '5pixel-cod-for-woocommerce' ),
			array(
				'none' => __( 'Do not round', '5pixel-cod-for-woocommerce' ),
				'0.05' => '0.05',
				'0.1'  => '0.10',
				'0.5'  => '0.50',
				'1'    => '1',
				'5'    => '5',
				'10'   => '10',
			),
			__( 'Useful for percentage fees.', '5pixel-cod-for-woocommerce' )
		);
		self::toggle( 'convert_currency', $s, __( 'Convert amounts to other currencies', '5pixel-cod-for-woocommerce' ), __( 'With a multi-currency plugin, amounts without their own value for the currency are converted by its rate.', '5pixel-cod-for-woocommerce' ) );
		self::card_end();
	}

	/**
	 * Fees.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_fees( array $s ) {
		self::shipping_table( $s );

		self::card( __( 'Fee rules', '5pixel-cod-for-woocommerce' ), __( 'Rules are checked from the top. The first rule whose conditions all match sets the fee; fees are not added up. A rule without conditions applies to every order, put it last.', '5pixel-cod-for-woocommerce' ), true );
		self::rules_editor( 'fee', $s );
		echo '<p class="px5-hint">' . esc_html__( 'Example: "Free from 100 €" (Cart amount from 100, fee 0) above "General fee" (no conditions, 1.50).', '5pixel-cod-for-woocommerce' ) . '</p>';
		self::card_end();
	}

	/**
	 * Shipping methods of all zones: key (method:instance) => [zone, title].
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	private static function shipping_instances() {
		$out         = array();
		$all_zones   = WC_Shipping_Zones::get_zones();
		$all_zones[] = array( 'id' => 0 );
		foreach ( $all_zones as $zone_data ) {
			$zone = new WC_Shipping_Zone( (int) ( $zone_data['id'] ?? $zone_data['zone_id'] ?? 0 ) );
			foreach ( $zone->get_shipping_methods() as $instance_id => $method ) {
				$out[ $method->id . ':' . $instance_id ] = array( $zone->get_zone_name(), wp_strip_all_tags( $method->get_title() ) . ( 'yes' === $method->enabled ? '' : ' (' . __( 'off', '5pixel-cod-for-woocommerce' ) . ')' ) );
			}
		}
		return $out;
	}

	/**
	 * Whether entered fees include tax (same rule as WDOB_Engine::fee()).
	 *
	 * @param array $s Settings.
	 */
	private static function fees_incl_tax( array $s ) {
		return 'yes' === $s['fee_incl_tax'] || ( 'store' === $s['fee_incl_tax'] && wc_prices_include_tax() );
	}

	/**
	 * Short note for an amount: with tax / without tax / not taxed.
	 *
	 * @param array $s       Settings.
	 * @param bool  $taxable Whether the fee is taxable.
	 */
	private static function tax_note( array $s, $taxable ) {
		if ( ! wc_tax_enabled() || ! $taxable ) {
			return __( 'not taxed', '5pixel-cod-for-woocommerce' );
		}
		return self::fees_incl_tax( $s ) ? __( 'with tax', '5pixel-cod-for-woocommerce' ) : __( 'without tax', '5pixel-cod-for-woocommerce' );
	}

	/**
	 * One sentence under the amounts: how they are entered and where to change it.
	 *
	 * @param array $s Settings.
	 */
	private static function tax_hint( array $s ) {
		if ( ! wc_tax_enabled() ) {
			return __( 'Taxes are off in WooCommerce, the customer pays exactly the entered amount.', '5pixel-cod-for-woocommerce' );
		}
		return self::fees_incl_tax( $s )
			? __( 'Enter amounts with tax, the customer pays exactly this amount. Change it on the General tab (Entered fees are).', '5pixel-cod-for-woocommerce' )
			: __( 'Enter amounts without tax, tax is added at checkout. Change it on the General tab (Entered fees are).', '5pixel-cod-for-woocommerce' );
	}

	/**
	 * Table "Cash on delivery by shipping method".
	 *
	 * @param array $s Settings.
	 */
	private static function shipping_table( array $s ) {
		$methods = self::shipping_instances();
		$table   = (array) $s['ship_fees'];
		self::card( __( 'Cash on delivery by shipping method', '5pixel-cod-for-woocommerce' ), __( 'For each shipping method choose whether cash on delivery is offered and how much it costs. An empty fee = the fee rules below decide.', '5pixel-cod-for-woocommerce' ), true );
		if ( ! $methods ) {
			echo '<p class="px5-help">' . esc_html__( 'There are no shipping methods in WooCommerce → Settings → Shipping yet.', '5pixel-cod-for-woocommerce' ) . '</p>';
			self::card_end();
			return;
		}
		echo '<div class="wdob-table-wrap"><table class="wdob-table wdob-ship"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Shipping zone', '5pixel-cod-for-woocommerce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Shipping method', '5pixel-cod-for-woocommerce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Cash on delivery', '5pixel-cod-for-woocommerce' ) . '</th>';
		/* translators: 1: currency, 2: with tax / without tax / not taxed */
		echo '<th scope="col">' . esc_html( sprintf( __( 'Fee (%1$s, %2$s)', '5pixel-cod-for-woocommerce' ), WDOB_Compat::base_currency(), self::tax_note( $s, ! empty( $s['ship_taxable'] ) ) ) ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $methods as $key => $info ) {
			$row  = isset( $table[ $key ] ) && is_array( $table[ $key ] ) ? $table[ $key ] : array();
			$on   = ! isset( $row['on'] ) || ! empty( $row['on'] );
			$id   = 'wdob-ship-' . sanitize_html_class( str_replace( ':', '-', $key ) );
			$name = 'ship_fees[' . $key . ']';
			echo '<tr>';
			echo '<td>' . esc_html( $info[0] ) . '</td>';
			echo '<td><label for="' . esc_attr( $id ) . '">' . esc_html( $info[1] ) . '</label></td>';
			echo '<td><span class="px5-toggle"><input type="hidden" name="' . esc_attr( $name ) . '[on]" value="0"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '[on]" value="1"' . checked( $on, true, false ) . ' aria-label="' . esc_attr( sprintf( /* translators: %s: shipping method */ __( 'Cash on delivery for %s', '5pixel-cod-for-woocommerce' ), $info[1] ) ) . '"><span class="px5-toggle__track" aria-hidden="true"></span></span></td>';
			echo '<td><input type="text" inputmode="decimal" class="px5-input px5-input--short" name="' . esc_attr( $name ) . '[amount]" value="' . esc_attr( (string) ( $row['amount'] ?? '' ) ) . '" placeholder="' . esc_attr__( 'by rules', '5pixel-cod-for-woocommerce' ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: shipping method */ __( 'Fee for %s', '5pixel-cod-for-woocommerce' ), $info[1] ) ) . '"></td>';
			echo '</tr>';
		}
		echo '</tbody></table></div>';
		echo '<p class="px5-help">' . esc_html( self::tax_hint( $s ) ) . '</p>';
		self::input( 'ship_free_from', $s, __( 'No fee from', '5pixel-cod-for-woocommerce' ), __( 'Products with tax, in the store currency. Applies to the fees in this table. Empty = always charge.', '5pixel-cod-for-woocommerce' ), array( 'class' => 'px5-input--short', 'suffix' => WDOB_Compat::base_currency() ) );
		self::toggle( 'admin_recalc', $s, __( 'Fee in orders created by the shop', '5pixel-cod-for-woocommerce' ), __( 'In the order editor, the button "Recalculate" adds, updates or removes the cash on delivery fee by these rules. A fee you added by hand stays.', '5pixel-cod-for-woocommerce' ) );
		self::toggle( 'free_after_fees', $s, __( 'Subtract discounts added as fees', '5pixel-cod-for-woocommerce' ), __( 'Coupons are always subtracted. Turn on when a loyalty or reward plugin gives its discount as a negative fee, so the limit counts the price the customer really pays.', '5pixel-cod-for-woocommerce' ) );
		self::input( 'ship_label', $s, __( 'Name in the order', '5pixel-cod-for-woocommerce' ), '', array( 'placeholder' => __( 'Cash on delivery fee', '5pixel-cod-for-woocommerce' ) ) );
		self::toggle( 'ship_taxable', $s, __( 'Taxable', '5pixel-cod-for-woocommerce' ), __( 'Standard tax class. Whether the amounts include tax is set on the General tab.', '5pixel-cod-for-woocommerce' ) );
		self::card_end();
	}

	/**
	 * Restrictions.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_restrict( array $s ) {
		self::card( __( 'Restriction rules', '5pixel-cod-for-woocommerce' ), __( 'When all conditions of a rule match, cash on delivery is hidden. For alternatives (or) create more rules. The first matching rule gives the message.', '5pixel-cod-for-woocommerce' ), true );
		self::rules_editor( 'restrict', $s );
		echo '<p class="px5-hint">' . esc_html__( 'Tip: WooCommerce itself can limit cash on delivery to shipping methods (WooCommerce → Payments → Cash on delivery). Both work together.', '5pixel-cod-for-woocommerce' ) . '</p>';
		self::card_end();

		$count = WDOB_Product::count_off();
		self::card( __( 'Products without cash on delivery', '5pixel-cod-for-woocommerce' ), __( 'In the product edit (Product data → General) tick "Without cash on delivery". It also works in the bulk edit of products. When such a product is in the cart, cash on delivery is hidden.', '5pixel-cod-for-woocommerce' ) );
		/* translators: %d: number of products */
		echo '<p>' . esc_html( sprintf( _n( 'Cash on delivery is off for %d product.', 'Cash on delivery is off for %d products.', $count, '5pixel-cod-for-woocommerce' ), $count ) ) . '</p>';
		self::input( 'product_message', $s, __( 'Message for the customer', '5pixel-cod-for-woocommerce' ), __( 'Shown when "show the reason" is on (General tab).', '5pixel-cod-for-woocommerce' ), array( 'placeholder' => __( 'Cash on delivery is not available for some products in your cart. Please choose another payment method.', '5pixel-cod-for-woocommerce' ) ) );
		self::card_end();
	}

	/**
	 * E-mail verification.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_verify( array $s ) {
		self::card( __( 'E-mail verification', '5pixel-cod-for-woocommerce' ), __( 'Before a cash on delivery order the customer enters a code sent to their e-mail. It filters out fake addresses and orders by mistake. Customers do not need an account.', '5pixel-cod-for-woocommerce' ), true );
		self::toggle( 'verify_on', $s, __( 'Verify e-mails', '5pixel-cod-for-woocommerce' ), __( 'Only when a rule below matches. The delivery history can ask for verification on its own.', '5pixel-cod-for-woocommerce' ) );
		self::input( 'verify_expiry', $s, __( 'Code is valid for', '5pixel-cod-for-woocommerce' ), '', array( 'type' => 'number', 'class' => 'px5-input--short', 'suffix' => __( 'minutes', '5pixel-cod-for-woocommerce' ) ) );
		self::input( 'verify_remember', $s, __( 'Remember a verified e-mail for', '5pixel-cod-for-woocommerce' ), __( '0 = verify on every order.', '5pixel-cod-for-woocommerce' ), array( 'type' => 'number', 'class' => 'px5-input--short', 'suffix' => __( 'days', '5pixel-cod-for-woocommerce' ) ) );
		self::select(
			'verify_bind',
			$s,
			__( 'Where to remember it', '5pixel-cod-for-woocommerce' ),
			array(
				'account' => __( 'In the browser, and in the account of a logged-in customer (recommended)', '5pixel-cod-for-woocommerce' ),
				'browser' => __( 'Only in the browser where the customer confirmed it', '5pixel-cod-for-woocommerce' ),
				'email'   => __( 'For the e-mail on any device', '5pixel-cod-for-woocommerce' ),
			),
			__( '"For the e-mail" is the most convenient, but anyone who types a confirmed e-mail of someone else skips the code. In the browser the confirmation is kept in a cookie signed by your website, without the e-mail.', '5pixel-cod-for-woocommerce' )
		);
		self::card_end();

		self::card( __( 'When to verify', '5pixel-cod-for-woocommerce' ), __( 'Verification is required when any of these rules matches. A rule without conditions = always.', '5pixel-cod-for-woocommerce' ) );
		self::rules_editor( 'verify', $s );
		self::card_end();
	}

	/**
	 * Protection: delivery history and block list.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_protect( array $s ) {
		$statuses = wc_get_order_statuses();
		self::card( __( 'Delivery history', '5pixel-cod-for-woocommerce' ), __( 'The plugin counts collected and uncollected cash on delivery orders of each customer in your store (by e-mail, phone and delivery address, stored only as a hash). Nothing is sent outside your website.', '5pixel-cod-for-woocommerce' ), true );
		self::toggle( 'history_on', $s, __( 'Keep delivery history', '5pixel-cod-for-woocommerce' ) );
		self::select( 'refused_statuses', $s, __( 'Uncollected orders have status', '5pixel-cod-for-woocommerce' ), $statuses, __( 'The plugin adds the status "Uncollected COD". Mark returned parcels with it, also in bulk in the order list.', '5pixel-cod-for-woocommerce' ), true );
		self::select( 'delivered_statuses', $s, __( 'Collected orders have status', '5pixel-cod-for-woocommerce' ), $statuses, '', true );
		self::toggle( 'refused_restock', $s, __( 'Return stock of uncollected parcels', '5pixel-cod-for-woocommerce' ), __( 'When the order gets the status "Uncollected COD", the products go back in stock, like with a cancelled order.', '5pixel-cod-for-woocommerce' ) );
		self::select( 'auto_refused_from', $s, __( 'Change to "Uncollected COD" automatically from', '5pixel-cod-for-woocommerce' ), array_diff_key( $statuses, array( 'wc-' . WDOB_History::STATUS => 1 ) ), __( 'Statuses your carrier plugin sets for a returned parcel (e.g. "Returned"). Cash on delivery orders in such a status change to "Uncollected COD" by themselves. Empty = mark them yourself.', '5pixel-cod-for-woocommerce' ), true );
		self::toggle( 'history_address', $s, __( 'Recognise the customer by the delivery address too', '5pixel-cod-for-woocommerce' ), __( 'Street with the house number and the postcode, stored as a hash. Catches a customer who orders again with a new e-mail and phone. Members of one household share the history.', '5pixel-cod-for-woocommerce' ) );
		self::input( 'history_threshold', $s, __( 'Act after uncollected parcels', '5pixel-cod-for-woocommerce' ), __( '0 = only count, do nothing.', '5pixel-cod-for-woocommerce' ), array( 'type' => 'number', 'class' => 'px5-input--short' ) );
		self::select(
			'history_action',
			$s,
			__( 'Action', '5pixel-cod-for-woocommerce' ),
			array(
				'hide'    => __( 'Hide cash on delivery', '5pixel-cod-for-woocommerce' ),
				'verify'  => __( 'Verify the e-mail', '5pixel-cod-for-woocommerce' ),
			)
		);
		self::input( 'allow_rate', $s, __( 'Exception: success rate at least', '5pixel-cod-for-woocommerce' ), __( 'A customer who collected at least this share of parcels is not affected. Empty = no exception.', '5pixel-cod-for-woocommerce' ), array( 'class' => 'px5-input--short', 'suffix' => '%' ) );
		self::input( 'allow_streak', $s, __( 'Exception: collected in a row at least', '5pixel-cod-for-woocommerce' ), __( 'Number of collected parcels since the last uncollected one.', '5pixel-cod-for-woocommerce' ), array( 'type' => 'number', 'class' => 'px5-input--short' ) );
		self::card_end();

		self::card( __( 'Block list', '5pixel-cod-for-woocommerce' ), __( 'Cash on delivery is never offered to these customers.', '5pixel-cod-for-woocommerce' ) );
		self::textarea( 'block_emails', $s, __( 'E-mails', '5pixel-cod-for-woocommerce' ), __( 'One per line, *@domain.com for a whole domain.', '5pixel-cod-for-woocommerce' ) );
		self::textarea( 'block_phones', $s, __( 'Phones', '5pixel-cod-for-woocommerce' ), __( 'One per line, the last 9 digits are compared.', '5pixel-cod-for-woocommerce' ) );
		self::textarea( 'block_postcodes', $s, __( 'Postcodes', '5pixel-cod-for-woocommerce' ), __( 'One per line, ranges 81101...83199 and wildcard * work.', '5pixel-cod-for-woocommerce' ) );
		self::input( 'block_message', $s, __( 'Message for the customer', '5pixel-cod-for-woocommerce' ), __( 'Used for the block list and the delivery history. Keep it neutral.', '5pixel-cod-for-woocommerce' ), array( 'placeholder' => __( 'Cash on delivery is not available for this order. Please choose another payment method.', '5pixel-cod-for-woocommerce' ) ) );
		self::card_end();

		self::card( __( 'E-mail to the shop', '5pixel-cod-for-woocommerce' ), __( 'When a customer from the block list or with bad delivery history tries to order with cash on delivery. At most one e-mail an hour per customer.', '5pixel-cod-for-woocommerce' ) );
		self::toggle( 'notify_blocked', $s, __( 'Send an e-mail', '5pixel-cod-for-woocommerce' ) );
		self::input( 'notify_email', $s, __( 'Send to', '5pixel-cod-for-woocommerce' ), __( 'Separate more addresses with commas. Empty = the website administrator e-mail.', '5pixel-cod-for-woocommerce' ), array( 'placeholder' => (string) get_option( 'admin_email' ) ) );
		self::card_end();
	}

	/**
	 * Decision log.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_log( array $s ) {
		self::card( __( 'Decision log', '5pixel-cod-for-woocommerce' ), __( 'Which rule or check decided about cash on delivery. Records without personal data, deleted automatically.', '5pixel-cod-for-woocommerce' ), true );
		self::toggle( 'log_on', $s, __( 'Log decisions', '5pixel-cod-for-woocommerce' ) );
		self::input( 'log_days', $s, __( 'Keep for', '5pixel-cod-for-woocommerce' ), '', array( 'type' => 'number', 'class' => 'px5-input--short', 'suffix' => __( 'days', '5pixel-cod-for-woocommerce' ) ) );
		self::card_end();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$result = isset( $_GET['result'] ) ? sanitize_key( wp_unslash( $_GET['result'] ) ) : '';
		$orders = ! empty( $_GET['orders'] );
		$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		$data  = WDOB_Log::query(
			array(
				'result' => $result,
				'orders' => $orders,
				'page'   => $page,
			)
		);
		$names = self::rule_names();
		$base  = admin_url( 'admin.php?page=' . WDOB_SLUG . '&tab=log' );

		echo '<section class="px5-card"><div class="px5-card__head"><h2 class="px5-card__title">' . esc_html__( 'Latest decisions', '5pixel-cod-for-woocommerce' ) . '</h2></div>';
		echo '<p class="wdob-filter">';
		$filters = array(
			''       => __( 'All', '5pixel-cod-for-woocommerce' ),
			'hidden' => __( 'Not allowed', '5pixel-cod-for-woocommerce' ),
			'shown'  => __( 'Allowed', '5pixel-cod-for-woocommerce' ),
		);
		foreach ( $filters as $key => $label ) {
			$url = $key ? add_query_arg( 'result', $key, $base ) : $base;
			echo '<a href="' . esc_url( $orders ? add_query_arg( 'orders', 1, $url ) : $url ) . '"' . ( $key === $result ? ' aria-current="true" class="is-active"' : '' ) . '>' . esc_html( $label ) . '</a> ';
		}
		echo '· <a href="' . esc_url( add_query_arg( 'orders', $orders ? 0 : 1, $result ? add_query_arg( 'result', $result, $base ) : $base ) ) . '">' . esc_html( $orders ? __( 'Show all checks', '5pixel-cod-for-woocommerce' ) : __( 'Only orders', '5pixel-cod-for-woocommerce' ) ) . '</a></p>';

		if ( ! $data['rows'] ) {
			echo '<p class="px5-help">' . esc_html__( 'No records yet.', '5pixel-cod-for-woocommerce' ) . '</p>';
		} else {
			echo '<div class="wdob-table-wrap"><table class="wdob-table"><thead><tr>';
			foreach ( array( __( 'Time', '5pixel-cod-for-woocommerce' ), __( 'Order', '5pixel-cod-for-woocommerce' ), __( 'Result', '5pixel-cod-for-woocommerce' ), __( 'Decided by', '5pixel-cod-for-woocommerce' ), __( 'Fee', '5pixel-cod-for-woocommerce' ), __( 'Details', '5pixel-cod-for-woocommerce' ) ) as $th ) {
				echo '<th scope="col">' . esc_html( $th ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $data['rows'] as $row ) {
				$details = json_decode( (string) $row['details'], true );
				$details = is_array( $details ) ? $details : array();
				$order   = (int) $row['order_id'] ? wc_get_order( (int) $row['order_id'] ) : null;
				echo '<tr>';
				echo '<td class="px5-mono">' . esc_html( get_date_from_gmt( $row['created'], 'd.m.Y H:i:s' ) ) . '</td>';
				echo '<td>' . ( $order ? '<a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . esc_html( $order->get_order_number() ) . '</a>' : '–' ) . '</td>';
				echo '<td>' . ( (int) $row['available'] ? '<span class="wdob-yes">' . esc_html__( 'Allowed', '5pixel-cod-for-woocommerce' ) . '</span>' : '<span class="wdob-no">' . esc_html__( 'Not allowed', '5pixel-cod-for-woocommerce' ) . '</span>' ) . ( (int) $row['verify'] ? ' · ' . esc_html__( 'verify e-mail', '5pixel-cod-for-woocommerce' ) : '' ) . '</td>';
				echo '<td>' . esc_html( self::source_label( (string) $row['source'], $names ) ) . '</td>';
				echo '<td class="px5-mono">' . ( (float) $row['fee'] > 0 ? esc_html( wc_format_localized_price( $row['fee'] ) . ' ' . $row['currency'] ) : '–' ) . '</td>';
				$parts = array();
				if ( ! empty( $details['country'] ) ) {
					$parts[] = $details['country'];
				}
				if ( ! empty( $details['methods'] ) ) {
					$parts[] = implode( ', ', (array) $details['methods'] );
				}
				if ( isset( $details['total'] ) ) {
					/* translators: %s: amount */
					$parts[] = sprintf( __( 'total %s', '5pixel-cod-for-woocommerce' ), wc_format_localized_price( (string) $details['total'] ) );
				}
				if ( ! empty( $details['retry'] ) ) {
					$parts[] = __( 'payment retry', '5pixel-cod-for-woocommerce' );
				}
				if ( ! empty( $details['verified'] ) ) {
					$parts[] = __( 'e-mail verified', '5pixel-cod-for-woocommerce' );
				}
				echo '<td class="wdob-details">' . esc_html( implode( ' · ', $parts ) ) . '</td>';
				echo '</tr>';
			}
			echo '</tbody></table></div>';
			$pages = (int) ceil( $data['total'] / 50 );
			if ( $pages > 1 ) {
				echo '<p class="wdob-pages">';
				for ( $i = 1; $i <= min( $pages, 20 ); $i++ ) {
					echo $i === $page ? '<strong>' . (int) $i . '</strong> ' : '<a href="' . esc_url( add_query_arg( 'paged', $i ) ) . '">' . (int) $i . '</a> ';
				}
				echo '</p>';
			}
		}
		echo '</section>';
	}

	/**
	 * Rule names by id.
	 *
	 * @return array<string,string>
	 */
	private static function rule_names() {
		$names = array();
		foreach ( (array) wdob_opt( 'restrict_rules', array() ) as $i => $rule ) {
			/* translators: %d: rule number */
			$names[ $rule['id'] ] = '' !== $rule['name'] ? $rule['name'] : sprintf( __( 'Rule %d', '5pixel-cod-for-woocommerce' ), $i + 1 );
		}
		return $names;
	}

	/**
	 * Readable source of a decision.
	 *
	 * @param string $source Source.
	 * @param array  $names  Rule names.
	 */
	private static function source_label( $source, array $names ) {
		if ( '' === $source ) {
			return __( 'No restriction', '5pixel-cod-for-woocommerce' );
		}
		if ( 'blocklist' === $source ) {
			return __( 'Block list', '5pixel-cod-for-woocommerce' );
		}
		if ( 'history' === $source ) {
			return __( 'Delivery history', '5pixel-cod-for-woocommerce' );
		}
		if ( 'shipping' === $source ) {
			return __( 'Shipping method without cash on delivery', '5pixel-cod-for-woocommerce' );
		}
		if ( 'product' === $source ) {
			return __( 'Product without cash on delivery', '5pixel-cod-for-woocommerce' );
		}
		if ( 0 === strpos( $source, 'rule:' ) ) {
			$id = substr( $source, 5 );
			/* translators: %s: rule name */
			return sprintf( __( 'Rule: %s', '5pixel-cod-for-woocommerce' ), $names[ $id ] ?? $id );
		}
		return $source;
	}

	/**
	 * Statistics.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_stats( array $s ) {
		$periods = WDOB_Stats::periods();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$period = isset( $_GET['period'] ) ? sanitize_key( wp_unslash( $_GET['period'] ) ) : '30d';
		$period = isset( $periods[ $period ] ) ? $period : '30d';
		list( $from, $to ) = WDOB_Stats::range( $period );
		$sum      = WDOB_Stats::summary( WDOB_Stats::rows( $from, $to ) );
		$attempts = WDOB_Stats::refused_attempts( $from, $to );
		$base     = admin_url( 'admin.php?page=' . WDOB_SLUG . '&tab=stats' );

		self::card( __( 'Cash on delivery in numbers', '5pixel-cod-for-woocommerce' ), __( 'From the orders of your store. Pending and failed orders are not counted.', '5pixel-cod-for-woocommerce' ), true );
		echo '<p class="wdob-filter">';
		foreach ( $periods as $key => $label ) {
			echo '<a href="' . esc_url( add_query_arg( 'period', $key, $base ) ) . '"' . ( $key === $period ? ' aria-current="true" class="is-active"' : '' ) . '>' . esc_html( $label ) . '</a> ';
		}
		echo '</p>';
		$tiles = array(
			array( __( 'Orders', '5pixel-cod-for-woocommerce' ), number_format_i18n( $sum['orders'] ), '' ),
			array(
				__( 'Cash on delivery orders', '5pixel-cod-for-woocommerce' ),
				number_format_i18n( $sum['cod'] ),
				/* translators: %s: percentage */
				sprintf( __( '%s of all orders', '5pixel-cod-for-woocommerce' ), number_format_i18n( $sum['share'], 1 ) . ' %' ),
			),
			array(
				__( 'Uncollected parcels', '5pixel-cod-for-woocommerce' ),
				null === $sum['refused_rate'] ? '–' : number_format_i18n( $sum['refused_rate'], 1 ) . ' %',
				/* translators: 1: collected parcels, 2: uncollected parcels */
				sprintf( __( '%1$d collected, %2$d uncollected', '5pixel-cod-for-woocommerce' ), $sum['delivered'], $sum['refused'] ),
			),
			array( __( 'Cash on delivery fees', '5pixel-cod-for-woocommerce' ), WDOB_Stats::money( $sum['fees'] ), __( 'without uncollected, cancelled and refunded orders', '5pixel-cod-for-woocommerce' ) ),
			array( __( 'Value of cash on delivery orders', '5pixel-cod-for-woocommerce' ), WDOB_Stats::money( $sum['cod_value'] ), __( 'with tax and shipping', '5pixel-cod-for-woocommerce' ) ),
			array(
				__( 'Not allowed at checkout', '5pixel-cod-for-woocommerce' ),
				number_format_i18n( $attempts ),
				/* translators: %d: days */
				sprintf( __( 'attempts to order with cash on delivery, from the decision log (kept %d days)', '5pixel-cod-for-woocommerce' ), (int) $s['log_days'] ),
			),
		);
		echo '<div class="wdob-tiles">';
		foreach ( $tiles as $tile ) {
			echo '<div class="wdob-tile"><span class="wdob-tile__label">' . esc_html( $tile[0] ) . '</span><strong class="wdob-tile__value px5-mono">' . esc_html( $tile[1] ) . '</strong>' . ( '' !== $tile[2] ? '<span class="wdob-tile__note">' . esc_html( $tile[2] ) . '</span>' : '' ) . '</div>';
		}
		echo '</div>';
		self::card_end();

		list( $from12, $to12 ) = WDOB_Stats::range( '12m' );
		$rows12                = WDOB_Stats::rows( $from12, $to12 );
		self::card( __( 'By month', '5pixel-cod-for-woocommerce' ), __( 'Last 12 months. Uncollected share = uncollected of all finished cash on delivery orders (collected + uncollected).', '5pixel-cod-for-woocommerce' ) );
		echo '<div class="wdob-table-wrap"><table class="wdob-table"><thead><tr>';
		foreach ( array( __( 'Month', '5pixel-cod-for-woocommerce' ), __( 'Orders', '5pixel-cod-for-woocommerce' ), __( 'Cash on delivery', '5pixel-cod-for-woocommerce' ), __( 'Share', '5pixel-cod-for-woocommerce' ), __( 'Collected', '5pixel-cod-for-woocommerce' ), __( 'Uncollected', '5pixel-cod-for-woocommerce' ), __( 'Uncollected share', '5pixel-cod-for-woocommerce' ), __( 'Fees', '5pixel-cod-for-woocommerce' ) ) as $th ) {
			echo '<th scope="col">' . esc_html( $th ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$month = new DateTimeImmutable( 'first day of this month', new DateTimeZone( 'UTC' ) );
		for ( $i = 0; $i < 12; $i++ ) {
			$m   = $month->modify( '-' . $i . ' months' );
			$row = WDOB_Stats::summary( $rows12, $m->format( 'Y-m' ) );
			echo '<tr>';
			echo '<td>' . esc_html( date_i18n( 'F Y', $m->getTimestamp() + DAY_IN_SECONDS ) ) . '</td>';
			echo '<td class="px5-mono">' . esc_html( number_format_i18n( $row['orders'] ) ) . '</td>';
			echo '<td class="px5-mono">' . esc_html( number_format_i18n( $row['cod'] ) ) . '</td>';
			echo '<td class="px5-mono">' . esc_html( $row['orders'] ? number_format_i18n( $row['share'], 1 ) . ' %' : '–' ) . '</td>';
			echo '<td class="px5-mono">' . esc_html( number_format_i18n( $row['delivered'] ) ) . '</td>';
			echo '<td class="px5-mono">' . esc_html( number_format_i18n( $row['refused'] ) ) . '</td>';
			echo '<td class="px5-mono">' . esc_html( null === $row['refused_rate'] ? '–' : number_format_i18n( $row['refused_rate'], 1 ) . ' %' ) . '</td>';
			echo '<td class="px5-mono">' . esc_html( WDOB_Stats::money( $row['fees'] ) ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table></div>';
		echo '<p class="px5-hint">' . esc_html__( 'Collected and uncollected orders follow the statuses on the Protection tab. Numbers are refreshed every 10 minutes.', '5pixel-cod-for-woocommerce' ) . '</p>';
		self::card_end();
	}


	/**
	 * Tools.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_tools( array $s ) {
		$form = static function ( $tool, $label, $class = 'px5-btn--secondary', $confirm = '' ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="wdob-inline"' . ( $confirm ? ' onsubmit="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ')"' : '' ) . '>';
			wp_nonce_field( 'wdob_tool' );
			echo '<input type="hidden" name="action" value="wdob_tool"><input type="hidden" name="tab" value="tools">';
			echo '<button type="submit" name="wdob_tool" value="' . esc_attr( $tool ) . '" class="px5-btn ' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
		};

		$cod = get_option( 'woocommerce_cod_settings', array() );
		self::card( __( 'Import from Smart COD', '5pixel-cod-for-woocommerce' ), __( 'Converts the fee and restrictions of Smart COD for WooCommerce into rules of this plugin. Existing rules stay, imported ones are added at the end.', '5pixel-cod-for-woocommerce' ), true );
		if ( is_array( $cod ) && ( isset( $cod['restriction_settings'] ) || isset( $cod['extra_fee'] ) ) ) {
			$form( 'smartcod', __( 'Import from Smart COD', '5pixel-cod-for-woocommerce' ), 'px5-btn--primary' );
		} else {
			echo '<p class="px5-help">' . esc_html__( 'No Smart COD settings were found on this website.', '5pixel-cod-for-woocommerce' ) . '</p>';
		}
		self::card_end();

		self::card( __( 'Export and import', '5pixel-cod-for-woocommerce' ), __( 'Move the settings to another website as a JSON file.', '5pixel-cod-for-woocommerce' ) );
		echo '<div class="px5-actions">';
		$form( 'export', __( 'Download settings', '5pixel-cod-for-woocommerce' ) );
		echo '</div>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="wdob-import">';
		wp_nonce_field( 'wdob_tool' );
		echo '<input type="hidden" name="action" value="wdob_tool"><input type="hidden" name="tab" value="tools">';
		echo '<p><label class="px5-label" for="wdob-file">' . esc_html__( 'Settings file', '5pixel-cod-for-woocommerce' ) . '</label><br><input type="file" id="wdob-file" name="wdob_file" accept=".json,application/json"></p>';
		echo '<p><label class="px5-label" for="wdob-json">' . esc_html__( 'Or paste the JSON', '5pixel-cod-for-woocommerce' ) . '</label><textarea id="wdob-json" name="wdob_json" class="px5-input px5-mono" rows="4"></textarea></p>';
		echo '<button type="submit" name="wdob_tool" value="import" class="px5-btn px5-btn--secondary">' . esc_html__( 'Import settings', '5pixel-cod-for-woocommerce' ) . '</button></form>';
		self::card_end();

		self::card( __( 'Delivery history and log', '5pixel-cod-for-woocommerce' ) );
		/* translators: %d: number of customers */
		echo '<p>' . esc_html( sprintf( _n( 'The history knows %d customer.', 'The history knows %d customers.', WDOB_History::count_customers(), '5pixel-cod-for-woocommerce' ), WDOB_History::count_customers() ) ) . '</p>';
		echo '<div class="px5-actions">';
		$form( 'rebuild', __( 'Recount history from orders', '5pixel-cod-for-woocommerce' ) );
		$form( 'clear_history', __( 'Delete history', '5pixel-cod-for-woocommerce' ), 'px5-btn--danger', __( 'Delete the whole delivery history? This cannot be undone.', '5pixel-cod-for-woocommerce' ) );
		$form( 'clear_log', __( 'Delete log', '5pixel-cod-for-woocommerce' ), 'px5-btn--danger', __( 'Delete the whole decision log?', '5pixel-cod-for-woocommerce' ) );
		echo '</div>';
		self::card_end();

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'wdob_save' );
		echo '<input type="hidden" name="action" value="wdob_save"><input type="hidden" name="tab" value="tools">';
		self::card( __( 'Uninstall', '5pixel-cod-for-woocommerce' ) );
		self::toggle( 'delete_data', $s, __( 'Delete data when the plugin is deleted', '5pixel-cod-for-woocommerce' ), __( 'Settings, delivery history, log and the "Without cash on delivery" mark of products. Orders and their fees stay.', '5pixel-cod-for-woocommerce' ) );
		echo '<div class="px5-actions" style="margin-top:12px"><button type="submit" class="px5-btn px5-btn--primary">' . esc_html__( 'Save changes', '5pixel-cod-for-woocommerce' ) . '</button></div>';
		self::card_end();
		echo '</form>';

		self::card( __( 'Reset', '5pixel-cod-for-woocommerce' ) );
		$form( 'reset', __( 'Reset all settings', '5pixel-cod-for-woocommerce' ), 'px5-btn--danger', __( 'Reset all settings and rules to defaults?', '5pixel-cod-for-woocommerce' ) );
		self::card_end();
	}

	/**
	 * About.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_about( array $s ) {
		self::card( __( '5pixel COD for WooCommerce', '5pixel-cod-for-woocommerce' ), __( 'Free plugin by 5pixel for cash on delivery in WooCommerce.', '5pixel-cod-for-woocommerce' ), true );
		echo '<dl class="px5-meta">';
		echo '<dt>' . esc_html__( 'Version', '5pixel-cod-for-woocommerce' ) . '</dt><dd class="px5-mono">' . esc_html( WDOB_VERSION ) . '</dd>';
		echo '<dt>' . esc_html__( 'Checkout', '5pixel-cod-for-woocommerce' ) . '</dt><dd>' . esc_html__( 'Classic and block checkout, order-pay page', '5pixel-cod-for-woocommerce' ) . '</dd>';
		echo '<dt>' . esc_html__( 'Shortcode', '5pixel-cod-for-woocommerce' ) . '</dt><dd><code>[wdob_info]</code> <code>[wdob_info show="fee"]</code> <code>[wdob_info product="123"]</code></dd>';
		echo '<dt>' . esc_html__( 'Block and widget', '5pixel-cod-for-woocommerce' ) . '</dt><dd>' . esc_html__( '"Cash on delivery info" in Gutenberg and Elementor', '5pixel-cod-for-woocommerce' ) . '</dd>';
		echo '<dt>' . esc_html__( 'Works with', '5pixel-cod-for-woocommerce' ) . '</dt><dd>' . esc_html( 'Elementor, Gutenberg, Polylang, WPML, TranslatePress, Yoast SEO, Rank Math, WP Rocket, LiteSpeed Cache, Contact Form 7, WooCommerce Subscriptions, Packeta, SuperFaktúra, JetWooBuilder, LatePoint, Dokan, WCFM, CURCY, WOOCS, Aelia' ) . '</dd>';
		echo '<dt>' . esc_html__( 'Privacy', '5pixel-cod-for-woocommerce' ) . '</dt><dd>' . esc_html__( 'No data leaves your website. E-mails and phones in the history are stored only as hashes.', '5pixel-cod-for-woocommerce' ) . '</dd>';
		echo '</dl>';
		self::card_end();
	}
}
