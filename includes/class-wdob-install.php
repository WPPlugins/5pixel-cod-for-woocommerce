<?php
/**
 * Installation, database tables and migrations.
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Install.
 */
class WDOB_Install {

	/**
	 * Activation.
	 */
	public static function activate() {
		self::create_tables();
		if ( false === get_option( 'wdob_settings', false ) ) {
			add_option( 'wdob_settings', self::first_settings(), '', true );
		}
		update_option( 'wdob_db_version', WDOB_DB_VERSION, false );
		if ( ! wp_next_scheduled( 'wdob_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'wdob_daily' );
		}
		// Offer the import from Smart COD once, if its settings exist.
		$cod = get_option( 'woocommerce_cod_settings', array() );
		if ( is_array( $cod ) && isset( $cod['restriction_settings'] ) && ! get_option( 'wdob_import_done' ) ) {
			update_option( 'wdob_import_offer', 1, false );
		}
	}

	/**
	 * Settings of a new installation: one switched-on rule without cash on delivery
	 * for subscriptions, gift vouchers and downloadable products (nobody collects them at the door).
	 *
	 * @return array
	 */
	public static function first_settings() {
		return array(
			'restrict_rules' => array(
				array(
					'id'      => 'rdefault',
					'name'    => __( 'Subscriptions, vouchers and downloads', '5pixel-cod-for-woocommerce' ),
					'on'      => 1,
					'conds'   => array(
						array(
							'type'   => 'product_type',
							'op'     => 'any',
							'values' => array( 'subscription', 'voucher', 'downloadable' ),
						),
					),
					'message' => '',
				),
			),
		);
	}

	/**
	 * Deactivation.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'wdob_daily' );
	}

	/**
	 * Run migrations when the stored database version is older.
	 */
	public static function maybe_upgrade() {
		$current = (string) get_option( 'wdob_db_version', '0' );
		if ( version_compare( $current, WDOB_DB_VERSION, '>=' ) ) {
			return;
		}
		self::create_tables();
		// Future migrations: if ( version_compare( $current, '2', '<' ) ) { … }.
		update_option( 'wdob_db_version', WDOB_DB_VERSION, false );
		if ( ! wp_next_scheduled( 'wdob_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'wdob_daily' );
		}
	}

	/**
	 * Tables: delivery history (pseudonymised) and the decision log.
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$wpdb->prefix}wdob_history (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				type varchar(10) NOT NULL,
				hash char(64) NOT NULL,
				refused int(10) unsigned NOT NULL DEFAULT 0,
				delivered int(10) unsigned NOT NULL DEFAULT 0,
				streak int(10) unsigned NOT NULL DEFAULT 0,
				verified_until datetime NULL DEFAULT NULL,
				last_order bigint(20) unsigned NOT NULL DEFAULT 0,
				updated datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY type_hash (type,hash)
			) $charset;"
		);

		dbDelta(
			"CREATE TABLE {$wpdb->prefix}wdob_log (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created datetime NOT NULL,
				order_id bigint(20) unsigned NOT NULL DEFAULT 0,
				visitor char(12) NOT NULL DEFAULT '',
				available tinyint(1) NOT NULL DEFAULT 1,
				source varchar(60) NOT NULL DEFAULT '',
				fee decimal(19,4) NOT NULL DEFAULT 0,
				verify tinyint(1) NOT NULL DEFAULT 0,
				currency char(3) NOT NULL DEFAULT '',
				details text NULL,
				PRIMARY KEY  (id),
				KEY created (created),
				KEY order_id (order_id)
			) $charset;"
		);
	}
}
