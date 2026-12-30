<?php
/**
 * Checkout: delivery charge, delivery date and COD by pincode. Works in the classic and the block checkout.
 *
 * @package HerbaxShipping
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Weight and size of a list of cart lines.
 *
 * @param array $lines Each with 'data' (product) and 'quantity'.
 * @return array Grams (0 when any product has no weight) and size in cm (only for one single piece).
 */
function hxship_parcel_of( $lines ) {
	$grams  = 0;
	$size   = array();
	$pieces = 0;
	$known  = true;
	foreach ( $lines as $line ) {
		$product = isset( $line['data'] ) ? $line['data'] : null;
		if ( ! $product instanceof WC_Product || ! $product->needs_shipping() ) {
			continue;
		}
		$count   = max( 1, (int) $line['quantity'] );
		$weight  = (float) $product->get_weight();
		$pieces += $count;
		if ( $weight <= 0 ) {
			$known = false;
			continue;
		}
		$grams += wc_get_weight( $weight, 'g' ) * $count;
		$size   = array( (float) $product->get_length(), (float) $product->get_width(), (float) $product->get_height() );
	}
	if ( 1 !== $pieces || ! $known || min( $size ? $size : array( 0 ) ) <= 0 ) {
		$size = array();
	}
	return array(
		$known ? (int) ceil( $grams ) : 0,
		array_map(
			function ( $v ) {
				return round( wc_get_dimension( $v, 'cm' ), 1 );
			},
			$size
		),
	);
}

/** The pincode when it is a full Indian one, else an empty string. */
function hxship_pincode( $country, $postcode ) {
	$pin = preg_replace( '/\s+/', '', (string) $postcode );
	return 'IN' === $country && preg_match( '/^[1-9]\d{5}$/', $pin ) ? $pin : '';
}

add_filter(
	'woocommerce_shipping_methods',
	function ( $methods ) {
		if ( hxship_connected() && hxship_settings()['rates'] ) {
			if ( ! class_exists( 'Hxship_Method' ) ) {
				require_once __DIR__ . '/class-hxship-method.php';
			}
			$methods['hxship'] = 'Hxship_Method';
		}
		return $methods;
	}
);

// WooCommerce keeps a charge until the cart changes. After a quarter of an hour it asks us again.
add_filter(
	'woocommerce_cart_shipping_packages',
	function ( $packages ) {
		if ( hxship_connected() && hxship_settings()['rates'] ) {
			foreach ( $packages as $i => $package ) {
				$packages[ $i ]['hxship'] = (int) floor( time() / ( 15 * MINUTE_IN_SECONDS ) );
			}
		}
		return $packages;
	}
);

/** COD is taken away only when the courier clearly said no. Without an answer it stays. */
function hxship_filter_gateways( $gateways ) {
	if ( ! isset( $gateways['cod'] ) || ! hxship_connected() || ! hxship_settings()['cod'] || ( is_admin() && ! wp_doing_ajax() ) ) {
		return $gateways;
	}
	$pin   = '';
	$lines = array();
	$order = is_wc_endpoint_url( 'order-pay' ) ? wc_get_order( absint( get_query_var( 'order-pay' ) ) ) : false;
	if ( $order ) {
		$there = $order->has_shipping_address();
		$pin   = hxship_pincode( $there ? $order->get_shipping_country() : $order->get_billing_country(), $there ? $order->get_shipping_postcode() : $order->get_billing_postcode() );
		foreach ( $order->get_items() as $item ) {
			$lines[] = array(
				'data'     => $item->get_product(),
				'quantity' => $item->get_quantity(),
			);
		}
	} elseif ( WC()->cart && WC()->customer && WC()->cart->needs_shipping() ) {
		$pin   = hxship_pincode( WC()->customer->get_shipping_country(), WC()->customer->get_shipping_postcode() );
		$lines = WC()->cart->get_cart();
	}
	if ( '' === $pin ) {
		return $gateways;
	}
	list( $grams, $size ) = hxship_parcel_of( $lines );
	$answer               = hxship_quote( $pin, $grams, $size );
	if ( ! is_wp_error( $answer ) && ( false === $answer['cod'] || false === $answer['served'] ) ) {
		unset( $gateways['cod'] );
	}
	return $gateways;
}
add_filter( 'woocommerce_available_payment_gateways', 'hxship_filter_gateways', 20 );
