<?php
/**
 * WPS-8357 fixture: Pro Razorpay / UPI payment link renewals.
 *
 * Razorpay's API is answered locally (pre_http_request), so no keys or network
 * are needed. Razorpay settings are restored and created orders deleted unless
 * the scenario seeds data for the browser (seed / cleanup).
 *
 * Usage (WP-CLI eval-file): wps-8357-pro-razorpay.php <scenario> <customer_id> <product_id>
 *   supported     – gateway is allowed for subscription products
 *   create_link   – renewal creates a payment link and a customer note
 *   missing_keys  – no API keys: order fails, failure hook fires
 *   api_error     – Razorpay returns an error: order fails
 *   callback      – signed callback marks the order paid, once
 *   bad_callback  – wrong signature / wrong link: order stays pending
 *   webhook       – signed payment_link.paid webhook marks the order paid
 *   bad_webhook   – wrong webhook signature: order stays pending
 *   seed          – create a renewal with a link and keep it (browser test)
 *   cleanup       – delete the seeded order: wps-8357-pro-razorpay.php cleanup <order_id>
 *
 * @package Subscriptions_For_Woocommerce
 */

// phpcs:disable

$scenario    = isset( $args[0] ) ? $args[0] : 'create_link';
$customer_id = isset( $args[1] ) ? (int) $args[1] : 0;
$product_id  = isset( $args[2] ) ? (int) $args[2] : 0;

if ( 'cleanup' === $scenario ) {
	$o = wc_get_order( $customer_id );
	if ( $o ) {
		$o->delete( true );
	}
	echo wp_json_encode( array( 'ok' => true ) );
	return;
}

add_filter( 'wps_wsp_razorpay_enabled', '__return_true' );
if ( ! class_exists( 'Wps_Subscriptions_Payment_Razorpay_Main' ) ) {
	$file = WP_PLUGIN_DIR . '/woocommerce-subscriptions-pro/package/gateways/razorpay/class-wps-subscriptions-payment-razorpay-main.php';
	if ( ! file_exists( $file ) ) {
		echo wp_json_encode( array( 'skip' => 'Pro with WPS-8357 is not active' ) );
		return;
	}
	require_once $file;
}
$gateway = new Wps_Subscriptions_Payment_Razorpay_Main();

$saved_settings = get_option( 'woocommerce_razorpay_settings', null );
$settings       = array( 'key_id' => 'rzp_test_wps8357', 'key_secret' => 'secret_wps8357', 'webhook_secret' => 'whsec_wps8357' );
if ( 'missing_keys' === $scenario ) {
	$settings = array();
}
update_option( 'woocommerce_razorpay_settings', $settings );

$requests = array();
add_filter(
	'pre_http_request',
	function ( $pre, $r, $url ) use ( &$requests, $scenario ) {
		if ( 0 !== strpos( $url, 'https://api.razorpay.com/' ) ) {
			return $pre;
		}
		$requests[] = array( 'url' => $url, 'auth' => $r['headers']['Authorization'], 'body' => json_decode( $r['body'], true ) );
		if ( 'api_error' === $scenario ) {
			return array( 'headers' => array(), 'body' => wp_json_encode( array( 'error' => array( 'description' => 'Authentication failed' ) ) ), 'response' => array( 'code' => 401, 'message' => 'Unauthorized' ), 'cookies' => array() );
		}
		return array( 'headers' => array(), 'body' => wp_json_encode( array( 'id' => 'plink_wps8357', 'short_url' => 'https://rzp.io/i/wps8357', 'status' => 'created' ) ), 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array() );
	},
	10,
	3
);

$failed = array();
add_action(
	'wps_sfw_recurring_payment_failed',
	function ( $order_id, $error ) use ( &$failed ) {
		$failed[] = is_wp_error( $error ) ? $error->get_error_code() : 'unknown';
	},
	5,
	2
);

$out     = array( 'scenario' => $scenario );
$cleanup = array();

