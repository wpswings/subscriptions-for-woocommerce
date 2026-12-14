<?php
/**
 * Renewal payment failed email (moved from Pro).
 *
 * Sent to the customer when a renewal payment fails: the reason, the next
 * automatic retry date (if any) and an "Update card and pay now" link to the
 * failed renewal order's payment page.
 *
 * Uses Pro's email ID (`wps_wsp_payment_failed_retry`) and template file names,
 * so saved email settings and theme template overrides keep working.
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

if ( ! class_exists( 'Subscriptions_For_Woocommerce_Payment_Failed_Email' ) ) {

	/**
	 * Renewal payment failed email.
	 */
	class Subscriptions_For_Woocommerce_Payment_Failed_Email extends WC_Email {

		/**
		 * Constructor.
		 */
		public function __construct() {
			$this->id             = 'wps_wsp_payment_failed_retry';
			$this->title          = __( 'Subscription Renewal Payment Failed', 'subscriptions-for-woocommerce' );
			$this->customer_email = true;
			$this->description    = __( 'Sent to the customer when a subscription renewal payment fails, with the reason, the next retry date if a retry is scheduled, and a link to update their card and pay.', 'subscriptions-for-woocommerce' );

			$this->template_html  = 'wps-wsp-payment-failed-email-template.php';
			$this->template_plain = 'plain/wps-wsp-payment-failed-email-template.php';
			$this->template_base  = SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_PATH . 'emails/templates/';

			parent::__construct();
		}

		/**
		 * Default subject.
		 *
		 * @return string
		 */
		public function get_default_subject() {
			return __( 'Your subscription renewal payment failed', 'subscriptions-for-woocommerce' );
		}

		/**
		 * Default heading.
		 *
		 * @return string
		 */
		public function get_default_heading() {
			return __( 'Renewal payment failed', 'subscriptions-for-woocommerce' );
		}

		/**
		 * Trigger.
		 *
		 * @param int $order_id Renewal order ID.
		 * @return void
		 */
		public function trigger( $order_id ) {
			$order = $order_id ? wc_get_order( $order_id ) : false;
			if ( ! $order ) {
				return;
			}

			$this->object    = $order;
			$this->recipient = $order->get_billing_email();

			if ( ! $this->is_enabled() || ! $this->get_recipient() ) {
				return;
			}

			$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}

		/**
		 * Link where the customer updates their card and pays the failed renewal.
		 *
		 * @param WC_Order $order Renewal order.
		 * @return string
		 */
		public static function update_card_url( $order ) {
			$url = $order->needs_payment() ? $order->get_checkout_payment_url() : '';
			/**
			 * Filter the "Update card and pay now" link in the payment failed email.
			 *
			 * @since 3.0.0
			 * @param string   $url   Link ('' hides it).
			 * @param WC_Order $order Renewal order.
			 */
			return (string) apply_filters( 'wps_sfw_payment_failed_update_card_url', $url, $order );
		}

		/**
		 * Template arguments.
		 *
		 * @param bool $plain_text Plain text.
		 * @return array
		 */
		protected function template_args( $plain_text ) {
			$subscription_id = absint( wps_sfw_get_meta_data( $this->object->get_id(), 'wps_sfw_subscription', true ) );
			return array(
				'order'            => $this->object,
				'update_card_url'  => self::update_card_url( $this->object ),
				'subscription_url' => $subscription_id ? wc_get_endpoint_url( 'show-subscription', $subscription_id, wc_get_page_permalink( 'myaccount' ) ) : '',
				'email_heading'    => $this->get_heading(),
				'sent_to_admin'    => false,
				'plain_text'       => $plain_text,
				'email'            => $this,
			);
		}

		/**
		 * HTML content.
		 *
		 * @return string
		 */
		public function get_content_html() {
			return wc_get_template_html( $this->template_html, $this->template_args( false ), '', $this->template_base );
		}

		/**
		 * Plain content.
		 *
		 * @return string
		 */
		public function get_content_plain() {
			return wc_get_template_html( $this->template_plain, $this->template_args( true ), '', $this->template_base );
		}

		/**
		 * Settings fields.
		 *
		 * @return void
		 */
		public function init_form_fields() {
			$this->form_fields = array(
				'enabled'    => array(
					'title'   => __( 'Enable/Disable', 'subscriptions-for-woocommerce' ),
					'type'    => 'checkbox',
					'label'   => __( 'Enable this email notification', 'subscriptions-for-woocommerce' ),
					// Stores that had Pro keep Pro's default (off); free-only stores get it on.
					'default' => class_exists( 'WPS_SFW_Payment_Retry' ) && WPS_SFW_Payment_Retry::pro_handles() ? 'no' : 'yes',
				),
				'subject'    => array(
					'title'       => __( 'Subject', 'subscriptions-for-woocommerce' ),
					'type'        => 'text',
					'description' => __( 'Enter the email subject', 'subscriptions-for-woocommerce' ),
					'placeholder' => $this->get_default_subject(),
					'default'     => '',
					'desc_tip'    => true,
				),
				'heading'    => array(
					'title'       => __( 'Email Heading', 'subscriptions-for-woocommerce' ),
					'type'        => 'text',
					'description' => __( 'Email Heading', 'subscriptions-for-woocommerce' ),
					'placeholder' => $this->get_default_heading(),
					'default'     => '',
					'desc_tip'    => true,
				),
				'email_type' => array(
					'title'       => __( 'Email type', 'subscriptions-for-woocommerce' ),
					'type'        => 'select',
					'description' => __( 'Choose which format of email to send.', 'subscriptions-for-woocommerce' ),
					'default'     => 'html',
					'class'       => 'email_type wc-enhanced-select',
					'options'     => $this->get_email_type_options(),
					'desc_tip'    => true,
				),
			);
		}
	}
}
