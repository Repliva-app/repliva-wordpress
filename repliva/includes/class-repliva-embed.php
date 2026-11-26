<?php
/**
 * Inline chat: the [repliva_chat] shortcode and the repliva/chat block.
 *
 * @package Repliva
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the hosted full-page chat in an iframe inside the content.
 */
class Repliva_Embed {

	const MIN_HEIGHT     = 200;
	const MAX_HEIGHT     = 2000;
	const DEFAULT_HEIGHT = 600;

	/**
	 * Hook everything up.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register the shortcode and the block.
	 */
	public static function register() {
		add_shortcode( 'repliva_chat', array( __CLASS__, 'shortcode' ) );

		register_block_type(
			REPLIVA_DIR . 'blocks/chat',
			array( 'render_callback' => array( __CLASS__, 'render_block' ) )
		);
		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'repliva-chat-editor-script', 'repliva', REPLIVA_DIR . 'languages' );
		}
	}

	/**
	 * [repliva_chat mode="page" height="600" lang="fr"]
	 *
	 * Only the inline page mode is rendered here; the floating bubble is
	 * set up on Settings › Repliva.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'mode'   => 'page',
				'height' => self::DEFAULT_HEIGHT,
				'lang'   => '',
			),
			$atts,
			'repliva_chat'
		);
		return self::render( (int) $atts['height'], sanitize_key( $atts['lang'] ) );
	}

	/**
	 * Server-side render of the repliva/chat block.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_block( $attributes ) {
		$height = isset( $attributes['height'] ) ? (int) $attributes['height'] : self::DEFAULT_HEIGHT;
		$lang   = isset( $attributes['lang'] ) ? sanitize_key( $attributes['lang'] ) : '';
		$html   = self::render( $height, $lang );
		if ( '' === $html ) {
			return '';
		}
		return '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
	}

	/**
	 * The inline chat markup.
	 *
	 * @param int    $height Height in pixels.
	 * @param string $lang   en, fr, ar, or '' for the site setting.
	 * @return string
	 */
	public static function render( $height, $lang = '' ) {
		if ( ! repliva_is_valid_key( (string) repliva_setting( 'key' ) ) ) {
			if ( current_user_can( 'manage_options' ) ) {
				return '<p class="repliva-chat-missing">' . esc_html__( 'Repliva chat: add your widget key under Settings › Repliva to show the chat here.', 'repliva' ) . '</p>';
			}
			return '';
		}

		$height = max( self::MIN_HEIGHT, min( self::MAX_HEIGHT, $height > 0 ? $height : self::DEFAULT_HEIGHT ) );
		$src    = repliva_page_url( '' === $lang ? null : $lang );

		return sprintf(
			'<div class="repliva-chat" data-repliva-target style="height:%1$dpx;max-width:100%%"><iframe src="%2$s" title="%3$s" style="display:block;width:100%%;height:100%%;border:0;border-radius:12px" loading="lazy" allow="clipboard-write" referrerpolicy="strict-origin-when-cross-origin"></iframe></div>',
			(int) $height,
			esc_url( $src ),
			esc_attr__( 'Chat', 'repliva' )
		);
	}
}
