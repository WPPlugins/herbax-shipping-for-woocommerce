<?php
/**
 * WooCommerce > Herbax Shipping: connect, choose what customers see, try a pincode.
 *
 * @package HerbaxShipping
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'admin_menu',
	function () {
		$hook = add_submenu_page( 'woocommerce', __( 'Herbax Shipping', 'herbax-shipping-for-woocommerce' ), __( 'Herbax Shipping', 'herbax-shipping-for-woocommerce' ), 'manage_woocommerce', 'hxship', 'hxship_page' );
		add_action(
			'load-' . $hook,
			function () {
				hxship_finish_connect();
				hxship_save();
			}
		);
	},
	60
);

add_action(
	'admin_init',
	function () {
		wp_add_privacy_policy_content(
			__( 'Herbax Shipping for WooCommerce', 'herbax-shipping-for-woocommerce' ),
			wp_kses_post(
				'<p>' . __( 'We use Herbax to ship our orders. At checkout, your pincode and the weight and size of your parcel are sent to Herbax to find the delivery charge and date. When you order, your name, address, phone number and the contents of your order are shared with Herbax and with the courier who delivers your parcel.', 'herbax-shipping-for-woocommerce' )
				. ' <a href="https://herbax.in/privacy-policy">' . __( 'Herbax privacy policy', 'herbax-shipping-for-woocommerce' ) . '</a></p>'
			)
		);
	}
);

/** The settings as typed, with what is wrong with them. */
function hxship_read_form() {
	check_admin_referer( 'hxship_save' );
	$new    = hxship_settings();
	$errors = array();
	foreach ( array( 'rates', 'cod', 'tracking', 'date' ) as $k ) {
		$new[ $k ] = empty( $_POST[ $k ] ) ? 0 : 1;
	}
	$new['mode']  = isset( $_POST['mode'] ) && 'fixed' === sanitize_key( wp_unslash( $_POST['mode'] ) ) ? 'fixed' : 'courier';
	$new['title'] = isset( $_POST['title'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['title'] ) ), 0, 60 ) : '';
	if ( '' === $new['title'] ) {
		$new['title'] = __( 'Standard delivery', 'herbax-shipping-for-woocommerce' );
	}
	$new['handling'] = isset( $_POST['handling'] ) ? min( 15, absint( wp_unslash( $_POST['handling'] ) ) ) : 1;
	foreach ( array( 'fixed', 'extra', 'free_from', 'fallback' ) as $k ) {
		$typed     = isset( $_POST[ $k ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) ) : '';
		$new[ $k ] = $typed;
		if ( '' !== $typed && ( ! preg_match( '/^\d{1,6}(\.\d{1,2})?$/', $typed ) ) ) {
			$errors[ $k ] = __( 'Enter an amount in rupees, like 60.', 'herbax-shipping-for-woocommerce' );
		}
	}
	if ( $new['rates'] && 'fixed' === $new['mode'] && '' === $new['fixed'] ) {
		$errors['fixed'] = __( 'Enter the charge your customers pay.', 'herbax-shipping-for-woocommerce' );
	}
	if ( $new['rates'] && 'courier' === $new['mode'] && '' === $new['fallback'] ) {
		$errors['fallback'] = __( 'Enter a charge for the moments when no courier answers, so checkout never stops.', 'herbax-shipping-for-woocommerce' );
	}
	return array( $new, $errors );
}

function hxship_save( $give = false ) {
	static $form = null;
	if ( $give ) {
		return $form;
	}
	if ( ! isset( $_POST['hxship_save'] ) || ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in hxship_read_form().
		return null;
	}
	$form = hxship_read_form();
	if ( ! $form[1] ) {
		update_option( 'hxship_settings', $form[0], false );
		hxship_forget_answers();
		wp_safe_redirect( hxship_page_url( array( 'said' => 'saved' ) ) );
		exit;
	}
	return null;
}

