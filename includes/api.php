<?php
/**
 * Settings and calls to Herbax. Nothing is sent before the store owner has connected the plugin.
 *
 * @package HerbaxShipping
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** All settings, with everything shown to customers switched off at first. */
function hxship_settings() {
	return wp_parse_args(
		get_option( 'hxship_settings', array() ),
		array(
			'rates'     => 0,
			'cod'       => 0,
			'tracking'  => 0,
			'title'     => __( 'Standard delivery', 'herbax-shipping-for-woocommerce' ),
			'mode'      => 'courier',
			'fixed'     => '',
			'extra'     => '',
			'free_from' => '',
			'fallback'  => '',
			'handling'  => 1,
			'date'      => 1,
		)
	);
}

function hxship_connected() {
	return (bool) get_option( 'hxship_token' );
}

/**
 * One call to Herbax.
 *
 * @param string     $path    Path after the base address.
 * @param array|null $body    Sent as JSON by POST; null makes it a GET.
 * @param int        $timeout Seconds.
 * @param bool       $file    True when the answer is a PDF.
 * @return array|string|WP_Error The answer, or an error whose code is one of the codes in hxship_say().
 */
function hxship_call( $path, $body = null, $timeout = 20, $file = false ) {
	$token = (string) get_option( 'hxship_token' );
	if ( '' === $token && '/connect' !== $path ) {
		return new WP_Error( 'not_connected', hxship_say( 'not_connected' ) );
	}
	$args = array(
		'timeout'     => $timeout,
		'redirection' => 0,
		'headers'     => array(
			'Accept'          => $file ? 'application/pdf' : 'application/json',
			'X-Herbax-Site'   => home_url(),
			'X-Herbax-Plugin' => HXSHIP_VERSION,
		),
	);
	if ( '' !== $token ) {
		$args['headers']['Authorization'] = 'Bearer ' . $token;
	}
	if ( null !== $body ) {
		$args['headers']['Content-Type'] = 'application/json';
		$args['body']                    = wp_json_encode( (object) $body );
	}
	$r = null === $body ? wp_remote_get( HXSHIP_API . $path, $args ) : wp_remote_post( HXSHIP_API . $path, $args );
	if ( is_wp_error( $r ) ) {
		return new WP_Error( 'no_answer', hxship_say( 'no_answer' ) );
	}
	$status = (int) wp_remote_retrieve_response_code( $r );
	$text   = wp_remote_retrieve_body( $r );
	if ( 200 === $status && $file ) {
		return 0 === strpos( $text, '%PDF' ) ? $text : new WP_Error( 'label_failed', hxship_say( 'label_failed' ) );
	}
	$data = json_decode( $text, true );
	if ( 200 === $status && is_array( $data ) ) {
		if ( get_option( 'hxship_problem' ) ) {
			delete_option( 'hxship_problem' );
		}
		return $data;
	}
	$code = is_array( $data ) && ! empty( $data['error'] ) && is_string( $data['error'] ) ? sanitize_key( $data['error'] ) : 'no_answer';
	if ( in_array( $code, array( 'plugin_signed_out', 'other_site', 'account_not_approved', 'weight_missing' ), true ) && get_option( 'hxship_problem' ) !== $code ) {
		update_option( 'hxship_problem', $code, false );
		delete_metadata( 'user', 0, 'hxship_hid', '', true ); // A new problem is shown again to those who closed the last one.
	}
	return new WP_Error( $code, hxship_say( $code ), is_array( $data ) ? $data : array() );
}

