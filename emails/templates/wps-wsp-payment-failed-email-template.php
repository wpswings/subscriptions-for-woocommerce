<?php
/**
 * Renewal payment failed email template.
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
	exit; // Exit if accessed directly.
}

do_action( 'woocommerce_email_header', $email_heading, $email );

$wps_sfw_order_id       = $order->get_id();
$wps_sfw_failure_reason = wps_sfw_get_meta_data( $wps_sfw_order_id, 'wps_wsp_last_failure_reason', true );
$wps_sfw_failure_type   = wps_sfw_get_meta_data( $wps_sfw_order_id, 'wps_wsp_last_failure_type', true );
$wps_sfw_next_retry_at  = absint( wps_sfw_get_meta_data( $wps_sfw_order_id, 'wps_wsp_next_retry_at', true ) );
$update_card_url        = isset( $update_card_url ) ? $update_card_url : '';
$subscription_url       = isset( $subscription_url ) ? $subscription_url : '';
?>

<?php if ( 'hard' === $wps_sfw_failure_type ) : ?>
	<p><?php esc_html_e( 'We were unable to process the renewal payment for your subscription and will not retry automatically. Please update your payment method to keep your subscription active.', 'subscriptions-for-woocommerce' ); ?></p>
<?php elseif ( $wps_sfw_next_retry_at > 0 ) : ?>
	<p><?php esc_html_e( 'We were unable to process the renewal payment for your subscription. We will automatically retry the payment.', 'subscriptions-for-woocommerce' ); ?></p>
<?php else : ?>
	<p><?php esc_html_e( 'We were unable to process the renewal payment for your subscription. Please update your payment method to keep your subscription active.', 'subscriptions-for-woocommerce' ); ?></p>
<?php endif; ?>

<?php if ( ! empty( $wps_sfw_failure_reason ) ) : ?>
	<p>
		<?php
		/* translators: %s: payment failure reason */
		printf( esc_html__( 'Reason: %s', 'subscriptions-for-woocommerce' ), esc_html( $wps_sfw_failure_reason ) );
		?>
	</p>
<?php endif; ?>

<?php if ( 'hard' !== $wps_sfw_failure_type && $wps_sfw_next_retry_at > 0 ) : ?>
	<p>
		<?php
		/* translators: %s: next retry date */
		printf( esc_html__( 'Next retry date: %s', 'subscriptions-for-woocommerce' ), esc_html( wps_sfw_get_the_wordpress_date_format( $wps_sfw_next_retry_at ) ) );
		?>
	</p>
<?php endif; ?>

<?php if ( $update_card_url ) : ?>
	<p><?php esc_html_e( 'You can pay now with a different card to keep your subscription running:', 'subscriptions-for-woocommerce' ); ?></p>
	<p><a class="button wps-sfw-update-card-link" href="<?php echo esc_url( $update_card_url ); ?>"><?php esc_html_e( 'Update card and pay now', 'subscriptions-for-woocommerce' ); ?></a></p>
<?php endif; ?>

<?php if ( $subscription_url ) : ?>
	<p><a class="wps-sfw-view-subscription-link" href="<?php echo esc_url( $subscription_url ); ?>"><?php esc_html_e( 'View your subscription', 'subscriptions-for-woocommerce' ); ?></a></p>
<?php endif; ?>

<?php
do_action( 'woocommerce_email_footer', $email );
