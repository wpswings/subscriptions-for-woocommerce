<?php
/**
 * Stripe renewals that need customer authentication (3D Secure / SCA).
 *
 * @link       https://wpswings.com/
 * @since      3.0.0
 *
 * @package    Subscriptions_For_Woocommerce
 * @subpackage Subscriptions_For_Woocommerce/package/gateways/stripe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPS_SFW_Stripe_SCA' ) ) {

	/**
	 * Shared handling for off-session renewals Stripe declines with `authentication_required`.
	 */
	class WPS_SFW_Stripe_SCA {

		/**
		 * The PaymentIntent from a Stripe response (error or success shape).
		 *
		 * @param object $response Stripe response.
		 * @return object|null
		 */
		public static function get_intent( $response ) {
			if ( isset( $response->error->payment_intent ) && is_object( $response->error->payment_intent ) ) {
				return $response->error->payment_intent;
			}

			if ( isset( $response->object ) && 'payment_intent' === $response->object ) {
				return $response;
			}

			return null;
		}

		/**
		 * Charge ID of a PaymentIntent. Stripe API 2022-11-15+ replaced `charges` with `latest_charge`.
		 *
		 * @param object|null $intent PaymentIntent.
		 * @return string
		 */
		public static function get_charge_id( $intent ) {
			if ( ! is_object( $intent ) ) {
				return '';
			}

			if ( ! empty( $intent->latest_charge ) ) {
				return is_object( $intent->latest_charge ) ? (string) $intent->latest_charge->id : (string) $intent->latest_charge;
			}

			if ( ! empty( $intent->charges->data ) && is_array( $intent->charges->data ) ) {
				$charge = end( $intent->charges->data );
				return isset( $charge->id ) ? (string) $charge->id : '';
			}

			return '';
		}

		/**
		 * Mark the renewal as needing authentication and send the customer a link to complete the payment.
		 *
		 * @param WC_Order $renewal_order   Renewal order.
		 * @param object   $response        Stripe response.
		 * @param int      $subscription_id Subscription ID.
		 * @return void
		 */
		public static function handle_authentication_required( $renewal_order, $response, $subscription_id ) {
			$intent    = self::get_intent( $response );
			$intent_id = ( is_object( $intent ) && isset( $intent->id ) ) ? (string) $intent->id : '';
			$charge_id = self::get_charge_id( $intent );

			if ( '' !== $charge_id ) {
				$renewal_order->set_transaction_id( $charge_id );
			}
			if ( '' !== $intent_id ) {
				$renewal_order->update_meta_data( '_stripe_intent_id', $intent_id );
			}

			$renewal_order->update_status(
				'failed',
				sprintf(
					/* translators: %s: Stripe payment intent or charge ID */
					__( 'Stripe needs the customer to authenticate this renewal payment (3D Secure). Payment: %s. The customer has been emailed a link to complete the payment.', 'subscriptions-for-woocommerce' ),
					'' !== $intent_id ? $intent_id : $charge_id
				)
			);
			$renewal_order->save();

			/**
			 * Filter whether the customer is emailed a link to authenticate the renewal payment.
			 *
			 * @since 3.0.0
			 * @param bool     $send            Send the email.
			 * @param WC_Order $renewal_order   Renewal order.
			 * @param int      $subscription_id Subscription ID.
			 */
			if ( apply_filters( 'wps_sfw_send_renewal_authentication_email', true, $renewal_order, $subscription_id ) && function_exists( 'WC' ) ) {
				$emails = WC()->mailer()->get_emails();
				if ( isset( $emails['WC_Email_Customer_Invoice'] ) ) {
					$emails['WC_Email_Customer_Invoice']->trigger( $renewal_order->get_id(), $renewal_order );
				}
			}

			/**
			 * Fires when a Stripe renewal needs customer authentication.
			 *
			 * @since 3.0.0
			 * @param WC_Order $renewal_order   Renewal order.
			 * @param int      $subscription_id Subscription ID.
			 * @param string   $intent_id       Stripe PaymentIntent ID.
			 */
			do_action( 'wps_sfw_renewal_authentication_required', $renewal_order, $subscription_id, $intent_id );
		}
	}
}
