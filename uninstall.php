<?php
/**
 * Removes our settings and ends the connection. The WooCommerce REST key stays, because Herbax reads the store's
 * orders with it: disconnect the store in Herbax, or delete the key in WooCommerce, to stop that too.
 *
 * @package HerbaxShipping
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$hxship_token = (string) get_option( 'hxship_token' );
if ( '' !== $hxship_token ) {
	wp_remote_post(
		'https://api.herbax.in/api/shipping/plugin/disconnect',
		array(
			'timeout' => 8,
			'headers' => array(
				'Authorization' => 'Bearer ' . $hxship_token,
				'X-Herbax-Site' => home_url(),
				'Content-Type'  => 'application/json',
			),
			'body'    => '{}',
		)
	);
}
foreach ( array( 'hxship_token', 'hxship_settings', 'hxship_problem', 'hxship_key_id' ) as $hxship_name ) {
	delete_option( $hxship_name );
}
delete_transient( 'hxship_state' );
delete_transient( 'hxship_down' );
delete_metadata( 'user', 0, 'hxship_hid', '', true );
