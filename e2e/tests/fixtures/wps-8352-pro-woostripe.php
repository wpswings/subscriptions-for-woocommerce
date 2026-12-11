<?php
/**
 * WPS-8352 fixture: Pro "woostripe" (Payment Plugins Stripe) renewal handling.
 *
 * Payment Plugins Stripe is replaced by minimal stand-ins so Pro's real renewal
 * method can be run without the plugin or any network request. Emails are
 * captured, not sent. All data is deleted before exit.
 *
 * Usage (WP-CLI eval-file): wps-8352-pro-woostripe.php <scenario>
 *   success_new_api  – intent succeeded, `latest_charge` is an ID (API 2022-11-15+)
 *   auth_error       – Stripe returns an authentication_required error
 *   requires_action  – intent requires_action, no charge yet
 *
 * @package Subscriptions_For_Woocommerce
 */

// phpcs:disable

$scenario = isset( $args[0] ) ? $args[0] : 'success_new_api';

if ( ! function_exists( 'wps_wsp_get_meta_data' ) ) {
	echo wp_json_encode( array( 'skip' => 'Pro is not active' ) );
	return;
}
if ( class_exists( 'WC_Stripe_Constants' ) || class_exists( 'WC_Stripe_Gateway' ) ) {
	echo wp_json_encode( array( 'skip' => 'Payment Plugins Stripe is installed; stand-ins would clash' ) );
	return;
}

// ---- Stand-ins for Payment Plugins Stripe (conditional, so PHP does not hoist them) ----
if ( true ) {
	class WC_Stripe_Constants {
		const PAYMENT_METHOD_TOKEN = '_payment_method_token';
		const CUSTOMER_ID          = '_wc_stripe_customer';
		const PAYMENT_INTENT_ID    = '_payment_intent_id';
	}
	class WPS_E2E_Stripe_Resource {
		public $handler;
		public function __construct( $handler ) { $this->handler = $handler; }
		public function mode( $mode ) { return $this; }
		public function create( $args ) { return call_user_func( $this->handler, 'create', $args ); }
		public function retrieve( $id ) { return call_user_func( $this->handler, 'retrieve', $id ); }
	}
	class WC_Stripe_Gateway {
		public $paymentIntents;
		public $charges;
		public static $scenario;
		public function __construct() {
			$scenario             = self::$scenario;
			$this->paymentIntents = new WPS_E2E_Stripe_Resource(
				function ( $op, $args ) use ( $scenario ) {
					if ( 'auth_error' === $scenario ) {
						return new WP_Error( 'authentication_required', 'Your card was declined. This transaction requires authentication.', array( 'decline_code' => 'authentication_required' ) );
					}
					if ( 'requires_action' === $scenario ) {
						return (object) array( 'id' => 'pi_ra8352', 'status' => 'requires_action', 'latest_charge' => null );
					}
					return (object) array( 'id' => 'pi_ok8352', 'status' => 'succeeded', 'latest_charge' => 'ch_ok8352' );
				}
			);
			$this->charges = new WPS_E2E_Stripe_Resource(
				function ( $op, $id ) {
					return (object) array( 'id' => $id, 'captured' => true, 'status' => 'succeeded' );
				}
			);
		}
	}
	class WC_Stripe_Payment_Intent {
		public function __construct( $payment_method, $gateway ) {}
		public function get_payment_intent_args( $order ) { return array( 'amount' => 1000, 'currency' => 'usd', 'off_session' => true ); }
	}
	if ( ! function_exists( 'wc_stripe_order_mode' ) ) {
		function wc_stripe_order_mode( $order ) { return 'test'; }
	}
}
WC_Stripe_Gateway::$scenario = $scenario;

