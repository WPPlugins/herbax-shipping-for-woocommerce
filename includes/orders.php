<?php
/**
 * Orders in WordPress: the box on one order, the column in the list, and booking or printing many at once.
 * Works with both kinds of WooCommerce order storage.
 *
 * @package HerbaxShipping
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function hxship_order_screen() {
	return function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
}

/** The names of the order details Herbax can miss. */
function hxship_field_names( $keys ) {
	$names = array(
		'name'       => __( 'name', 'herbax-shipping-for-woocommerce' ),
		'phone'      => __( 'phone number', 'herbax-shipping-for-woocommerce' ),
		'line1'      => __( 'address', 'herbax-shipping-for-woocommerce' ),
		'city'       => __( 'city', 'herbax-shipping-for-woocommerce' ),
		'state'      => __( 'state', 'herbax-shipping-for-woocommerce' ),
		'pincode'    => __( 'pincode', 'herbax-shipping-for-woocommerce' ),
		'weight_g'   => __( 'weight', 'herbax-shipping-for-woocommerce' ),
		'items'      => __( 'products', 'herbax-shipping-for-woocommerce' ),
		'cod_amount' => __( 'COD amount', 'herbax-shipping-for-woocommerce' ),
	);
	$out   = array();
	foreach ( (array) $keys as $k ) {
		$out[] = isset( $names[ $k ] ) ? $names[ $k ] : __( 'order details', 'herbax-shipping-for-woocommerce' );
	}
	return implode( ', ', array_unique( $out ) );
}

/**
 * One order as our script shows it: only words, links and what may be done.
 *
 * @param int   $id  WooCommerce order id.
 * @param array $row Herbax's answer for it.
 */
function hxship_view( $id, $row ) {
	$v    = array(
		'id'    => $id,
		'pill' => '',
		'tone'  => 'plain',
		'lines' => array(),
		'link'  => null,
		'open'  => null,
		'do'    => array(),
	);
	$what = isset( $row['state'] ) ? $row['state'] : 'none';
	if ( 'none' === $what ) {
		$v['lines'][] = hxship_say( 'order_not_here' ) . ' ' . __( 'Paid and COD orders arrive by themselves within a few minutes.', 'herbax-shipping-for-woocommerce' );
		$v['do'][]    = 'look';
		return $v;
	}
	if ( 'needs' === $what ) {
		$v['pill'] = __( 'Details missing', 'herbax-shipping-for-woocommerce' );
		$v['tone'] = 'warn';
		/* translators: %s: list of what is missing. */
		$v['lines'][] = sprintf( __( 'Missing or not correct: %s.', 'herbax-shipping-for-woocommerce' ), hxship_field_names( isset( $row['missing'] ) ? $row['missing'] : array() ) );
		$v['open']    = array( __( 'Complete it in Herbax', 'herbax-shipping-for-woocommerce' ), HXSHIP_PANEL . '/shipping/orders/store' );
		return $v;
	}
	if ( 'added' !== $what ) {
		$why          = isset( $row['reason'] ) ? $row['reason'] : '';
		$reasons      = array(
			'abroad'  => __( 'Not shipped with Herbax: the address is outside India.', 'herbax-shipping-for-woocommerce' ),
			'digital' => __( 'Nothing to ship in this order.', 'herbax-shipping-for-woocommerce' ),
			'pickup'  => __( 'The customer collects this order.', 'herbax-shipping-for-woocommerce' ),
		);
		$v['lines'][] = isset( $reasons[ $why ] ) ? $reasons[ $why ] : __( 'This order was closed before it was shipped.', 'herbax-shipping-for-woocommerce' );
		return $v;
	}
	$tones     = array(
		'delivered' => 'good',
		'ready'     => 'busy',
		'on_way'    => 'busy',
		'booking'   => 'busy',
		'ndr'       => 'warn',
		'rto'       => 'warn',
		'lost'      => 'bad',
	);
	$v['pill'] = hxship_status_word( $row['status'] );
	$v['tone'] = isset( $tones[ $row['status'] ] ) ? $tones[ $row['status'] ] : 'plain';
	$v['open'] = array( __( 'Open in Herbax', 'herbax-shipping-for-woocommerce' ), HXSHIP_PANEL . '/shipping/orders/' . absint( $row['id'] ) );
	if ( 'to_ship' === $row['status'] ) {
		if ( $row['problem'] ) {
			/* translators: %s: what the courier said. */
			$v['lines'][] = sprintf( __( 'The last booking did not go through: %s', 'herbax-shipping-for-woocommerce' ), $row['problem'] );
		}
		if ( hxship_may_book() ) {
			$v['do'][] = 'prices';
		}
		return $v;
	}
	if ( 'booking' === $row['status'] ) {
		$v['lines'][] = hxship_say( 'booking_open' );
		return $v;
	}
	if ( $row['awb'] ) {
		$v['link']    = array( $row['courier'] . ' ' . $row['awb'], (string) $row['link'] );
		$v['lines'][] = null !== $row['price'] ? 'Rs ' . number_format_i18n( (float) $row['price'], 2 ) . ( $row['billed_g'] ? ', ' . number_format_i18n( (int) $row['billed_g'] ) . ' g' : '' ) : '';
		if ( $row['words'] ) {
			$v['lines'][] = $row['words'] . ( $row['location'] ? ', ' . $row['location'] : '' );
		}
	}
	if ( hxship_may_book() ) {
		if ( ! empty( $row['label'] ) ) {
			$v['do'][] = 'label';
		}
		if ( ! empty( $row['can_cancel'] ) ) {
			$v['do'][] = 'cancel';
		}
	}
	$v['lines'] = array_values( array_filter( $v['lines'] ) );
	return $v;
}

