<?php
/**
 * Uninstall: deletes the plugin data only when the administrator turned it on
 * (Tools → "Delete data when the plugin is deleted"). Orders and their fees stay.
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$wdob_settings = get_option( 'wdob_settings', array() );
if ( empty( $wdob_settings['delete_data'] ) ) {
	return;
}

global $wpdb;
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wdob_history" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wdob_log" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange

foreach ( array( 'wdob_settings', 'wdob_db_version', 'wdob_hash_key', 'wdob_import_offer', 'wdob_import_done' ) as $wdob_option ) {
	delete_option( $wdob_option );
}

// "Without cash on delivery" on products.
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s", '_wdob_no_cod' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

// Transients of verification codes, limits and statistics.
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_wdob\_%' OR option_name LIKE '\_transient\_timeout\_wdob\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

wp_clear_scheduled_hook( 'wdob_daily' );
