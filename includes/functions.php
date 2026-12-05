<?php
/**
 * Helper functions.
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * One setting value.
 *
 * @param string $key     Setting key.
 * @param mixed  $default Fallback.
 * @return mixed
 */
function wdob_opt( $key, $default = null ) {
	$all = WDOB_Settings::all();
	return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
}

/**
 * Asset version from the file modification time (cache plugins pick up changes).
 *
 * @param string $rel Path relative to the plugin folder.
 */
function wdob_asset_ver( $rel ) {
	$path = WDOB_DIR . ltrim( $rel, '/' );
	return file_exists( $path ) ? WDOB_VERSION . '.' . filemtime( $path ) : WDOB_VERSION;
}

/**
 * Non-empty trimmed lines of a text (also split by commas when $commas is true).
 *
 * @param string|array $text   Text or list.
 * @param bool         $commas Split by commas too.
 * @return string[]
 */
function wdob_lines( $text, $commas = false ) {
	if ( is_array( $text ) ) {
		$text = implode( "\n", array_map( 'strval', $text ) );
	}
	$parts = preg_split( $commas ? '/[\r\n,;]+/' : '/[\r\n]+/', (string) $text );
	$parts = array_map( 'trim', is_array( $parts ) ? $parts : array() );
	return array_values( array_filter( $parts, 'strlen' ) );
}

/**
 * Normalised e-mail.
 *
 * @param string $email E-mail.
 */
function wdob_normalize_email( $email ) {
	return strtolower( trim( (string) $email ) );
}

/**
 * Normalised delivery address: street with the house number and the postcode, without accents,
 * spaces and punctuation, so "Hlavná 12, 811 01" and "hlavna 12 81101" match.
 * Empty when the street has no house number (a bare street name is too vague).
 *
 * @param string $street   Street and number.
 * @param string $postcode Postcode.
 */
function wdob_normalize_address( $street, $postcode ) {
	$street   = strtolower( remove_accents( trim( $street ) ) );
	$street   = (string) preg_replace( '/\b(ul|ulica|ulice|nam|namestie|namesti|str|strasse)\b\.?/u', '', $street );
	$street   = (string) preg_replace( '/[^a-z0-9]+/', '', $street );
	$postcode = (string) preg_replace( '/[^a-z0-9]+/', '', strtolower( $postcode ) );
	if ( '' === $postcode || ! preg_match( '/[a-z]/', $street ) || ! preg_match( '/\d/', $street ) ) {
		return '';
	}
	return $street . '|' . $postcode;
}

/**
 * Normalised phone: digits only, the last 9 digits (so +421 905 … and 0905 … match).
 *
 * @param string $phone Phone.
 */
function wdob_normalize_phone( $phone ) {
	$digits = preg_replace( '/\D+/', '', (string) $phone );
	if ( ! is_string( $digits ) || '' === $digits ) {
		return '';
	}
	return strlen( $digits ) > 9 ? substr( $digits, -9 ) : $digits;
}

/**
 * Pseudonymised identifier of a customer (no e-mails or phones are stored in plain text).
 *
 * @param string $type  email|phone.
 * @param string $value Raw value.
 * @return string Empty when the value is empty.
 */
function wdob_hash( $type, $value ) {
	if ( 'address' === $type ) {
		$value = is_array( $value ) ? wdob_normalize_address( (string) ( $value[0] ?? '' ), (string) ( $value[1] ?? '' ) ) : '';
	} else {
		$value = 'phone' === $type ? wdob_normalize_phone( $value ) : wdob_normalize_email( $value );
	}
	if ( '' === $value ) {
		return '';
	}
	$key = get_option( 'wdob_hash_key' );
	if ( ! is_string( $key ) || strlen( $key ) < 32 ) {
		$key = wp_generate_password( 64, true, true );
		update_option( 'wdob_hash_key', $key, false );
	}
	return hash_hmac( 'sha256', $type . '|' . $value, $key );
}

/**
 * Number from user input (accepts a decimal comma). Empty string stays empty.
 *
 * @param mixed $value Input.
 * @return string
 */
function wdob_number( $value ) {
	if ( is_array( $value ) ) {
		return '';
	}
	$value = str_replace( array( ' ', ',' ), array( '', '.' ), trim( (string) $value ) );
	if ( '' === $value || ! is_numeric( $value ) ) {
		return '';
	}
	return (string) ( 0 + $value );
}

/**
 * Translated text of a setting (Polylang / WPML strings), or the fallback when empty.
 *
 * @param string $name     String name (unique within the plugin).
 * @param string $value    Value from the settings.
 * @param string $fallback Translated default.
 */
function wdob_text( $name, $value, $fallback = '' ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return $fallback;
	}
	return WDOB_Compat::translate_string( $name, $value );
}

/**
 * Price as plain text (no HTML, no entities) for JavaScript notices.
 *
 * @param float $amount Amount.
 * @param array $args   wc_price() arguments.
 * @return string
 */
function wdob_plain_price( $amount, $args = array() ) {
	return html_entity_decode( wp_strip_all_tags( wc_price( $amount, $args ) ), ENT_QUOTES, 'UTF-8' );
}

/**
 * Locales with a user guide (PDF) in docs/.
 *
 * @return string[]
 */
function wdob_docs_locales() {
	return array( 'en', 'sk_SK', 'cs_CZ', 'de_DE', 'hu_HU', 'pl_PL', 'uk', 'ro_RO', 'hr', 'sl_SI', 'fr_FR', 'it_IT', 'es_ES' );
}

/**
 * Guide locale for a WordPress locale: the exact match, then the same language
 * (cs → cs_CZ, de_AT → de_DE), otherwise English.
 *
 * @param string $locale WordPress locale.
 * @return string
 */
function wdob_docs_locale( $locale ) {
	$locales = wdob_docs_locales();
	$locale  = (string) $locale;
	if ( in_array( $locale, $locales, true ) ) {
		return $locale;
	}
	$lang = strtolower( (string) strtok( $locale, '_-' ) );
	foreach ( $locales as $candidate ) {
		if ( strtolower( (string) strtok( $candidate, '_' ) ) === $lang ) {
			return $candidate;
		}
	}
	return 'en';
}

/**
 * User guide (PDF) in the language of the current admin user.
 *
 * @return string
 */
function wdob_docs_url() {
	$locale = function_exists( 'get_user_locale' ) ? get_user_locale() : get_locale();
	return WDOB_DOCS_URL . '5pixel-cod-for-woocommerce-' . wdob_docs_locale( $locale ) . '.pdf';
}
