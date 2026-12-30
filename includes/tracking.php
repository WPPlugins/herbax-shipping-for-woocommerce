<?php
/**
 * Where the parcel is, on the customer's own order page.
 *
 * @package HerbaxShipping
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'woocommerce_order_details_after_order_table',
	function ( $order ) {
		if ( ! $order instanceof WC_Order || ! hxship_connected() || ! hxship_settings()['tracking'] || is_order_received_page() || ! $order->needs_processing() ) {
			return;
		}
		$all = hxship_orders( array( $order->get_id() ) );
		$p   = is_wp_error( $all ) || empty( $all[ $order->get_id() ] ) ? array() : $all[ $order->get_id() ];
		if ( empty( $p['awb'] ) || empty( $p['link'] ) ) {
			return;
		}
		wp_enqueue_style( 'hxship-tracking', plugins_url( 'assets/tracking.css', HXSHIP_FILE ), array(), HXSHIP_VERSION );
		$zone   = new DateTimeZone( 'Asia/Kolkata' );
		$moving = in_array( $p['status'], array( 'ready', 'on_way', 'ndr' ), true );
		$events = isset( $p['events'] ) && is_array( $p['events'] ) ? array_slice( $p['events'], 0, 8 ) : array();
		?>
		<section class="hxship-track" aria-labelledby="hxship-track-h">
			<h2 id="hxship-track-h"><?php esc_html_e( 'Track your parcel', 'herbax-shipping-for-woocommerce' ); ?></h2>
			<p class="hxship-track-now"><strong><?php echo esc_html( 'ready' === $p['status'] ? __( 'Packed, waiting for the courier', 'herbax-shipping-for-woocommerce' ) : hxship_status_word( $p['status'] ) ); ?></strong>
				<?php if ( $moving && ! empty( $p['expected_on'] ) && $p['expected_on'] >= wp_date( 'Y-m-d', null, $zone ) ) : ?>
					<span>
					<?php
					/* translators: %s: a day, like 29 Dec. */
					echo esc_html( sprintf( __( 'Expected by %s', 'herbax-shipping-for-woocommerce' ), wp_date( 'j M', strtotime( $p['expected_on'] . ' 12:00:00 +0530' ), $zone ) ) );
					?>
					</span>
				<?php endif; ?>
			</p>
			<p>
				<?php
				/* translators: 1: courier, 2: tracking number. */
				echo esc_html( sprintf( __( '%1$s, tracking number %2$s', 'herbax-shipping-for-woocommerce' ), $p['courier'], $p['awb'] ) );
				?>
				<a href="<?php echo esc_url( $p['link'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open courier page', 'herbax-shipping-for-woocommerce' ); ?></a>
			</p>
			<?php if ( $events ) : ?>
				<ol>
					<?php foreach ( $events as $e ) : ?>
						<li><span><?php echo esc_html( $e['words'] ? $e['words'] : hxship_status_word( $e['status'] ) ); ?></span>
							<small><?php echo esc_html( wp_date( 'j M, g:i a', strtotime( $e['at'] ), $zone ) . ( $e['location'] ? ', ' . $e['location'] : '' ) ); ?></small></li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>
		</section>
		<?php
	}
);