/* ---- the box on one order ---- */

add_action(
	'add_meta_boxes',
	function ( $screen, $post = null ) {
		if ( hxship_order_screen() !== $screen || ! hxship_connected() ) {
			return;
		}
		$order = $post instanceof WC_Order ? $post : ( $post instanceof WP_Post ? wc_get_order( $post->ID ) : false );
		if ( $order instanceof WC_Order && 'auto-draft' !== $order->get_status() ) {
			add_meta_box( 'hxship-order', __( 'Herbax Shipping', 'herbax-shipping-for-woocommerce' ), 'hxship_box', $screen, 'side', 'high' );
		}
	},
	10,
	2
);

function hxship_box( $post ) {
	$id = $post instanceof WC_Order ? $post->get_id() : $post->ID;
	echo '<div class="hxship-box" data-order="' . esc_attr( $id ) . '" aria-live="polite"><p>' . esc_html__( 'One moment...', 'herbax-shipping-for-woocommerce' ) . '</p></div>';
}

/* ---- the list ---- */

function hxship_add_column( $columns ) {
	if ( ! hxship_connected() ) {
		return $columns;
	}
	$out = array();
	foreach ( $columns as $k => $label ) {
		$out[ $k ] = $label;
		if ( 'order_status' === $k ) {
			$out['hxship'] = __( 'Herbax parcel', 'herbax-shipping-for-woocommerce' );
		}
	}
	return $out;
}
add_filter( 'manage_woocommerce_page_wc-orders_columns', 'hxship_add_column', 20 );
add_filter( 'manage_edit-shop_order_columns', 'hxship_add_column', 20 );

function hxship_fill_column( $column, $order ) {
	if ( 'hxship' === $column ) {
		echo '<span class="hxship-cell" data-order="' . esc_attr( $order instanceof WC_Order ? $order->get_id() : $order ) . '">&hellip;</span>';
	}
}
add_action( 'manage_woocommerce_page_wc-orders_custom_column', 'hxship_fill_column', 10, 2 );
add_action( 'manage_shop_order_posts_custom_column', 'hxship_fill_column', 10, 2 );

function hxship_bulk( $actions ) {
	if ( hxship_connected() && hxship_may_book() ) {
		$actions['hxship_book']   = __( 'Book with Herbax', 'herbax-shipping-for-woocommerce' );
		$actions['hxship_labels'] = __( 'Print Herbax labels', 'herbax-shipping-for-woocommerce' );
	}
	return $actions;
}
add_filter( 'bulk_actions-woocommerce_page_wc-orders', 'hxship_bulk' );
add_filter( 'bulk_actions-edit-shop_order', 'hxship_bulk' );

function hxship_handle_bulk( $back, $action, $ids ) {
	$ids = implode( ',', array_slice( array_map( 'absint', (array) $ids ), 0, 50 ) );
	if ( 'hxship_book' === $action ) {
		return hxship_page_url(
			array(
				'view' => 'book',
				'ids'  => $ids,
			)
		);
	}
	return 'hxship_labels' === $action ? hxship_labels_url( $ids ) : $back;
}
add_filter( 'handle_bulk_actions-woocommerce_page_wc-orders', 'hxship_handle_bulk', 10, 3 );
add_filter( 'handle_bulk_actions-edit-shop_order', 'hxship_handle_bulk', 10, 3 );

