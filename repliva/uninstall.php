<?php
/**
 * Removes every Repliva option when the plugin is deleted.
 *
 * @package Repliva
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$repliva_options = array( 'repliva_settings', 'repliva_flush_rewrite' );

foreach ( $repliva_options as $repliva_option ) {
	delete_option( $repliva_option );
}

if ( is_multisite() ) {
	$repliva_sites = get_sites( array( 'fields' => 'ids' ) );
	foreach ( $repliva_sites as $repliva_site ) {
		switch_to_blog( $repliva_site );
		foreach ( $repliva_options as $repliva_option ) {
			delete_option( $repliva_option );
		}
		restore_current_blog();
	}
}
