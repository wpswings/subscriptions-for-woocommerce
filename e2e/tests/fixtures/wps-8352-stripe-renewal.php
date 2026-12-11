<?php
/**
 * WPS-8352 fixture: run one Stripe renewal against a mocked Stripe API.
 *
 * Usage (WP-CLI eval-file): wps-8352-stripe-renewal.php <scenario>
 *   sca_new_api  – authentication_required, PaymentIntent with `latest_charge` (API 2022-11-15+)
 *   sca_old_api  – authentication_required, PaymentIntent with legacy `charges`
 *   wallet_ok    – Apple Pay wallet card, renewal succeeds
 *
 * Every request to api.stripe.com is answered locally and every email is
 * captured instead of sent. All data created here is deleted before exit.
 *
 * @package Subscriptions_For_Woocommerce
 */

// phpcs:disable

$scenario = isset( $args[0] ) ? $args[0] : 'sca_new_api';
$result   = array( 'scenario' => $scenario, 'requests' => array(), 'emails' => array() );

if ( ! class_exists( 'WC_Gateway_Stripe' ) ) {
	echo wp_json_encode( array( 'skip' => 'WooCommerce Stripe is not active' ) );
	return;
}
if ( ! class_exists( 'Wps_Subscriptions_Payment_Stripe' ) ) {
	require_once SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_PATH . 'package/gateways/stripe/class-wps-subscriptions-payment-stripe.php';
}

// Capture emails.
add_filter(
	'pre_wp_mail',
	function ( $return, $atts ) use ( &$result ) {
		$result['emails'][] = array( 'to' => $atts['to'], 'subject' => $atts['subject'], 'has_pay_link' => false !== strpos( (string) $atts['message'], 'pay_for_order' ) );
		return true;
	},
	10,
	2
);

$card = array( 'brand' => 'visa', 'last4' => '4242', 'exp_month' => 12, 'exp_year' => 2035, 'country' => 'US', 'funding' => 'credit', 'fingerprint' => 'fp_test' );
if ( 'wallet_ok' === $scenario ) {
	$card['wallet'] = array( 'type' => 'apple_pay' );
}
$pm = array( 'id' => 'pm_test8352', 'object' => 'payment_method', 'type' => 'card', 'customer' => 'cus_test8352', 'card' => $card, 'billing_details' => array() );