function hxship_labels_url( $ids ) {
	return add_query_arg(
		array(
			'action'   => 'hxship_labels',
			'ids'      => $ids,
			'_wpnonce' => wp_create_nonce( 'hxship_labels' ),
		),
		admin_url( 'admin-post.php' )
	);
}

add_action(
	'admin_enqueue_scripts',
	function () {
		$screen = get_current_screen();
		if ( $screen && hxship_connected() && in_array( $screen->id, array( hxship_order_screen(), 'edit-shop_order' ), true ) ) {
			hxship_assets();
		}
	}
);

/** When the connection is broken, say so where parcels are booked, and nowhere else. */
add_action(
	'admin_notices',
	function () {
		$problem = (string) get_option( 'hxship_problem' );
		$screen  = get_current_screen();
		if ( '' === $problem || ! hxship_connected() || ! $screen || ! in_array( $screen->id, array( hxship_order_screen(), 'edit-shop_order' ), true ) || ! current_user_can( 'manage_woocommerce' ) || get_user_meta( get_current_user_id(), 'hxship_hid', true ) === $problem ) {
			return;
		}
		echo '<div class="notice notice-warning is-dismissible" data-hxship-problem="' . esc_attr( $problem ) . '"><p><strong>' . esc_html__( 'Herbax Shipping:', 'herbax-shipping-for-woocommerce' ) . '</strong> ' . esc_html( hxship_say( $problem ) ) . ' <a href="' . esc_url( hxship_page_url() ) . '">' . esc_html__( 'Open settings', 'herbax-shipping-for-woocommerce' ) . '</a></p></div>';
	}
);