if ( true ) {
	class WPS_E2E_Stripe_CC_Gateway extends WC_Payment_Gateway {
		public $payment_method_token = '';
		public function __construct() { $this->id = 'stripe_cc'; $this->title = 'Credit Card (e2e)'; $this->enabled = 'yes'; }
		public function get_order_meta_data( $key, $order ) { return $order->get_meta( $key ); }
		public function save_order_meta( $order, $charge ) { $order->set_transaction_id( $charge->id ); $order->save(); }
	}
}
add_filter(
	'woocommerce_available_payment_gateways',
	function ( $gateways ) {
		$gateways['stripe_cc'] = new WPS_E2E_Stripe_CC_Gateway();
		return $gateways;
	}
);

if ( ! class_exists( 'Wps_Subscriptions_Payment_Woostripe_Main' ) ) {
	require_once WOOCOMMERCE_SUBSCRIPTIONS_PRO_DIR_PATH . 'package/gateways/woostripe/class-wps-subscriptions-payment-woostripe-main.php';
}

$result = array( 'scenario' => $scenario, 'emails' => array() );
add_filter(
	'pre_wp_mail',
	function ( $return, $atts ) use ( &$result ) {
		$result['emails'][] = array( 'to' => $atts['to'], 'has_pay_link' => false !== strpos( (string) $atts['message'], 'pay_for_order' ) );
		return true;
	},
	10,
	2
);

$created = array();
try {
	$s        = wp_generate_password( 6, false );
	$customer = wp_insert_user( array( 'user_login' => 'wps8352pro_' . $s, 'user_email' => 'wps8352pro_' . $s . '@example.invalid', 'user_pass' => wp_generate_password( 32 ), 'role' => 'customer' ) );
	$created['user'] = $customer;

	$product = new WC_Product_Simple();
	$product->set_name( 'WPS-8352 Pro ' . $s );
	$product->set_regular_price( '10' );
	$product->set_status( 'private' );
	$created['product'] = $product->save();

	$parent = wc_create_order( array( 'customer_id' => $customer ) );
	$parent->add_product( wc_get_product( $created['product'] ), 1 );
	$parent->update_meta_data( WC_Stripe_Constants::PAYMENT_METHOD_TOKEN, 'pm_pro8352' );
	$parent->update_meta_data( WC_Stripe_Constants::CUSTOMER_ID, 'cus_pro8352' );
	$parent->calculate_totals();
	$parent->save();
	$created['parent'] = $parent->get_id();

	$sub = wps_create_subscription( array( 'customer_id' => $customer ) );
	$sub->save();
	$created['sub'] = $sub->get_id();
	wps_sfw_update_meta_key_for_susbcription( $sub->get_id(), array( 'wps_parent_order' => $parent->get_id(), 'wps_customer_id' => $customer, 'wps_subscription_status' => 'active' ) );

	$renewal = wc_create_order( array( 'customer_id' => $customer ) );
	$renewal->add_product( wc_get_product( $created['product'] ), 1 );
	$renewal->set_billing_email( 'wps8352pro_' . $s . '@example.invalid' );
	$renewal->calculate_totals();
	$renewal->save();
	$created['renewal'] = $renewal->get_id();
	wps_sfw_update_meta_data( $renewal->get_id(), 'wps_sfw_renewal_order', 'yes' );

	$errors = array();
	set_error_handler(
		function ( $no, $str, $file, $line ) use ( &$errors ) {
			if ( false !== strpos( $file, 'woostripe' ) ) {
				$errors[] = $str . ' @ line ' . $line;
			}
			return false;
		}
	);
	try {
		( new Wps_Subscriptions_Payment_Woostripe_Main() )->wps_wsp_woo_stripe_process_subscription_payment( wc_get_order( $renewal->get_id() ), $sub->get_id(), 'stripe_cc' );
	} catch ( Throwable $t ) {
		$result['fatal'] = get_class( $t ) . ': ' . $t->getMessage();
	}
	restore_error_handler();

	$order                    = wc_get_order( $renewal->get_id() );
	$result['php_errors']     = $errors;
	$result['status']         = $order->get_status();
	$result['transaction_id'] = $order->get_transaction_id();
	$result['notes']          = wp_list_pluck( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ), 'content' );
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
