<?php
/**
 * Shared "5pixel" admin menu, overview page and page chrome.
 *
 * Every 5pixel plugin ships an identical copy of this file. Whichever copy
 * loads first defines the class; the others reuse it. Plugins register
 * themselves through the shared `px5_plugins` filter, so the overview works
 * no matter which plugin is active.
 *
 * Keep the public API stable: register(), license(), render_header(),
 * render_tabs(), render_footer(), enqueue_styles().
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'PX5_Hub' ) ) :

	/**
	 * 5pixel hub.
	 */
	final class PX5_Hub {

		const MENU_SLUG = '5pixel';
		const API       = 2;
		/** Submenu item that opens the plugin catalogue on 5pixel.sk in a new tab. */
		const ALL_SLUG  = 'px5-all-plugins';

		/**
		 * Plugins registered by this copy.
		 *
		 * @var array<string,array>
		 */
		private static $local = array();

		/**
		 * Hooks added?
		 *
		 * @var bool
		 */
		private static $booted = false;

		/**
		 * Register a 5pixel plugin.
		 *
		 * @param array $plugin slug, name, version, description, settings_url, docs_url, buy_url,
		 *                      type ('paid'|'free'), license_label (paid only), plugin_url (free only, plugin page on 5pixel.sk),
		 *                      wporg_url (free only, when the plugin is on WordPress.org).
		 */
		public static function register( array $plugin ) {
			if ( empty( $plugin['slug'] ) ) {
				return;
			}
			self::$local[ $plugin['slug'] ] = wp_parse_args(
				$plugin,
				array(
					'name'          => $plugin['slug'],
					'version'       => '',
					'description'   => '',
					'settings_url'  => '',
					'docs_url'      => 'https://5pixel.sk/klientska-zona/poziadavky',
					'buy_url'       => 'https://5pixel.sk',
					'type'          => 'paid',
					'license_label' => '',
					'plugin_url'    => '',
					'wporg_url'     => '',
				)
			);

			$add = static function ( $plugins ) use ( $plugin ) {
				$plugins[ $plugin['slug'] ] = self::$local[ $plugin['slug'] ];
				return $plugins;
			};
			// Overview list. The older filter stays so older copies of this class still list the plugin.
			add_filter( 'px5_installed_plugins', $add );
			add_filter( 'px5_plugins', $add );

			if ( ! self::$booted ) {
				self::$booted = true;
				add_action( 'admin_menu', array( __CLASS__, 'menu' ), 9 );
				// Late priority: the link is always the last item, below the settings of every 5pixel plugin.
				add_action( 'admin_menu', array( __CLASS__, 'all_plugins_menu' ), 999 );
				add_action( 'admin_footer', array( __CLASS__, 'all_plugins_script' ) );
			}
		}

		/**
		 * All registered 5pixel plugins (from every copy of the hub).
		 *
		 * @return array<string,array>
		 */
		public static function plugins() {
			// Older 5pixel plugins register through px5_plugins only; newer ones through both filters.
			$plugins = array_merge(
				(array) apply_filters( 'px5_plugins', array() ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- shared hook of the 5pixel admin menu used by all 5pixel plugins.
				(array) apply_filters( 'px5_installed_plugins', array() ) // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- shared hook of the 5pixel admin menu used by all 5pixel plugins.
			);
			foreach ( $plugins as $slug => $plugin ) {
				if ( ! is_array( $plugin ) ) {
					unset( $plugins[ $slug ] );
					continue;
				}
				$plugin = wp_parse_args(
					$plugin,
					array(
						'slug'          => (string) $slug,
						'name'          => (string) $slug,
						'version'       => '',
						'description'   => '',
						'settings_url'  => '',
						'buy_url'       => 'https://5pixel.sk',
						'license_label' => '',
						'plugin_url'    => '',
						'wporg_url'     => '',
					)
				);
				// A plugin without a type comes from an older version of a paid 5pixel plugin.
				$plugin['type']   = ( isset( $plugin['type'] ) && 'free' === $plugin['type'] ) ? 'free' : 'paid';
				$plugins[ $slug ] = $plugin;
			}
			uasort(
				$plugins,
				static function ( $a, $b ) {
					return strcasecmp( $a['name'], $b['name'] );
				}
			);
			return $plugins;
		}

		/**
		 * Create the top level menu if no other 5pixel plugin did.
		 */
		public static function menu() {
			global $admin_page_hooks;
			if ( ! empty( $admin_page_hooks[ self::MENU_SLUG ] ) ) {
				return;
			}
			add_menu_page(
				'5pixel',
				'5pixel',
				'manage_options',
				self::MENU_SLUG,
				array( __CLASS__, 'render_overview' ),
				self::icon(),
				58
			);
			add_submenu_page(
				self::MENU_SLUG,
				__( '5pixel plugins', '5pixel-cod-for-woocommerce' ),
				__( 'Overview', '5pixel-cod-for-woocommerce' ),
				'manage_options',
				self::MENU_SLUG,
				array( __CLASS__, 'render_overview' )
			);
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_overview' ) );
		}

		/**
		 * Address of the plugin catalogue on the web.
		 */
		public static function all_plugins_url() {
			return (string) apply_filters( 'px5_all_plugins_url', 'https://5pixel.sk/wp-pluginy' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- shared hook of the 5pixel admin menu used by all 5pixel plugins.
		}

		/**
		 * "All plugins" – last item of the 5pixel menu, added only once even when
		 * several 5pixel plugins (and several copies of this class) are active.
		 */
		public static function all_plugins_menu() {
			global $submenu;
			if ( empty( $submenu[ self::MENU_SLUG ] ) ) {
				return;
			}
			$url = self::all_plugins_url();
			// Direct visit of admin.php?page=px5-all-plugins: the menu item points to the website, so WordPress
			// would refuse the page as unknown. Redirect here, before it checks access to the page.
			$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only a redirect, no data is changed.
			if ( self::ALL_SLUG === $page && current_user_can( 'manage_options' ) ) {
				wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect -- fixed external address.
				exit;
			}
			foreach ( $submenu[ self::MENU_SLUG ] as $item ) {
				if ( isset( $item[2] ) && ( self::ALL_SLUG === $item[2] || $url === $item[2] ) ) {
					return;
				}
			}
			$hook = add_submenu_page(
				self::MENU_SLUG,
				__( 'All plugins', '5pixel-cod-for-woocommerce' ),
				esc_html__( 'All plugins', '5pixel-cod-for-woocommerce' ) . ' <span aria-hidden="true">↗</span>',
				'manage_options',
				self::ALL_SLUG,
				'__return_null'
			);
			if ( $hook ) {
				// Without JavaScript, or when the address is opened directly: go to the website.
				add_action(
					'load-' . $hook,
					static function () {
						wp_redirect( self::all_plugins_url() ); // phpcs:ignore WordPress.Security.SafeRedirect -- fixed external address.
						exit;
					}
				);
			}
			foreach ( $submenu[ self::MENU_SLUG ] as $i => $item ) {
				if ( isset( $item[2] ) && self::ALL_SLUG === $item[2] ) {
					$submenu[ self::MENU_SLUG ][ $i ][2] = $url; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
				}
			}
		}

		/**
		 * Open the "All plugins" link in a new tab (the menu is visible on every admin screen).
		 */
		public static function all_plugins_script() {
			static $printed = false;
			if ( $printed ) {
				return;
			}
			$printed = true;
			wp_print_inline_script_tag( 'document.querySelectorAll(' . wp_json_encode( '#toplevel_page_5pixel a[href="' . esc_url( self::all_plugins_url() ) . '"]' ) . ').forEach(function(a){a.target="_blank";a.rel="noopener noreferrer";});' );
		}

		/**
		 * Menu icon: the 5pixel favicon (four pixels + orange corner).
		 *
		 * The grey pixels use the fill attribute, so WordPress recolours them to
		 * the admin colour scheme; the orange pixel uses an inline style and stays orange.
		 */
		public static function icon() {
			$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><g fill="#a7aaad"><rect width="143" height="143"/><rect x="185" y="185" width="143" height="143"/><rect y="369" width="143" height="143"/><rect x="369" y="369" width="143" height="143"/></g><rect x="369" width="143" height="143" style="fill:#eb6a48"/></svg>';
			return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore
		}

		/**
		 * Enqueue CSS on the overview page.
		 *
		 * @param string $hook Current admin hook.
		 */
		public static function enqueue_overview( $hook ) {
			if ( 'toplevel_page_' . self::MENU_SLUG === $hook ) {
				foreach ( self::plugins() as $plugin ) {
					do_action( 'px5_enqueue_styles_' . $plugin['slug'] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- shared hook of the 5pixel admin menu used by all 5pixel plugins.
				}
			}
		}

		/**
		 * Enqueue the shared stylesheet (same handle in every plugin = loaded once).
		 *
		 * @param string $url     Plugin URL with trailing slash.
		 * @param string $version Asset version.
		 */
		public static function enqueue_styles( $url, $version ) {
			wp_enqueue_style( 'px5-admin', $url . 'assets/css/admin-5pixel.css', array(), $version );
		}

		/**
		 * License state of a plugin.
		 *
		 * Reads option `{slug}_license` (status, expires) – filled by a license
		 * client if the plugin has one. Filterable via `px5_license`.
		 *
		 * @param string $slug Plugin slug.
		 * @return array{status:string,expires:string,label:string}
		 */
		public static function license( $slug ) {
			$data = get_option( $slug . '_license', array() );
			$data = wp_parse_args(
				is_array( $data ) ? $data : array(),
				array(
					'status'  => 'none',
					'expires' => '',
				)
			);
			$data = apply_filters( 'px5_license', $data, $slug ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- shared hook of the 5pixel admin menu used by all 5pixel plugins.

			// A license client may provide its own label (e.g. "Licensed through 5pixel").
			if ( ! empty( $data['label'] ) ) {
				return $data;
			}
			if ( 'lifetime' === $data['status'] ) {
				$data['label'] = __( 'Lifetime', '5pixel-cod-for-woocommerce' );
			} elseif ( 'active' === $data['status'] && $data['expires'] ) {
				/* translators: %s: expiry date */
				$data['label'] = sprintf( __( 'Active until %s', '5pixel-cod-for-woocommerce' ), date_i18n( get_option( 'date_format' ), strtotime( $data['expires'] ) ) );
			} elseif ( 'active' === $data['status'] ) {
				$data['label'] = __( 'Active', '5pixel-cod-for-woocommerce' );
			} else {
				$data['status'] = 'none';
				$data['label']  = __( 'No license', '5pixel-cod-for-woocommerce' );
			}
			return $data;
		}

		/**
		 * The 5pixel wordmark (orange dot over the "i").
		 */
		public static function logo() {
			return '<span class="px5-logo" aria-label="5pixel">5p<span class="px5-logo__i">ı<span class="px5-logo__dot" aria-hidden="true"></span></span>xel</span>';
		}

		/**
		 * Page header.
		 *
		 * @param array $plugin Registered plugin data.
		 */
		public static function render_header( array $plugin ) {
			?>
			<header class="px5-head">
				<div class="px5-head__brand">
					<?php echo self::logo(); // phpcs:ignore ?>
					<span class="px5-head__sep" aria-hidden="true"></span>
					<h1 class="px5-head__title">
						<span class="px5-pixels" aria-hidden="true"><i></i><i></i><i></i></span>
						<?php echo esc_html( $plugin['name'] ); ?>
					</h1>
					<?php if ( ! empty( $plugin['version'] ) ) : ?>
						<span class="px5-badge px5-badge--version">v<?php echo esc_html( $plugin['version'] ); ?></span>
					<?php endif; ?>
				</div>
				<nav class="px5-head__links" aria-label="<?php esc_attr_e( 'Help', '5pixel-cod-for-woocommerce' ); ?>">
					<a href="<?php echo esc_url( $plugin['docs_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Documentation', '5pixel-cod-for-woocommerce' ); ?></a>
					<a href="<?php echo esc_url( ! empty( $plugin['support_url'] ) ? $plugin['support_url'] : 'https://5pixel.sk/klientska-zona/poziadavky' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Support', '5pixel-cod-for-woocommerce' ); ?></a>
				</nav>
			</header>
			<?php
		}

		/**
		 * Tabs switched by &tab= (no JS).
		 *
		 * @param string $page   Admin page slug.
		 * @param array  $tabs   id => label.
		 * @param string $active Active tab id.
		 */
		public static function render_tabs( $page, array $tabs, $active ) {
			echo '<nav class="px5-tabs" aria-label="' . esc_attr__( 'Settings sections', '5pixel-cod-for-woocommerce' ) . '">';
			foreach ( $tabs as $id => $label ) {
				$url = add_query_arg(
					array(
						'page' => $page,
						'tab'  => $id,
					),
					admin_url( 'admin.php' )
				);
				printf(
					'<a href="%1$s" class="px5-tabs__item%2$s"%3$s>%4$s</a>',
					esc_url( $url ),
					$id === $active ? ' is-active' : '',
					$id === $active ? ' aria-current="page"' : '',
					esc_html( $label )
				);
			}
			echo '</nav>';
		}

		/**
		 * Page footer with license, domain and credit.
		 *
		 * @param array $plugin Registered plugin data.
		 */
		public static function render_footer( array $plugin ) {
			$license = self::license( $plugin['slug'] );
			?>
			<footer class="px5-foot">
				<?php if ( self::MENU_SLUG !== $plugin['slug'] ) : ?>
				<span class="px5-foot__item">
					<span class="px5-dot px5-dot--<?php echo esc_attr( $license['status'] ); ?>" aria-hidden="true"></span>
					<?php esc_html_e( 'License:', '5pixel-cod-for-woocommerce' ); ?> <strong><?php echo esc_html( $license['label'] ); ?></strong>
					<?php if ( 'none' === $license['status'] ) : ?>
						· <a href="<?php echo esc_url( ! empty( $license['buy_url'] ) ? $license['buy_url'] : $plugin['buy_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Buy a license', '5pixel-cod-for-woocommerce' ); ?></a>
					<?php endif; ?>
				</span>
				<?php endif; ?>
				<span class="px5-foot__item px5-mono"><?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></span>
				<span class="px5-foot__item"><a href="https://5pixel.sk" target="_blank" rel="noopener"><?php esc_html_e( 'Made by 5pixel.sk', '5pixel-cod-for-woocommerce' ); ?></a></span>
			</footer>
			<?php
		}

		/**
		 * Overview page: cards of installed 5pixel plugins.
		 */
		public static function render_overview() {
			$plugins = self::plugins();
			?>
			<div class="wrap px5">
				<?php
				self::render_header(
					array(
						'name'     => __( 'Plugins', '5pixel-cod-for-woocommerce' ),
						'version'  => '',
						'docs_url' => 'https://5pixel.sk',
					)
				);
				?>
				<hr class="wp-header-end">
				<p class="px5-lead"><?php esc_html_e( 'Installed 5pixel plugins on this website.', '5pixel-cod-for-woocommerce' ); ?></p>
				<?php
				$sections = array(
					'paid' => __( 'Paid plugins', '5pixel-cod-for-woocommerce' ),
					'free' => __( 'Free plugins', '5pixel-cod-for-woocommerce' ),
				);
				foreach ( $sections as $type => $heading ) :
					$group = wp_list_filter( $plugins, array( 'type' => $type ) );
					if ( ! $group ) {
						continue;
					}
					?>
					<section class="px5-overview px5-overview--<?php echo esc_attr( $type ); ?>" aria-labelledby="px5-overview-<?php echo esc_attr( $type ); ?>">
						<h2 id="px5-overview-<?php echo esc_attr( $type ); ?>" class="px5-overview__title" style="margin:28px 0 12px;font-size:18px;font-weight:700"><?php echo esc_html( $heading ); ?></h2>
						<div class="px5-grid">
							<?php foreach ( $group as $plugin ) : ?>
								<article class="px5-card px5-card--plugin">
									<h3 class="px5-card__title"><?php echo esc_html( $plugin['name'] ); ?></h3>
									<p class="px5-card__desc"><?php echo esc_html( $plugin['description'] ); ?></p>
									<dl class="px5-meta">
										<dt><?php esc_html_e( 'Version', '5pixel-cod-for-woocommerce' ); ?></dt>
										<dd class="px5-mono"><?php echo esc_html( $plugin['version'] ); ?></dd>
										<?php if ( 'paid' === $type ) : ?>
											<?php
											$license = self::license( $plugin['slug'] );
											$label   = '' !== (string) $plugin['license_label'] ? $plugin['license_label'] : $license['label'];
											?>
											<dt><?php esc_html_e( 'License', '5pixel-cod-for-woocommerce' ); ?></dt>
											<dd><span class="px5-dot px5-dot--<?php echo esc_attr( $license['status'] ); ?>" aria-hidden="true"></span><?php echo esc_html( $label ); ?></dd>
										<?php endif; ?>
									</dl>
									<?php if ( 'free' === $type ) : ?>
										<p style="margin:0"><span class="px5-badge px5-badge--free"><?php esc_html_e( 'Free', '5pixel-cod-for-woocommerce' ); ?></span></p>
									<?php endif; ?>
									<p class="px5-actions" style="margin:0">
										<?php if ( $plugin['settings_url'] ) : ?>
											<a class="px5-btn px5-btn--secondary" href="<?php echo esc_url( $plugin['settings_url'] ); ?>"><?php esc_html_e( 'Settings', '5pixel-cod-for-woocommerce' ); ?></a>
										<?php endif; ?>
										<?php if ( 'free' === $type ) : ?>
											<a href="<?php echo esc_url( $plugin['plugin_url'] ? $plugin['plugin_url'] : self::all_plugins_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Plugin page', '5pixel-cod-for-woocommerce' ); ?> <span aria-hidden="true">↗</span></a>
										<?php endif; ?>
									</p>
									<?php if ( 'free' === $type && $plugin['wporg_url'] ) : ?>
										<p style="margin:0;font-size:12px">
											<a href="<?php echo esc_url( untrailingslashit( strtok( $plugin['wporg_url'], '#' ) ) . '/#reviews' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Rate on WordPress.org', '5pixel-cod-for-woocommerce' ); ?></a>
										</p>
									<?php endif; ?>
								</article>
							<?php endforeach; ?>
						</div>
					</section>
				<?php endforeach; ?>
				<p class="px5-actions" style="margin:20px 0">
					<a class="px5-btn px5-btn--secondary" href="<?php echo esc_url( self::all_plugins_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'All plugins', '5pixel-cod-for-woocommerce' ); ?> <span aria-hidden="true">&nbsp;↗</span></a>
				</p>
				<?php
				self::render_footer(
					array(
						'slug'    => '5pixel',
						'buy_url' => 'https://5pixel.sk',
					)
				);
				?>
			</div>
			<?php
		}
	}

endif;