/** Our own files, on our own page and on the order screens only. */
function hxship_assets() {
	wp_enqueue_style( 'hxship-admin', plugins_url( 'assets/admin.css', HXSHIP_FILE ), array(), HXSHIP_VERSION );
	wp_enqueue_script( 'hxship-admin', plugins_url( 'assets/admin.js', HXSHIP_FILE ), array(), HXSHIP_VERSION, true );
	wp_localize_script(
		'hxship-admin',
		'hxshipData',
		array(
			'url'   => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'hxship' ),
			'label' => hxship_labels_url( 'IDS' ),
			'words' => array(
				'wait'    => __( 'One moment...', 'herbax-shipping-for-woocommerce' ),
				'failed'  => __( 'That did not work. Reload this page and try again.', 'herbax-shipping-for-woocommerce' ),
				'booking' => __( 'Booking...', 'herbax-shipping-for-woocommerce' ),
				'booked'  => __( 'Booked', 'herbax-shipping-for-woocommerce' ),
				'look'    => __( 'Look now', 'herbax-shipping-for-woocommerce' ),
				'prices'  => __( 'See prices', 'herbax-shipping-for-woocommerce' ),
				'label'   => __( 'Print label', 'herbax-shipping-for-woocommerce' ),
				'cancel'  => __( 'Cancel parcel', 'herbax-shipping-for-woocommerce' ),
				'sure'    => __( 'Cancel this parcel? The money goes back to your wallet.', 'herbax-shipping-for-woocommerce' ),
				'none'    => __( 'No courier', 'herbax-shipping-for-woocommerce' ),
				'skip'    => __( 'Do not book', 'herbax-shipping-for-woocommerce' ),
				'leave'   => __( 'Orders are still being booked. If you leave now, the rest will not be booked.', 'herbax-shipping-for-woocommerce' ),
				/* translators: 1: number of parcels, 2: amount in rupees. */
				'total'   => __( '%1$s to book, Rs %2$s', 'herbax-shipping-for-woocommerce' ),
				/* translators: 1: parcels booked, 2: parcels chosen. */
				'done'    => __( '%1$s of %2$s booked.', 'herbax-shipping-for-woocommerce' ),
			),
		)
	);
}

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( 'woocommerce_page_hxship' === $hook ) {
			hxship_assets();
		}
	}
);

