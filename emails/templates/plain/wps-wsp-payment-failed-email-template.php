<?php
/**
 * Renewal payment failed email template (plain text).
 *
 * Same file name as Pro's template, so theme overrides keep working.
 *
 * @link       https://wpswings.com/
 * @since      3.0.0
 *
 * @package    Subscriptions_For_Woocommerce
 * @subpackage Subscriptions_For_Woocommerce/emails
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo esc_html( wp_strip_all_tags( $email_heading ) ) . "\n\n";

$wps_sfw_order_id       = $order->get_id();
$wps_sfw_failure_reason = wps_sfw_get_meta_data( $wps_sfw_order_id, 'wps_wsp_last_failure_reason', true );
$wps_sfw_failure_type   = wps_sfw_get_meta_data( $wps_sfw_order_id, 'wps_wsp_last_failure_type', true );
$wps_sfw_next_retry_at  = absint( wps_sfw_get_meta_data( $wps_sfw_order_id, 'wps_wsp_next_retry_at', true ) );
$update_card_url        = isset( $update_card_url ) ? $update_card_url : '';
$subscription_url       = isset( $subscription_url ) ? $subscription_url : '';

if ( 'hard' === $wps_sfw_failure_type ) {
	echo esc_html__( 'We were unable to process the renewal payment for your subscription and will not retry automatically. Please update your payment method to keep your subscription active.', 'subscriptions-for-woocommerce' ) . "\n\n";
} elseif ( $wps_sfw_next_retry_at > 0 ) {
	echo esc_html__( 'We were unable to process the renewal payment for your subscription. We will automatically retry the payment.', 'subscriptions-for-woocommerce' ) . "\n\n";
} else {
	echo esc_html__( 'We were unable to process the renewal payment for your subscription. Please update your payment method to keep your subscription active.', 'subscriptions-for-woocommerce' ) . "\n\n";
}

if ( ! empty( $wps_sfw_failure_reason ) ) {
	/* translators: %s: payment failure reason */
	echo esc_html( sprintf( __( 'Reason: %s', 'subscriptions-for-woocommerce' ), $wps_sfw_failure_reason ) ) . "\n\n";
}

if ( 'hard' !== $wps_sfw_failure_type && $wps_sfw_next_retry_at > 0 ) {
	/* translators: %s: next retry date */
	echo esc_html( sprintf( __( 'Next retry date: %s', 'subscriptions-for-woocommerce' ), wps_sfw_get_the_wordpress_date_format( $wps_sfw_next_retry_at ) ) ) . "\n\n";
}

if ( $update_card_url ) {
	echo esc_html__( 'Update card and pay now:', 'subscriptions-for-woocommerce' ) . ' ' . esc_url_raw( $update_card_url ) . "\n\n";
}
if ( $subscription_url ) {
	echo esc_html__( 'View your subscription:', 'subscriptions-for-woocommerce' ) . ' ' . esc_url_raw( $subscription_url ) . "\n\n";
}

echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
