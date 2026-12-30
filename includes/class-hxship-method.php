<?php
/**
 * The delivery option of the checkout. It belongs to no zone, so the one switch in our settings is enough.
 *
 * @package HerbaxShipping
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Hxship_Method extends WC_Shipping_Method {

	public function __construct() {
		parent::__construct();
		$this->id                 = 'hxship';
		$this->method_title       = __( 'Herbax Shipping', 'herbax-shipping-for-woocommerce' );
		$this->method_description = __( 'Courier charge and delivery date by pincode.', 'herbax-shipping-for-woocommerce' );
		$this->supports           = array();
		$this->enabled            = 'yes';
		$this->title              = hxship_settings()['title'];
	}

	/**
	 * Adds our one charge.
	 *
	 * @param array $package What is sent, and where to.
	 */
	public function calculate_shipping( $package = array() ) {
		$set = hxship_settings();
		$to  = isset( $package['destination'] ) ? $package['destination'] : array();
		$pin = hxship_pincode( isset( $to['country'] ) ? $to['country'] : '', isset( $to['postcode'] ) ? $to['postcode'] : '' );
		if ( '' === $pin || 'INR' !== get_woocommerce_currency() ) {
			return; // Our charges are in rupees.
		}
		list( $grams, $size ) = hxship_parcel_of( $package['contents'] );
		$answer               = hxship_quote( $pin, $grams, $size );
		$failed               = is_wp_error( $answer ) || null === $answer['served'];
		if ( ! $failed && ! $answer['served'] ) {
			return; // No courier goes there.
		}
		if ( 'fixed' === $set['mode'] ) {
			$cost = (float) $set['fixed'];
		} elseif ( $failed ) {
			if ( '' === $set['fallback'] ) {
				return;
			}
			$cost = (float) $set['fallback'];
		} else {
			$cost = max( 0, (float) $answer['price'] + (float) $set['extra'] );
		}
		if ( '' !== $set['free_from'] && isset( $package['contents_cost'] ) && (float) $package['contents_cost'] >= (float) $set['free_from'] ) {
			$cost = 0;
		}
		$label = $this->title;
		if ( $set['date'] && ! $failed && ! empty( $answer['days'] ) ) {
			$day = wp_date( 'j M', time() + ( (int) $answer['days'] + (int) $set['handling'] ) * DAY_IN_SECONDS, new DateTimeZone( 'Asia/Kolkata' ) );
			/* translators: 1: name of the delivery option, 2: a day, like 29 Dec. */
			$label = sprintf( __( '%1$s, by %2$s', 'herbax-shipping-for-woocommerce' ), $label, $day );
		}
		$this->add_rate(
			array(
				'id'      => $this->id,
				'label'   => $label,
				'cost'    => $cost,
				'package' => $package,
			)
		);
	}
}
