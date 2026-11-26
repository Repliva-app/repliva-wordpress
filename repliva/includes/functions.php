<?php
/**
 * Shared helpers: settings access and Repliva URLs.
 *
 * @package Repliva
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Name of the single option that holds every setting.
 */
const REPLIVA_OPTION = 'repliva_settings';

/**
 * Default value of every setting.
 *
 * @return array<string, mixed>
 */
function repliva_defaults() {
	return array(
		'bubble'          => 1,
		'key'             => '',
		'secret'          => '',
		'lang'            => 'auto',
		'open'            => 0,
		'hide_mobile'     => 0,
		'display'         => 'everywhere',
		'post_types'      => array(),
		'exclude'         => '',
		'woo_identify'    => 1,
		'woo_attributes'  => 1,
		'woo_account_tab' => 0,
	);
}

/**
 * All settings, merged over the defaults.
 *
 * @return array<string, mixed>
 */
function repliva_settings() {
	$saved = get_option( REPLIVA_OPTION, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return array_merge( repliva_defaults(), $saved );
}

/**
 * One setting.
 *
 * @param string $name Setting name.
 * @return mixed
 */
function repliva_setting( $name ) {
	$settings = repliva_settings();
	return isset( $settings[ $name ] ) ? $settings[ $name ] : null;
}

/**
 * Whether a widget key looks valid: "wc_" followed by 24 hex characters.
 *
 * @param string $key Widget key.
 * @return bool
 */
function repliva_is_valid_key( $key ) {
	return is_string( $key ) && 1 === preg_match( '/^wc_[a-f0-9]{24}$/', $key );
}

/**
 * The widget key out of what was typed: the key itself, or the whole embed
 * snippet (<script src="…/widget.js" data-key="wc_…" async></script>).
 *
 * @param string $input Typed or pasted text.
 * @return string The lower-case key when one is found; otherwise the trimmed
 *                input, sanitized, so the caller can reject it.
 */
function repliva_extract_key( $input ) {
	$input = (string) $input;
	if ( preg_match( '/\bwc_[a-f0-9]{24}\b/i', $input, $match ) ) {
		return strtolower( $match[0] );
	}
	return trim( sanitize_text_field( $input ) );
}

/**
 * Whether an identity secret looks valid: "wis_" followed by a token.
 *
 * @param string $secret Identity secret.
 * @return bool
 */
function repliva_is_valid_secret( $secret ) {
	return is_string( $secret ) && 1 === preg_match( '/^wis_[A-Za-z0-9_\-]{8,200}$/', $secret );
}

/**
 * The Repliva server address (fixed per plugin release), without a trailing slash.
 *
 * @return string
 */
function repliva_base_url() {
	return untrailingslashit( (string) REPLIVA_BASE_URL );
}

/**
 * The language to force on the widget, or '' to let it decide.
 *
 * @param string|null $lang Requested language; null uses the setting.
 * @return string One of en, fr, ar or ''.
 */
function repliva_language( $lang = null ) {
	if ( null === $lang || '' === $lang ) {
		$lang = (string) repliva_setting( 'lang' );
	}
	return in_array( $lang, array( 'en', 'fr', 'ar' ), true ) ? $lang : '';
}

/**
 * Address of the hosted full-page chat, used for inline embeds.
 *
 * @param string|null $lang Language (en, fr, ar), or null for the setting.
 * @return string
 */
function repliva_page_url( $lang = null ) {
	$url  = repliva_base_url() . '/api/widget/' . rawurlencode( (string) repliva_setting( 'key' ) ) . '/page';
	$lang = repliva_language( $lang );
	if ( '' !== $lang ) {
		$url = add_query_arg( 'lang', $lang, $url );
	}
	return $url;
}

/**
 * Signed identity for a WordPress user, or null when no secret is set.
 *
 * The hash is HMAC-SHA256 of the user ID with the widget's identity secret,
 * so Repliva can trust the ID; name and email are informative only.
 *
 * @param WP_User $user The signed-in user.
 * @return array<string, string>|null
 */
function repliva_user_identity( $user ) {
	$secret = (string) repliva_setting( 'secret' );
	if ( '' === $secret || ! $user instanceof WP_User || ! $user->exists() ) {
		return null;
	}
	$id       = (string) $user->ID;
	$identity = array(
		'id'   => $id,
		'hash' => hash_hmac( 'sha256', $id, $secret ),
	);
	if ( '' !== $user->display_name ) {
		$identity['name'] = $user->display_name;
	}
	if ( '' !== $user->user_email ) {
		$identity['email'] = $user->user_email;
	}
	return $identity;
}