/** A sentence for the store owner. */
function hxship_say( $code ) {
	switch ( $code ) {
		case 'not_connected':
			return __( 'Connect the plugin to Herbax first.', 'herbax-shipping-for-woocommerce' );
		case 'plugin_signed_out':
			return __( 'This website is no longer connected to Herbax. Press Connect again.', 'herbax-shipping-for-woocommerce' );
		case 'other_site':
			return __( 'The address of this website has changed since it was connected, or this is a copy of your website. Connect it again if this is your real store.', 'herbax-shipping-for-woocommerce' );
		case 'account_not_approved':
			return __( 'Your Herbax shipping account is not active right now. Open Herbax to see why.', 'herbax-shipping-for-woocommerce' );
		case 'plugin_code_wrong':
			return __( 'This connection request is too old or was already used. Press Connect again.', 'herbax-shipping-for-woocommerce' );
		case 'weight_missing':
			return __( 'Some products have no weight. Add their weight, or set a weight for such products in Herbax under Connected stores.', 'herbax-shipping-for-woocommerce' );
		case 'weight_wrong':
			return __( 'Enter a weight from 1 g to 50 kg.', 'herbax-shipping-for-woocommerce' );
		case 'pincode_wrong':
			return __( 'Enter a 6-digit pincode.', 'herbax-shipping-for-woocommerce' );
		case 'booking_not_allowed':
			return __( 'Booking from WordPress is switched off. Switch it on in Herbax under Connected stores.', 'herbax-shipping-for-woocommerce' );
		case 'order_not_here':
			return __( 'This order is not in Herbax yet.', 'herbax-shipping-for-woocommerce' );
		case 'insufficient_funds':
			return __( 'Your Herbax wallet does not have enough money for this parcel.', 'herbax-shipping-for-woocommerce' );
		case 'price_changed':
			return __( 'The price has changed. Look at the new price and book again.', 'herbax-shipping-for-woocommerce' );
		case 'courier_off':
			return __( 'This courier is not available right now. Choose another one.', 'herbax-shipping-for-woocommerce' );
		case 'already_booked':
			return __( 'This order is already booked.', 'herbax-shipping-for-woocommerce' );
		case 'booking_open':
			return __( 'The courier has not confirmed this booking yet. Look again in 10 minutes.', 'herbax-shipping-for-woocommerce' );
		case 'value_needs_eway':
			return __( 'Orders of Rs 50,000 or more need an e-way bill. We cannot ship them yet.', 'herbax-shipping-for-woocommerce' );
		case 'pickup_missing':
		case 'pickup_refused':
			return __( 'There is a problem with your pickup address. Contact Herbax support to correct it.', 'herbax-shipping-for-woocommerce' );
		case 'picked_up':
			return __( 'The courier has already picked up this parcel, so it cannot be cancelled.', 'herbax-shipping-for-woocommerce' );
		case 'cancel_failed':
			return __( 'The courier did not cancel this parcel. Try again in a few minutes.', 'herbax-shipping-for-woocommerce' );
		case 'no_labels':
			return __( 'None of these orders has a label to print.', 'herbax-shipping-for-woocommerce' );
		case 'label_failed':
			return __( 'The label could not be made. Try again in a minute.', 'herbax-shipping-for-woocommerce' );
		case 'choose_orders':
			return __( 'Select 1 to 50 orders.', 'herbax-shipping-for-woocommerce' );
		case 'too_many_requests':
			return __( 'Too many requests. Wait a few minutes and try again.', 'herbax-shipping-for-woocommerce' );
		case 'store_one_only':
			return __( 'This store is already connected to another Herbax account. Disconnect it there first.', 'herbax-shipping-for-woocommerce' );
		case 'store_signed_out':
			return __( 'Herbax can no longer read your orders. Press Connect again.', 'herbax-shipping-for-woocommerce' );
		case 'store_blocked':
			return __( 'Your website blocks Herbax. Ask your hosting company, or check your security plugin, to allow the WooCommerce REST API.', 'herbax-shipping-for-woocommerce' );
		case 'store_no_answer':
			return __( 'Herbax could not reach your website. We keep trying.', 'herbax-shipping-for-woocommerce' );
	}
	return __( 'Herbax did not answer. Try again in a minute.', 'herbax-shipping-for-woocommerce' );
}

/** What Herbax knows about this store, asked at most every five minutes. */
function hxship_state( $fresh = false ) {
	if ( ! hxship_connected() ) {
		return new WP_Error( 'not_connected', hxship_say( 'not_connected' ) );
	}
	$state = $fresh ? false : get_transient( 'hxship_state' );
	if ( is_array( $state ) ) {
		return empty( $state['failed'] ) ? $state : new WP_Error( $state['failed'], hxship_say( $state['failed'] ) );
	}
	$state = hxship_call( '/state', null, 8 );
	set_transient( 'hxship_state', is_wp_error( $state ) ? array( 'failed' => $state->get_error_code() ) : $state, is_wp_error( $state ) ? MINUTE_IN_SECONDS : 5 * MINUTE_IN_SECONDS );
	return $state;
}

function hxship_may_book() {
	$state = hxship_state();
	return ! is_wp_error( $state ) && ! empty( $state['books'] ) && 'approved' === $state['account'];
}

