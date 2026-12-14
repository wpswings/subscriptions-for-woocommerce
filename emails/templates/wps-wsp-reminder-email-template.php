<?php
/**
 * Pre-renewal reminder email template.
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

$renewal_date   = isset( $renewal_date ) ? $renewal_date : absint( wps_sfw_get_meta_data( $wps_subscription, 'wps_next_payment_date', true ) );
$manage_url     = isset( $manage_url ) ? $manage_url : '';
$cancel_allowed = ! empty( $cancel_allowed );

do_action( 'woocommerce_email_header', $email_heading, $email ); ?>

<p>
	<?php
	/* translators: 1: subscription number, 2: renewal date */
	printf( esc_html__( 'Your subscription #%1$s renews on %2$s and the recurring payment will be taken then. The details are below.', 'subscriptions-for-woocommerce' ), esc_html( $wps_subscription ), '<strong>' . esc_html( wps_sfw_get_the_wordpress_date_format( $renewal_date ) ) . '</strong>' );
	?>
</p>

<?php wps_sfw_email_subscriptions_details( $wps_subscription ); ?>

<?php if ( $manage_url ) : ?>
	<p>
		<?php if ( $cancel_allowed ) : ?>
			<?php esc_html_e( 'Nothing to do if you want to continue. If you no longer need it, you can cancel before the renewal date.', 'subscriptions-for-woocommerce' ); ?>
		<?php else : ?>
			<?php esc_html_e( 'Nothing to do if you want to continue.', 'subscriptions-for-woocommerce' ); ?>
		<?php endif; ?>
	</p>
	<p>
		<a class="button wps-sfw-reminder-manage-link" href="<?php echo esc_url( $manage_url ); ?>"><?php esc_html_e( 'Manage subscription', 'subscriptions-for-woocommerce' ); ?></a>
		<?php if ( $cancel_allowed ) : ?>
			&nbsp;<a class="wps-sfw-reminder-cancel-link" href="<?php echo esc_url( $manage_url ); ?>"><?php esc_html_e( 'Cancel subscription', 'subscriptions-for-woocommerce' ); ?></a>
		<?php endif; ?>
	</p>
<?php endif; ?>

<?php
do_action( 'woocommerce_email_footer', $email );
