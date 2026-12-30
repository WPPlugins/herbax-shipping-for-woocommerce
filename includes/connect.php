<?php
/**
 * Connecting to Herbax. The store owner allows it on Herbax's own page and comes back with a one-time code. This
 * website swaps the code for its token; the code is useless to anyone who did not start the connection here.
 *
 * @package HerbaxShipping
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function hxship_page_url( $more = array() ) {
	return add_query_arg( array_merge( array( 'page' => 'hxship' ), $more ), admin_url( 'admin.php' ) );
}

/** Herbax sends customer addresses back and forth, so both sides must be https. */
function hxship_is_secure() {
	return 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ) && 'https' === wp_parse_url( admin_url(), PHP_URL_SCHEME );
}

add_action(
	'admin_post_hxship_connect',
	function () {
		check_admin_referer( 'hxship_connect' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'herbax-shipping-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		if ( ! hxship_is_secure() ) {
			wp_safe_redirect( hxship_page_url() );
			exit;
		}
		$join = array(
			'state'    => wp_generate_password( 40, false ),
			'verifier' => wp_generate_password( 64, false ),
		);
		set_transient( 'hxship_join_' . get_current_user_id(), $join, 30 * MINUTE_IN_SECONDS );
		// The one-way form of our secret word, written the way web addresses allow.
		$challenge = rtrim( strtr( base64_encode( hash( 'sha256', $join['verifier'], true ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		add_filter(
			'allowed_redirect_hosts',
			function ( $hosts ) {
				$hosts[] = wp_parse_url( HXSHIP_PANEL, PHP_URL_HOST );
				return $hosts;
			}
		);
		wp_safe_redirect(
			HXSHIP_PANEL . '/shipping/stores/plugin?' . http_build_query(
				array(
					'store'     => home_url(),
					'return'    => hxship_page_url(),
					'state'     => $join['state'],
					'challenge' => $challenge,
				)
			)
		);
		exit;
	}
);

/** The browser is back from Herbax. Runs before our page is drawn. */
function hxship_finish_connect() {
	// This is a return from another website, so there is no nonce: the state we made for this user takes its place.
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	if ( empty( $_GET['hxship_state'] ) || ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	$state  = sanitize_text_field( wp_unslash( $_GET['hxship_state'] ) );
	$code   = isset( $_GET['hxship_code'] ) ? sanitize_text_field( wp_unslash( $_GET['hxship_code'] ) ) : '';
	$denied = ! empty( $_GET['hxship_denied'] );
	// phpcs:enable
	$name = 'hxship_join_' . get_current_user_id();
	$join = get_transient( $name );
	if ( ! is_array( $join ) || ! hash_equals( $join['state'], $state ) ) {
		wp_safe_redirect( hxship_page_url( hxship_connected() ? array() : array( 'said' => 'plugin_code_wrong' ) ) );
		exit;
	}
	delete_transient( $name );
	if ( $denied ) {
		wp_safe_redirect( hxship_page_url( array( 'said' => 'denied' ) ) );
		exit;
	}
	$r = hxship_call(
		'/connect',
		array(
			'code'     => $code,
			'verifier' => $join['verifier'],
			'site'     => home_url(),
			'version'  => HXSHIP_VERSION,
		)
	);
	if ( is_wp_error( $r ) || empty( $r['token'] ) ) {
		wp_safe_redirect( hxship_page_url( array( 'said' => is_wp_error( $r ) ? $r->get_error_code() : 'no_answer' ) ) );
		exit;
	}
	update_option( 'hxship_token', sanitize_text_field( $r['token'] ), false );
	delete_option( 'hxship_problem' );
	$said = 'connected';
	if ( ! empty( $r['keys_needed'] ) ) {
		$sent = hxship_send_key();
		$said = is_wp_error( $sent ) ? $sent->get_error_code() : $said;
	}
	hxship_forget_answers();
	wp_safe_redirect( hxship_page_url( array( 'said' => $said ) ) );
	exit;
}

/** Old answers must not outlive a change of settings or of the connection. */
function hxship_forget_answers() {
	delete_transient( 'hxship_state' );
	delete_transient( 'hxship_down' );
	WC_Cache_Helper::get_transient_version( 'shipping', true );
}

/** Makes a WooCommerce REST key for Herbax, so orders arrive there and tracking numbers come back. */
function hxship_send_key() {
	global $wpdb;
	$key    = 'ck_' . wc_rand_hash();
	$secret = 'cs_' . wc_rand_hash();
	// WooCommerce has no function for making a REST key; this is the row its own screen writes.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery
	$made = $wpdb->insert(
		$wpdb->prefix . 'woocommerce_api_keys',
		array(
			'user_id'         => get_current_user_id(),
			'description'     => 'Herbax Shipping',
			'permissions'     => 'read_write',
			'consumer_key'    => wc_api_hash( $key ),
			'consumer_secret' => $secret,
			'truncated_key'   => substr( $key, -7 ),
		),
		array( '%d', '%s', '%s', '%s', '%s', '%s' )
	);
	if ( ! $made ) {
		return new WP_Error( 'key_failed' );
	}
	$id = (int) $wpdb->insert_id;
	$r  = hxship_call(
		'/keys',
		array(
			'key'    => $key,
			'secret' => $secret,
		)
	);
	// On success the key we made earlier has no use any more; on failure this one has none.
	$old = is_wp_error( $r ) ? $id : (int) get_option( 'hxship_key_id' );
	if ( $old ) {
		$wpdb->delete( $wpdb->prefix . 'woocommerce_api_keys', array( 'key_id' => $old ), array( '%d' ) );
	}
	// phpcs:enable
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	update_option( 'hxship_key_id', $id, false );
	return true;
}

add_action(
	'admin_post_hxship_disconnect',
	function () {
		check_admin_referer( 'hxship_disconnect' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'herbax-shipping-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		hxship_call( '/disconnect', array(), 10 );
		delete_option( 'hxship_token' );
		delete_option( 'hxship_problem' );
		hxship_forget_answers();
		wp_safe_redirect( hxship_page_url( array( 'said' => 'disconnected' ) ) );
		exit;
	}
);
