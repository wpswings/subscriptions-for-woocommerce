<?php
/**
 * Pre-renewal reminder email template (plain text).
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

$renewal_date   = isset( $renewal_date ) ? $renewal_date : absint( wps_sfw_get_meta_data( $wps_subscription, 'wps_next_payment_date', true ) );
$manage_url     = isset( $manage_url ) ? $manage_url : '';
$cancel_allowed = ! empty( $cancel_allowed );

echo esc_html( wp_strip_all_tags( $email_heading ) ) . "\n\n";

/* translators: 1: subscription number, 2: renewal date */
echo esc_html( sprintf( __( 'Your subscription #%1$s renews on %2$s and the recurring payment will be taken then. The details are below.', 'subscriptions-for-woocommerce' ), $wps_subscription, wps_sfw_get_the_wordpress_date_format( $renewal_date ) ) ) . "\n\n";

echo esc_html__( 'Product', 'subscriptions-for-woocommerce' ) . ': ' . esc_html( wps_sfw_get_meta_data( $wps_subscription, 'product_name', true ) ) . "\n";
echo esc_html__( 'Quantity', 'subscriptions-for-woocommerce' ) . ': ' . esc_html( wps_sfw_get_meta_data( $wps_subscription, 'product_qty', true ) ) . "\n\n";

if ( $manage_url ) {
	echo esc_html__( 'Manage subscription:', 'subscriptions-for-woocommerce' ) . ' ' . esc_url_raw( $manage_url ) . "\n";
	if ( $cancel_allowed ) {
		echo esc_html__( 'Cancel subscription:', 'subscriptions-for-woocommerce' ) . ' ' . esc_url_raw( $manage_url ) . "\n";
	}
	echo "\n";
}

echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