// Mock Stripe.
add_filter(
	'pre_http_request',
	function ( $pre, $r, $url ) use ( &$result, $scenario, $pm ) {
		if ( false === strpos( $url, 'api.stripe.com' ) ) {
			return $pre;
		}
		$method = isset( $r['method'] ) ? $r['method'] : 'GET';
		$path   = preg_replace( '#^https://api\.stripe\.com/v1/#', '', strtok( $url, '?' ) );
		$result['requests'][] = $method . ' ' . $path;
		$code   = 200;

		if ( 0 === strpos( $path, 'payment_methods/' ) ) {
			$body = $pm;
		} elseif ( 0 === strpos( $path, 'customers/' ) ) {
			$body = array( 'id' => 'cus_test8352', 'object' => 'customer', 'invoice_settings' => array( 'default_payment_method' => 'pm_test8352' ) );
		} elseif ( 'payment_intents' === $path && 'POST' === $method ) {
			if ( 'wallet_ok' === $scenario ) {
				$body = array(
					'id'             => 'pi_ok8352',
					'object'         => 'payment_intent',
					'status'         => 'succeeded',
					'amount'         => 1000,
					'currency'       => 'usd',
					'payment_method' => 'pm_test8352',
					'customer'       => 'cus_test8352',
					'latest_charge'  => 'ch_ok8352',
				);
			} else {
				$intent = array( 'id' => 'pi_sca8352', 'object' => 'payment_intent', 'status' => 'requires_payment_method', 'amount' => 1000, 'currency' => 'usd', 'last_payment_error' => array( 'code' => 'authentication_required' ) );
				if ( 'sca_old_api' === $scenario ) {
					$intent['charges'] = array( 'object' => 'list', 'data' => array( array( 'id' => 'ch_old8352', 'object' => 'charge' ) ) );
				} else {
					$intent['latest_charge'] = 'ch_new8352';
				}
				$code = 402;
				$body = array( 'error' => array( 'type' => 'card_error', 'code' => 'authentication_required', 'decline_code' => 'authentication_required', 'message' => 'Your card was declined. This transaction requires authentication.', 'payment_intent' => $intent ) );
			}
		} elseif ( 0 === strpos( $path, 'charges/' ) ) {
			$body = array( 'id' => basename( $path ), 'object' => 'charge', 'status' => 'succeeded', 'paid' => true, 'captured' => true, 'amount' => 1000, 'currency' => 'usd', 'balance_transaction' => null, 'payment_method' => 'pm_test8352', 'outcome' => array( 'type' => 'authorized' ), 'payment_method_details' => array( 'type' => 'card', 'card' => $pm['card'] ) );
		} else {
			$body = array( 'id' => 'obj_test', 'object' => 'unknown' );
		}

		return array( 'headers' => array(), 'body' => wp_json_encode( $body ), 'response' => array( 'code' => $code, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
	},
	1,
	3
);

$created = array();
try {
	$s        = wp_generate_password( 6, false );
	$customer = wp_insert_user( array( 'user_login' => 'wps8352_' . $s, 'user_email' => 'wps8352_' . $s . '@example.invalid', 'user_pass' => wp_generate_password( 32 ), 'role' => 'customer' ) );
	$created['user'] = $customer;

	$product = new WC_Product_Simple();
	$product->set_name( 'WPS-8352 Plan ' . $s );
	$product->set_regular_price( '10' );
	$product->set_status( 'private' );
	$product_id = $product->save();
	$created['product'] = $product_id;

	$parent = wc_create_order( array( 'customer_id' => $customer ) );
	$parent->add_product( wc_get_product( $product_id ), 1 );
	$parent->set_billing_email( 'wps8352_' . $s . '@example.invalid' );
	$parent->set_payment_method( 'stripe' );
	$parent->calculate_totals();
	$parent->update_meta_data( '_stripe_source_id', 'pm_test8352' );
	$parent->update_meta_data( '_stripe_customer_id', 'cus_test8352' );
	$parent->set_status( 'completed' );
	$parent->save();
	$created['parent'] = $parent->get_id();

	$sub = wps_create_subscription( array( 'customer_id' => $customer ) );
	$sub->add_product( wc_get_product( $product_id ), 1 );
	$sub->set_payment_method( 'stripe' );
	$sub->calculate_totals();
	$sub->save();
	$sub_id = $sub->get_id();
	$created['sub'] = $sub_id;
	wps_sfw_update_meta_key_for_susbcription( $sub_id, array( 'wps_subscription_status' => 'active', 'wps_customer_id' => $customer, 'wps_parent_order' => $parent->get_id() ) );

	$renewal = wc_create_order( array( 'customer_id' => $customer ) );
	$renewal->add_product( wc_get_product( $product_id ), 1 );
	$renewal->set_billing_email( 'wps8352_' . $s . '@example.invalid' );
	$renewal->set_payment_method( 'stripe' );
	$renewal->calculate_totals();
	$renewal->save();
	$created['renewal'] = $renewal->get_id();
	wps_sfw_update_meta_data( $renewal->get_id(), 'wps_sfw_renewal_order', 'yes' );
	wps_sfw_update_meta_data( $renewal->get_id(), 'wps_sfw_subscription', $sub_id );

	$errors = array();
	set_error_handler(
		function ( $no, $str, $file, $line ) use ( &$errors ) {
			if ( false !== strpos( $file, 'subscriptions-for-woocommerce' ) ) {
				$errors[] = $str . ' @ ' . basename( $file ) . ':' . $line;
			}
			return false;
		}
	);
	try {
		( new Wps_Subscriptions_Payment_Stripe() )->wps_sfw_process_stripe_renewal_payment( wc_get_order( $renewal->get_id() ), $sub_id, 'stripe' );
	} catch ( Throwable $t ) {
		$result['fatal'] = get_class( $t ) . ': ' . $t->getMessage();
	}
	restore_error_handler();

	$order                    = wc_get_order( $renewal->get_id() );
	$result['php_errors']     = $errors;
	$result['status']         = $order->get_status();
	$result['transaction_id'] = $order->get_transaction_id();
	$result['intent_meta']    = $order->get_meta( '_stripe_intent_id' );
	$result['notes']          = wp_list_pluck( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ), 'content' );
	$result['needs_payment']  = $order->needs_payment();
} finally {
	foreach ( array( 'renewal', 'parent', 'sub' ) as $key ) {
		if ( ! empty( $created[ $key ] ) && ( $o = wc_get_order( $created[ $key ] ) ) ) {
			$o->delete( true );
		}
	}
	if ( ! empty( $created['product'] ) ) {
		wp_delete_post( $created['product'], true );
	}
	if ( ! empty( $created['user'] ) ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $created['user'] );
	}
}

echo wp_json_encode( $result );