/** One place for all messages of our page. */
function hxship_message() {
	$said = isset( $_GET['said'] ) ? sanitize_key( wp_unslash( $_GET['said'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses one of our own sentences.
	if ( '' === $said ) {
		return;
	}
	$good = array(
		'connected'    => __( 'Connected to Herbax. Now choose what your customers see.', 'herbax-shipping-for-woocommerce' ),
		'saved'        => __( 'Saved.', 'herbax-shipping-for-woocommerce' ),
		'disconnected' => __( 'The plugin is disconnected. Your customers no longer see anything from Herbax.', 'herbax-shipping-for-woocommerce' ),
	);
	if ( isset( $good[ $said ] ) ) {
		$text = $good[ $said ];
	} elseif ( 'denied' === $said ) {
		$text = __( 'You did not allow the connection, so nothing has changed.', 'herbax-shipping-for-woocommerce' );
	} elseif ( 'key_failed' === $said ) {
		$text = __( 'Connected, but WooCommerce did not let us make a key for your orders. Connect your store in Herbax under Connected stores.', 'herbax-shipping-for-woocommerce' );
	} else {
		$text = hxship_say( $said );
	}
	$kind = isset( $good[ $said ] ) ? 'success' : ( 'denied' === $said ? 'info' : 'error' );
	echo '<div class="notice notice-' . esc_attr( $kind ) . ' is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
}

function hxship_page() {
	$book = isset( $_GET['view'] ) && 'book' === sanitize_key( wp_unslash( $_GET['view'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses the screen.
	echo '<div class="wrap hxship">';
	if ( $book && hxship_connected() ) {
		hxship_book_page();
		echo '</div>';
		return;
	}
	echo '<h1>' . esc_html__( 'Herbax Shipping', 'herbax-shipping-for-woocommerce' ) . '</h1>';
	hxship_message();
	if ( hxship_connected() ) {
		hxship_status_card();
		if ( ! in_array( get_option( 'hxship_problem' ), array( 'plugin_signed_out', 'other_site' ), true ) ) {
			hxship_form();
			hxship_try_card();
		}
		hxship_disconnect_card();
	} else {
		hxship_intro();
	}
	echo '</div>';
}

function hxship_connect_button( $label ) {
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="hxship_connect">
		<?php wp_nonce_field( 'hxship_connect' ); ?>
		<button type="submit" class="button button-primary button-hero" <?php disabled( ! hxship_is_secure() ); ?>><?php echo esc_html( $label ); ?></button>
	</form>
	<?php
	if ( ! hxship_is_secure() ) {
		echo '<p class="hxship-bad">' . esc_html__( 'Your website must use https before you can connect. Ask your hosting company to switch on SSL, then change both addresses in Settings > General to https.', 'herbax-shipping-for-woocommerce' ) . '</p>';
	}
}

function hxship_intro() {
	?>
	<div class="hxship-card hxship-intro">
		<h2><?php esc_html_e( 'Connect your store to Herbax', 'herbax-shipping-for-woocommerce' ); ?></h2>
		<p><?php esc_html_e( 'Ship your own orders at Herbax courier rates. No monthly fee: you pay for each parcel from your prepaid wallet.', 'herbax-shipping-for-woocommerce' ); ?></p>
		<ul class="hxship-list">
			<li><?php esc_html_e( 'Delivery charge and date at checkout, by pincode', 'herbax-shipping-for-woocommerce' ); ?></li>
			<li><?php esc_html_e( 'COD offered only where the courier collects it', 'herbax-shipping-for-woocommerce' ); ?></li>
			<li><?php esc_html_e( 'Parcel tracking in the customer\'s account', 'herbax-shipping-for-woocommerce' ); ?></li>
			<li><?php esc_html_e( 'Book parcels and print labels from your order page', 'herbax-shipping-for-woocommerce' ); ?></li>
		</ul>
		<?php hxship_connect_button( __( 'Connect to Herbax', 'herbax-shipping-for-woocommerce' ) ); ?>
		<p class="description"><?php esc_html_e( 'You sign in to Herbax and allow it there. This also connects your orders: Herbax gets a WooCommerce key to read orders to ship, with the customer\'s name, address and phone number, and to write tracking numbers back. Your customers see nothing new until you switch it on.', 'herbax-shipping-for-woocommerce' ); ?></p>
		<p>
			<a href="<?php echo esc_url( HXSHIP_PANEL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open a Herbax shipping account', 'herbax-shipping-for-woocommerce' ); ?></a>
			<a href="https://herbax.in/terms-and-conditions" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Terms', 'herbax-shipping-for-woocommerce' ); ?></a>
			<a href="https://herbax.in/privacy-policy" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Privacy policy', 'herbax-shipping-for-woocommerce' ); ?></a>
		</p>
	</div>
	<?php
}

/** How the connection is doing: a word, a tone, and a sentence when something is wrong. */
function hxship_standing( $state ) {
	if ( is_wp_error( $state ) ) {
		return array( __( 'Not working', 'herbax-shipping-for-woocommerce' ), 'bad', $state->get_error_message() );
	}
	if ( 'approved' !== $state['account'] ) {
		return array( __( 'Paused', 'herbax-shipping-for-woocommerce' ), 'bad', hxship_say( 'account_not_approved' ) );
	}
	$store = $state['store'];
	if ( 'live' === $store['status'] ) {
		return array( __( 'Connected', 'herbax-shipping-for-woocommerce' ), 'good', $store['error'] ? hxship_say( $store['error'] ) : '' );
	}
	if ( 'checking' === $store['status'] ) {
		return array( __( 'Connecting your orders', 'herbax-shipping-for-woocommerce' ), 'busy', $store['error'] ? hxship_say( $store['error'] ) : __( 'This usually takes a minute or two.', 'herbax-shipping-for-woocommerce' ) );
	}
	return array( __( 'Orders not connected', 'herbax-shipping-for-woocommerce' ), 'bad', hxship_say( 'store_signed_out' ) );
}

function hxship_status_card() {
	$state                      = hxship_state( true );
	list( $word, $tone, $more ) = hxship_standing( $state );
	?>
	<div class="hxship-card" id="hxship-status" data-tone="<?php echo esc_attr( $tone ); ?>">
		<div class="hxship-row">
			<div>
				<span class="hxship-pill is-<?php echo esc_attr( $tone ); ?>"><?php echo esc_html( $word ); ?></span>
				<?php if ( ! is_wp_error( $state ) ) : ?>
					<strong class="hxship-name"><?php echo esc_html( $state['business'] ); ?></strong>
				<?php endif; ?>
			</div>
			<a class="button" href="<?php echo esc_url( HXSHIP_PANEL . '/shipping/stores' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Herbax', 'herbax-shipping-for-woocommerce' ); ?></a>
		</div>
		<?php if ( $more ) : ?>
			<p class="<?php echo 'bad' === $tone ? 'hxship-bad' : ''; ?>"><?php echo esc_html( $more ); ?></p>
		<?php endif; ?>
		<?php
		$again = is_wp_error( $state ) ? in_array( $state->get_error_code(), array( 'plugin_signed_out', 'other_site' ), true ) : in_array( $state['store']['status'], array( 'signed_out', 'connecting', 'disconnected' ), true );
		if ( $again ) {
			hxship_connect_button( __( 'Connect again', 'herbax-shipping-for-woocommerce' ) );
		}
		?>
		<?php if ( ! is_wp_error( $state ) ) : ?>
			<dl class="hxship-facts">
				<div><dt><?php esc_html_e( 'Pickup pincode', 'herbax-shipping-for-woocommerce' ); ?></dt><dd><?php echo esc_html( $state['pickup_pincode'] ? $state['pickup_pincode'] : '-' ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Weight when a product has none', 'herbax-shipping-for-woocommerce' ); ?></dt><dd><?php echo esc_html( $state['default_weight_g'] ? $state['default_weight_g'] . ' g' : __( 'Not set', 'herbax-shipping-for-woocommerce' ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Booking from WordPress', 'herbax-shipping-for-woocommerce' ); ?></dt><dd><?php echo esc_html( $state['books'] ? __( 'On', 'herbax-shipping-for-woocommerce' ) : __( 'Off', 'herbax-shipping-for-woocommerce' ) ); ?></dd></div>
				<?php if ( null !== $state['balance'] ) : ?>
					<div><dt><?php esc_html_e( 'Wallet', 'herbax-shipping-for-woocommerce' ); ?></dt><dd>Rs <?php echo esc_html( number_format_i18n( (float) $state['balance'], 2 ) ); ?></dd></div>
				<?php endif; ?>
			</dl>
			<p class="description"><?php esc_html_e( 'You change these in Herbax, under Connected stores.', 'herbax-shipping-for-woocommerce' ); ?></p>
		<?php endif; ?>
	</div>
	<?php
}

function hxship_field( $set, $errors, $name, $label, $hint = '' ) {
	$bad = isset( $errors[ $name ] );
	?>
	<div class="hxship-field">
		<label for="hxship-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $label ); ?></label>
		<span class="hxship-money"><span aria-hidden="true">Rs</span><input type="text" inputmode="decimal" id="hxship-<?php echo esc_attr( $name ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $set[ $name ] ); ?>" aria-describedby="hxship-<?php echo esc_attr( $name ); ?>-h" <?php echo $bad ? 'aria-invalid="true"' : ''; ?>></span>
		<p id="hxship-<?php echo esc_attr( $name ); ?>-h" class="<?php echo $bad ? 'hxship-bad' : 'description'; ?>"><?php echo esc_html( $bad ? $errors[ $name ] : $hint ); ?></p>
	</div>
	<?php
}

function hxship_switch( $set, $name, $label, $hint, $off = false ) {
	?>
	<label class="hxship-switch">
		<input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( $set[ $name ] && ! $off ); ?> <?php disabled( $off ); ?>>
		<span><strong><?php echo esc_html( $label ); ?></strong><small><?php echo esc_html( $hint ); ?></small></span>
	</label>
	<?php
}

function hxship_form() {
	$form = hxship_save( true );
	$set  = $form ? $form[0] : hxship_settings();
	$bad  = $form ? $form[1] : array();
	$inr  = 'INR' === get_woocommerce_currency();
	if ( $bad ) {
		echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Not saved yet. Correct the fields marked in red.', 'herbax-shipping-for-woocommerce' ) . '</p></div>';
	}
	?>
	<form method="post" class="hxship-card" action="<?php echo esc_url( hxship_page_url() ); ?>">
		<h2><?php esc_html_e( 'What your customers see', 'herbax-shipping-for-woocommerce' ); ?></h2>
		<?php
		wp_nonce_field( 'hxship_save' );
		hxship_switch( $set, 'rates', __( 'Delivery charge at checkout', 'herbax-shipping-for-woocommerce' ), $inr ? __( 'Shown next to the delivery options you already have. If you want only this one, remove the others in WooCommerce > Settings > Shipping.', 'herbax-shipping-for-woocommerce' ) : __( 'Your store currency must be the Indian rupee.', 'herbax-shipping-for-woocommerce' ), ! $inr );
		?>
		<div class="hxship-more" data-for="rates">
			<fieldset>
				<legend><?php esc_html_e( 'Customer pays', 'herbax-shipping-for-woocommerce' ); ?></legend>
				<label><input type="radio" name="mode" value="courier" <?php checked( 'courier', $set['mode'] ); ?>> <?php esc_html_e( 'The courier charge', 'herbax-shipping-for-woocommerce' ); ?></label>
				<label><input type="radio" name="mode" value="fixed" <?php checked( 'fixed', $set['mode'] ); ?>> <?php esc_html_e( 'The same charge everywhere', 'herbax-shipping-for-woocommerce' ); ?></label>
			</fieldset>
			<div class="hxship-grid">
				<div data-mode="fixed"><?php hxship_field( $set, $bad, 'fixed', __( 'Charge', 'herbax-shipping-for-woocommerce' ), __( 'Enter 0 for free delivery everywhere.', 'herbax-shipping-for-woocommerce' ) ); ?></div>
				<div data-mode="courier"><?php hxship_field( $set, $bad, 'extra', __( 'Add for packing', 'herbax-shipping-for-woocommerce' ), __( 'Added to the courier charge. Leave empty for none.', 'herbax-shipping-for-woocommerce' ) ); ?></div>
				<div data-mode="courier"><?php hxship_field( $set, $bad, 'fallback', __( 'Charge when no courier answers', 'herbax-shipping-for-woocommerce' ), __( 'Keeps checkout working if Herbax or the courier is down.', 'herbax-shipping-for-woocommerce' ) ); ?></div>
				<div><?php hxship_field( $set, $bad, 'free_from', __( 'Free delivery from', 'herbax-shipping-for-woocommerce' ), __( 'Order value after discounts. Leave empty for never.', 'herbax-shipping-for-woocommerce' ) ); ?></div>
				<div class="hxship-field">
					<label for="hxship-title"><?php esc_html_e( 'Name at checkout', 'herbax-shipping-for-woocommerce' ); ?></label>
					<input type="text" id="hxship-title" name="title" maxlength="60" value="<?php echo esc_attr( $set['title'] ); ?>">
				</div>
				<div class="hxship-field">
					<label for="hxship-handling"><?php esc_html_e( 'Days you need to pack', 'herbax-shipping-for-woocommerce' ); ?></label>
					<input type="number" id="hxship-handling" name="handling" min="0" max="15" value="<?php echo esc_attr( $set['handling'] ); ?>">
					<p class="description"><?php esc_html_e( 'Added to the courier\'s delivery time.', 'herbax-shipping-for-woocommerce' ); ?></p>
				</div>
			</div>
			<label><input type="checkbox" name="date" value="1" <?php checked( $set['date'] ); ?>> <?php esc_html_e( 'Show the expected delivery date', 'herbax-shipping-for-woocommerce' ); ?></label>
			<p class="description"><?php esc_html_e( 'If you have set a shipping tax in WooCommerce, it is added to this charge.', 'herbax-shipping-for-woocommerce' ); ?></p>
		</div>
		<?php
		hxship_switch( $set, 'cod', __( 'COD only where it is available', 'herbax-shipping-for-woocommerce' ), __( 'Hides Cash on delivery when the courier does not collect cash at the customer\'s pincode. Switch on Cash on delivery in WooCommerce first.', 'herbax-shipping-for-woocommerce' ) );
		hxship_switch( $set, 'tracking', __( 'Tracking on the customer\'s order page', 'herbax-shipping-for-woocommerce' ), __( 'Shows where the parcel is, in My account > Orders.', 'herbax-shipping-for-woocommerce' ) );
		?>
		<p><button type="submit" name="hxship_save" value="1" class="button button-primary"><?php esc_html_e( 'Save changes', 'herbax-shipping-for-woocommerce' ); ?></button></p>
	</form>
	<?php
}

function hxship_try_card() {
	?>
	<form class="hxship-card" id="hxship-try">
		<h2><?php esc_html_e( 'Try a pincode', 'herbax-shipping-for-woocommerce' ); ?></h2>
		<p><?php esc_html_e( 'See what the courier answers before you switch anything on.', 'herbax-shipping-for-woocommerce' ); ?></p>
		<div class="hxship-inline">
			<label><?php esc_html_e( 'Pincode', 'herbax-shipping-for-woocommerce' ); ?> <input type="text" name="pincode" inputmode="numeric" maxlength="6" required pattern="[1-9][0-9]{5}" title="<?php esc_attr_e( '6 digits', 'herbax-shipping-for-woocommerce' ); ?>"></label>
			<label><?php esc_html_e( 'Weight in grams', 'herbax-shipping-for-woocommerce' ); ?> <input type="number" name="grams" min="1" max="50000" value="500" required></label>
			<button type="submit" class="button"><?php esc_html_e( 'Check', 'herbax-shipping-for-woocommerce' ); ?></button>
		</div>
		<p id="hxship-try-out" role="status"></p>
	</form>
	<?php
}

function hxship_disconnect_card() {
	?>
	<details class="hxship-card">
		<summary><?php esc_html_e( 'Disconnect the plugin', 'herbax-shipping-for-woocommerce' ); ?></summary>
		<p><?php esc_html_e( 'Customers no longer see charges, COD checks and tracking from Herbax, and you cannot book from WordPress. Your orders still go to Herbax: to stop that too, disconnect the store in Herbax under Connected stores.', 'herbax-shipping-for-woocommerce' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="hxship_disconnect">
			<?php wp_nonce_field( 'hxship_disconnect' ); ?>
			<button type="submit" class="button hxship-danger"><?php esc_html_e( 'Disconnect', 'herbax-shipping-for-woocommerce' ); ?></button>
		</form>
	</details>
	<?php
}

/** Every ajax call of ours starts here. */
function hxship_ajax_start( $cap ) {
	check_ajax_referer( 'hxship', 'nonce' );
	if ( ! current_user_can( $cap ) ) {
		wp_send_json_error( array( 'text' => __( 'You are not allowed to do this.', 'herbax-shipping-for-woocommerce' ) ), 403 );
	}
}

add_action(
	'wp_ajax_hxship_try',
	function () {
		hxship_ajax_start( 'manage_woocommerce' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in hxship_ajax_start().
		$r = hxship_call(
			'/rates',
			array(
				'pincode' => isset( $_POST['pincode'] ) ? sanitize_text_field( wp_unslash( $_POST['pincode'] ) ) : '',
				'grams'   => isset( $_POST['grams'] ) ? absint( wp_unslash( $_POST['grams'] ) ) : 0,
				'cod'     => true,
			),
			10
		);
		// phpcs:enable
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'text' => $r->get_error_message() ) );
		}
		if ( null === $r['served'] ) {
			wp_send_json_error( array( 'text' => __( 'The courier did not answer in time. Your customers would see your charge for such moments. Try again in a minute.', 'herbax-shipping-for-woocommerce' ) ) );
		}
		if ( ! $r['served'] ) {
			wp_send_json_success( array( 'text' => __( 'No courier delivers to this pincode.', 'herbax-shipping-for-woocommerce' ) ) );
		}
		if ( null === $r['cod'] ) {
			$cod = __( 'COD: no answer yet', 'herbax-shipping-for-woocommerce' );
		} else {
			$cod = $r['cod'] ? __( 'COD available', 'herbax-shipping-for-woocommerce' ) : __( 'No COD', 'herbax-shipping-for-woocommerce' );
		}
		/* translators: 1: courier, 2: amount in rupees, 3: number of days, or a dash. */
		$text = sprintf( __( '%1$s: Rs %2$s, delivery time in days: %3$s.', 'herbax-shipping-for-woocommerce' ), $r['courier'], number_format_i18n( (float) $r['price'], 2 ), $r['days'] ? $r['days'] : '-' );
		wp_send_json_success( array( 'text' => $text . ' ' . $cod . '.' ) );
	}
);

add_action(
	'wp_ajax_hxship_status',
	function () {
		hxship_ajax_start( 'manage_woocommerce' );
		wp_send_json_success( array( 'tone' => hxship_standing( hxship_state( true ) )[1] ) );
	}
);