/**
 * Charge, delivery days and COD for one pincode, from the cache when we asked in the last hour.
 *
 * @param string $pincode Six digits.
 * @param int    $grams   0 when a product has no weight: Herbax then uses the store's own default.
 * @param array  $size    Length, width and height in cm, or empty.
 * @return array|WP_Error
 */
function hxship_quote( $pincode, $grams, $size = array() ) {
	static $seen = array();
	$ask = array(
		'pincode' => $pincode,
		'grams'   => $grams,
		'size'    => $size,
		'cod'     => true,
	);
	$key = 'hxship_q_' . md5( wp_json_encode( $ask ) . get_option( 'hxship_token' ) );
	if ( isset( $seen[ $key ] ) ) {
		return $seen[ $key ];
	}
	$answer = get_transient( $key );
	if ( ! is_array( $answer ) ) {
		// One failure pauses all checkout questions for a moment, so a slow line never holds every customer.
		if ( get_transient( 'hxship_down' ) ) {
			$answer = array( 'failed' => 'no_answer' );
		} else {
			$answer = hxship_call( '/rates', $ask, 6 );
			if ( is_wp_error( $answer ) ) {
				$answer = array( 'failed' => $answer->get_error_code() );
				if ( ! in_array( $answer['failed'], array( 'pincode_wrong', 'weight_wrong', 'weight_missing' ), true ) ) {
					set_transient( 'hxship_down', 1, 30 );
				}
			}
			$answer = wp_parse_args(
				$answer,
				array(
					'served' => null,
					'cod'    => null,
					'price'  => 0,
					'days'   => null,
				)
			);
			$whole  = empty( $answer['failed'] ) && null !== $answer['served'] && null !== $answer['cod'];
			set_transient( $key, $answer, $whole ? HOUR_IN_SECONDS : MINUTE_IN_SECONDS );
		}
	}
	$seen[ $key ] = empty( $answer['failed'] ) ? $answer : new WP_Error( $answer['failed'], hxship_say( $answer['failed'] ) );
	return $seen[ $key ];
}

/**
 * What Herbax knows about some orders of this store.
 *
 * @param int[] $ids   Order ids, up to 50.
 * @param bool  $fresh True to skip the cache.
 * @return array|WP_Error Answers by order id.
 */
function hxship_orders( $ids, $fresh = false ) {
	$ids  = array_slice( array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ), 0, 50 );
	$one  = 1 === count( $ids );
	$key  = $one ? 'hxship_o_' . $ids[0] : '';
	$have = $one && ! $fresh ? get_transient( $key ) : false;
	if ( is_array( $have ) ) {
		return array( $ids[0] => $have );
	}
	if ( ! $ids ) {
		return array();
	}
	$r = hxship_call( '/orders?ids=' . implode( ',', $ids ), null, 8 );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	$all = isset( $r['orders'] ) && is_array( $r['orders'] ) ? $r['orders'] : array();
	if ( $one && isset( $all[ $ids[0] ] ) ) {
		$ended = isset( $all[ $ids[0] ]['status'] ) && in_array( $all[ $ids[0] ]['status'], array( 'delivered', 'returned' ), true );
		set_transient( $key, $all[ $ids[0] ], $ended ? DAY_IN_SECONDS : 10 * MINUTE_IN_SECONDS );
	}
	return $all;
}

/** Our word for the state of a parcel. */
function hxship_status_word( $status ) {
	$words = array(
		'to_ship'   => __( 'To ship', 'herbax-shipping-for-woocommerce' ),
		'booking'   => __( 'Booking', 'herbax-shipping-for-woocommerce' ),
		'ready'     => __( 'Ready for pickup', 'herbax-shipping-for-woocommerce' ),
		'on_way'    => __( 'On the way', 'herbax-shipping-for-woocommerce' ),
		'ndr'       => __( 'Not delivered yet', 'herbax-shipping-for-woocommerce' ),
		'delivered' => __( 'Delivered', 'herbax-shipping-for-woocommerce' ),
		'rto'       => __( 'Coming back', 'herbax-shipping-for-woocommerce' ),
		'returned'  => __( 'Returned', 'herbax-shipping-for-woocommerce' ),
		'lost'      => __( 'Lost', 'herbax-shipping-for-woocommerce' ),
		'cancelled' => __( 'Cancelled', 'herbax-shipping-for-woocommerce' ),
	);
	return isset( $words[ $status ] ) ? $words[ $status ] : '';
}