add_action(
	'wp_ajax_hxship_hide',
	function () {
		hxship_ajax_start( 'manage_woocommerce' );
		$problem = isset( $_POST['problem'] ) ? sanitize_key( wp_unslash( $_POST['problem'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in hxship_ajax_start().
		update_user_meta( get_current_user_id(), 'hxship_hid', $problem );
		wp_send_json_success();
	}
);

/* ---- booking many ---- */

function hxship_book_page() {
	$ids = isset( $_GET['ids'] ) ? sanitize_text_field( wp_unslash( $_GET['ids'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- shows a list; booking itself has a nonce.
	$ids = array_slice( array_values( array_unique( array_filter( array_map( 'absint', explode( ',', $ids ) ) ) ) ), 0, 50 );
	echo '<h1>' . esc_html__( 'Book with Herbax', 'herbax-shipping-for-woocommerce' ) . '</h1>';
	if ( ! $ids || ! hxship_may_book() ) {
		echo '<div class="notice notice-error inline"><p>' . esc_html( hxship_say( $ids ? 'booking_not_allowed' : 'choose_orders' ) ) . '</p></div>';
		return;
	}
	$state = hxship_state( true );
	?>
	<p><?php esc_html_e( 'The cheapest courier is chosen for each order. Nothing is booked until you press the button.', 'herbax-shipping-for-woocommerce' ); ?></p>
	<div class="hxship-table"><table class="widefat striped" id="hxship-many" data-balance="<?php echo esc_attr( is_wp_error( $state ) ? '' : $state['balance'] ); ?>">
		<thead><tr>
			<th scope="col"><?php esc_html_e( 'Order', 'herbax-shipping-for-woocommerce' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Customer', 'herbax-shipping-for-woocommerce' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Courier', 'herbax-shipping-for-woocommerce' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Result', 'herbax-shipping-for-woocommerce' ); ?></th>
		</tr></thead>
		<tbody>
		<?php
		foreach ( $ids as $id ) :
			$order = wc_get_order( $id );
			if ( ! $order instanceof WC_Order || ! current_user_can( 'edit_shop_order', $id ) ) {
				continue;
			}
			$to = $order->has_shipping_address() ? array( $order->get_formatted_shipping_full_name(), $order->get_shipping_city(), $order->get_shipping_postcode() ) : array( $order->get_formatted_billing_full_name(), $order->get_billing_city(), $order->get_billing_postcode() );
			?>
			<tr data-order="<?php echo esc_attr( $id ); ?>">
				<td><a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>">#<?php echo esc_html( $order->get_order_number() ); ?></a></td>
				<td><?php echo esc_html( implode( ', ', array_filter( $to ) ) ); ?></td>
				<td class="hxship-pick">&hellip;</td>
				<td class="hxship-out" role="status"></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table></div>
	<div class="hxship-bar">
		<strong id="hxship-total"></strong>
		<span id="hxship-short" class="hxship-bad" hidden><?php esc_html_e( 'Your wallet does not have enough money for all of them.', 'herbax-shipping-for-woocommerce' ); ?> <a href="<?php echo esc_url( HXSHIP_PANEL . '/shipping/payments' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Add money', 'herbax-shipping-for-woocommerce' ); ?></a></span>
		<button type="button" class="button button-primary" id="hxship-go" disabled><?php esc_html_e( 'Book these parcels', 'herbax-shipping-for-woocommerce' ); ?></button>
		<a class="button" id="hxship-print" hidden data-href="<?php echo esc_attr( hxship_labels_url( 'IDS' ) ); ?>"><?php esc_html_e( 'Print labels', 'herbax-shipping-for-woocommerce' ); ?></a>
	</div>
	<?php
}

add_action(
	'admin_post_hxship_labels',
	function () {
		check_admin_referer( 'hxship_labels' );
		$ids = isset( $_GET['ids'] ) ? sanitize_text_field( wp_unslash( $_GET['ids'] ) ) : '';
		$ids = array_filter( array_map( 'absint', explode( ',', $ids ) ) );
		$ids = array_values(
			array_filter(
				$ids,
				function ( $id ) {
					return current_user_can( 'edit_shop_order', $id );
				}
			)
		);
		$pdf = $ids ? hxship_call( '/labels', array( 'ids' => array_map( 'strval', $ids ) ), 60, true ) : new WP_Error( 'no_labels', hxship_say( 'no_labels' ) );
		if ( is_wp_error( $pdf ) ) {
			wp_die( esc_html( $pdf->get_error_message() ), '', array( 'back_link' => true ) );
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="herbax-labels-' . wp_date( 'Y-m-d-Hi' ) . '.pdf"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a PDF file, checked in hxship_call().
		exit;
	}
);

/* ---- what the script asks ---- */

/** The one order a call is about, when this user may edit it. */
function hxship_ajax_order() {
	hxship_ajax_start( 'edit_shop_orders' );
	$id = isset( $_POST['order'] ) ? absint( wp_unslash( $_POST['order'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in hxship_ajax_start().
	if ( ! $id || ! wc_get_order( $id ) || ! current_user_can( 'edit_shop_order', $id ) ) {
		wp_send_json_error( array( 'text' => __( 'You are not allowed to do this.', 'herbax-shipping-for-woocommerce' ) ), 403 );
	}
	return $id;
}

/** Sends the order as it is now, with a sentence when there is something to say. */
function hxship_ajax_done( $id, $row, $text = '', $good = true ) {
	delete_transient( 'hxship_o_' . $id );
	wp_send_json(
		array(
			'success' => $good,
			'data'    => array(
				'text' => $text,
				'view' => null === $row ? null : hxship_view( $id, $row ),
			),
		)
	);
}

add_action(
	'wp_ajax_hxship_order',
	function () {
		$id  = hxship_ajax_order();
		$all = hxship_orders( array( $id ), true );
		if ( is_wp_error( $all ) ) {
			wp_send_json_error( array( 'text' => $all->get_error_message() ) );
		}
		wp_send_json_success( array( 'view' => hxship_view( $id, isset( $all[ $id ] ) ? $all[ $id ] : array() ) ) );
	}
);

add_action(
	'wp_ajax_hxship_cells',
	function () {
		hxship_ajax_start( 'edit_shop_orders' );
		$ids = isset( $_POST['orders'] ) ? sanitize_text_field( wp_unslash( $_POST['orders'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in hxship_ajax_start().
		$ids = array_filter(
			array_map( 'absint', explode( ',', $ids ) ),
			function ( $id ) {
				return $id && current_user_can( 'edit_shop_order', $id );
			}
		);
		$out = array();
		foreach ( array_chunk( $ids, 50 ) as $some ) {
			$all = hxship_orders( $some, true );
			if ( is_wp_error( $all ) ) {
				break;
			}
			foreach ( $all as $id => $row ) {
				$v          = hxship_view( $id, $row );
				$out[ $id ] = array(
					'pill' => $v['pill'],
					'tone' => $v['tone'],
					'link' => $v['link'],
				);
			}
		}
		wp_send_json_success( array( 'cells' => (object) $out ) );
	}
);

add_action(
	'wp_ajax_hxship_look',
	function () {
		hxship_ajax_order();
		$r = hxship_call( '/look', array(), 10 );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'text' => $r->get_error_message() ) );
		}
		wp_send_json_success( array( 'text' => __( 'Herbax is looking now. This box refreshes in a minute.', 'herbax-shipping-for-woocommerce' ) ) );
	}
);

add_action(
	'wp_ajax_hxship_prices',
	function () {
		$id = hxship_ajax_order();
		$r  = hxship_call( '/orders/' . $id . '/prices', null, 25 );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'text' => $r->get_error_message() ) );
		}
		$out = array();
		foreach ( $r['options'] as $o ) {
			$ok    = true === $o['ok'] && null !== $o['price'];
			$out[] = array(
				'courier' => $o['courier'],
				'name'    => $o['label'],
				'price'   => $ok ? (float) $o['price'] : null,
				/* translators: %s: amount in rupees. */
				'button'  => $ok ? sprintf( __( 'Book for Rs %s', 'herbax-shipping-for-woocommerce' ), number_format_i18n( (float) $o['price'], 2 ) ) : '',
				/* translators: %s: number of days. */
				'note'    => $ok ? ( $o['days'] ? sprintf( __( 'Delivery in about %s days', 'herbax-shipping-for-woocommerce' ), $o['days'] ) : '' ) : ( null === $o['ok'] ? __( 'No answer right now', 'herbax-shipping-for-woocommerce' ) : __( 'Does not deliver this order', 'herbax-shipping-for-woocommerce' ) ),
			);
		}
		$balance = (float) $r['balance'];
		wp_send_json_success(
			array(
				'options' => $out,
				'balance' => $balance,
				/* translators: 1: weight in grams, 2: amount in rupees. */
				'text'    => sprintf( __( 'Charged for %1$s g. Wallet: Rs %2$s.', 'herbax-shipping-for-woocommerce' ), number_format_i18n( (int) $r['billed_g'] ), number_format_i18n( $balance, 2 ) ),
				'money'   => array( __( 'Add money', 'herbax-shipping-for-woocommerce' ), HXSHIP_PANEL . '/shipping/payments' ),
			)
		);
	}
);

add_action(
	'wp_ajax_hxship_book',
	function () {
		$id = hxship_ajax_order();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in hxship_ajax_start().
		$courier = isset( $_POST['courier'] ) ? sanitize_key( wp_unslash( $_POST['courier'] ) ) : '';
		$price   = isset( $_POST['price'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['price'] ) ) : 0;
		// phpcs:enable
		$r = hxship_call(
			'/orders/' . $id . '/book',
			array(
				'courier' => $courier,
				'price'   => $price,
			),
			75
		);
		delete_transient( 'hxship_state' );
		if ( is_wp_error( $r ) ) {
			// Without an answer the parcel may be booked all the same: show the order as Herbax has it, never "try again".
			$all  = hxship_orders( array( $id ), true );
			$text = 'no_answer' === $r->get_error_code() ? __( 'No answer from Herbax. Look at this order again in 10 minutes before you book it again.', 'herbax-shipping-for-woocommerce' ) : $r->get_error_message();
			hxship_ajax_done( $id, is_wp_error( $all ) || ! isset( $all[ $id ] ) ? null : $all[ $id ], $text, false );
		}
		if ( 'booked' === $r['state'] ) {
			hxship_ajax_done( $id, $r['order'], __( 'Booked. Print the label and stick it on the parcel.', 'herbax-shipping-for-woocommerce' ) );
		}
		$text = 'refused' === $r['state'] ? __( 'The courier did not accept this order. Your money is back in the wallet.', 'herbax-shipping-for-woocommerce' ) : hxship_say( 'booking_open' );
		hxship_ajax_done( $id, $r['order'], $text, false );
	}
);

add_action(
	'wp_ajax_hxship_cancel',
	function () {
		$id = hxship_ajax_order();
		$r  = hxship_call( '/orders/' . $id . '/cancel', array(), 60 );
		delete_transient( 'hxship_state' );
		if ( is_wp_error( $r ) ) {
			$all = hxship_orders( array( $id ), true );
			hxship_ajax_done( $id, is_wp_error( $all ) || ! isset( $all[ $id ] ) ? null : $all[ $id ], $r->get_error_message(), false );
		}
		hxship_ajax_done( $id, $r['order'], __( 'The parcel is cancelled and your money is back in the wallet.', 'herbax-shipping-for-woocommerce' ) );
	}
);