if ( 'supported' === $scenario ) {
	$out['supported'] = in_array( 'razorpay', (array) apply_filters( 'wps_sfw_supported_payment_gateway_for_woocommerce', array(), 'razorpay' ), true );
	$out['other']     = in_array( 'cod', $gateway->wps_wsp_razorpay_payment_gateway_for_woocommerce( array(), 'cod' ), true );
} else {
	$order = wc_create_order( array( 'customer_id' => $customer_id ) );
	$order->add_product( wc_get_product( $product_id ), 1 );
	$order->set_billing_first_name( 'Asha' );
	$order->set_billing_last_name( 'Rao' );
	$order->set_billing_email( 'asha.wps8357@example.invalid' );
	$order->set_billing_phone( '+91 98765 43210' );
	$order->set_currency( 'INR' );
	$order->set_payment_method( 'razorpay' );
	$order->update_meta_data( 'wps_sfw_renewal_order', 'yes' );
	$order->calculate_totals();
	$order->set_total( 499.5 );
	$order->set_status( 'pending' );
	$order->save();
	$order_id = $order->get_id();
	if ( 'seed' !== $scenario ) {
		$cleanup[] = $order_id;
	}

	// The scheduler fires this for every renewal; other gateways must be ignored.
	do_action( 'wps_sfw_other_payment_gateway_renewal', wc_get_order( $order_id ), 4242, 'cod' );
	$out['requests_for_other_gateway'] = count( $requests );

	do_action( 'wps_sfw_other_payment_gateway_renewal', wc_get_order( $order_id ), 4242, 'razorpay' );

	$sign = function ( $link, $ref, $status, $pid, $secret = 'secret_wps8357' ) {
		return hash_hmac( 'sha256', "$link|$ref|$status|$pid", $secret );
	};
	$params = array(
		'razorpay_payment_id'                => 'pay_wps8357',
		'razorpay_payment_link_id'           => 'plink_wps8357',
		'razorpay_payment_link_reference_id' => 'wps-renewal-' . $order_id,
		'razorpay_payment_link_status'       => 'paid',
	);

	if ( 'callback' === $scenario ) {
		$params['razorpay_signature'] = $sign( $params['razorpay_payment_link_id'], $params['razorpay_payment_link_reference_id'], 'paid', 'pay_wps8357' );
		$gateway->wps_wsp_razorpay_handle_callback( $order_id, $params );
		$out['status_after_first'] = wc_get_order( $order_id )->get_status();
		$gateway->wps_wsp_razorpay_handle_callback( $order_id, $params );
	}
	if ( 'bad_callback' === $scenario ) {
		$params['razorpay_signature'] = $sign( $params['razorpay_payment_link_id'], $params['razorpay_payment_link_reference_id'], 'paid', 'pay_wps8357', 'wrong' );
		$out['bad_sig_matched'] = false !== $gateway->wps_wsp_razorpay_handle_callback( $order_id, $params );
		$other                  = $params;
		$other['razorpay_payment_link_id'] = 'plink_someone_else';
		$other['razorpay_signature']       = $sign( 'plink_someone_else', $params['razorpay_payment_link_reference_id'], 'paid', 'pay_wps8357' );
		$out['other_link_matched'] = false !== $gateway->wps_wsp_razorpay_handle_callback( $order_id, $other );
	}
	if ( 'webhook' === $scenario || 'bad_webhook' === $scenario ) {
		$body = wp_json_encode(
			array(
				'event'   => 'payment_link.paid',
				'payload' => array(
					'payment_link' => array( 'entity' => array( 'id' => 'plink_wps8357', 'status' => 'paid', 'notes' => array( 'wc_order_id' => (string) $order_id ) ) ),
					'payment'      => array( 'entity' => array( 'id' => 'pay_wh8357', 'method' => 'upi' ) ),
				),
			)
		);
		$secret = 'webhook' === $scenario ? 'whsec_wps8357' : 'wrong';
		$out['webhook_result'] = $gateway->wps_wsp_razorpay_handle_webhook( $body, hash_hmac( 'sha256', $body, $secret ) );
	}

	$order = wc_get_order( $order_id );
	$notes = wc_get_order_notes( array( 'order_id' => $order_id ) );
	$out  += array(
		'order_id'       => $order_id,
		'status'         => $order->get_status(),
		'transaction_id' => $order->get_transaction_id(),
		'link_id'        => $order->get_meta( 'wps_wsp_razorpay_payment_link_id' ),
		'link_url'       => $order->get_meta( 'wps_wsp_razorpay_payment_link_url' ),
		'failed'         => $failed,
		'requests'       => $requests,
		'customer_notes' => array_values( array_map( function ( $n ) { return $n->content; }, array_filter( $notes, function ( $n ) { return $n->customer_note; } ) ) ),
		'notes'          => array_values( array_map( function ( $n ) { return wp_strip_all_tags( $n->content ); }, $notes ) ),
		'view_url'       => $order->get_view_order_url(),
	);
}

foreach ( $cleanup as $id ) {
	$o = wc_get_order( $id );
	if ( $o ) {
		$o->delete( true );
	}
}
if ( null === $saved_settings ) {
	delete_option( 'woocommerce_razorpay_settings' );
} else {
	update_option( 'woocommerce_razorpay_settings', $saved_settings );
}

echo wp_json_encode( $out );
