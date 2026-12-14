<?php
/**
 * Pre-renewal reminder email (moved from Pro).
 *
 * Uses Pro's email ID (`wps_wsp_recurring_reminder`) and template file names,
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

if ( ! class_exists( 'Subscriptions_For_Woocommerce_Renewal_Reminder_Email' ) ) {

	/**
	 * Pre-renewal reminder email.
	 */
	class Subscriptions_For_Woocommerce_Renewal_Reminder_Email extends WC_Email {

		/**
		 * Constructor.
		 */
		public function __construct() {
			$this->id             = 'wps_wsp_recurring_reminder';
			$this->title          = __( 'Subscription Recurring Payment Notification', 'subscriptions-for-woocommerce' );
			$this->customer_email = true;
			$this->description    = __( 'Sent to the customer some days before a subscription renews (set the days in Subscriptions → General), with the renewal date and amount and a link to manage or cancel.', 'subscriptions-for-woocommerce' );

			$this->template_html  = 'wps-wsp-reminder-email-template.php';
			$this->template_plain = 'plain/wps-wsp-reminder-email-template.php';
			$this->template_base  = SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_PATH . 'emails/templates/';

			parent::__construct();
		}

		/**
		 * Default subject.
		 *
		 * @return string
		 */
		public function get_default_subject() {
			return __( 'Reminder Of Recurring Payment', 'subscriptions-for-woocommerce' );
		}

		/**
		 * Default heading.
		 *
		 * @return string
		 */
		public function get_default_heading() {
			return __( 'Reminder Of Recurring Payment', 'subscriptions-for-woocommerce' );
		}

		/**
		 * Trigger.
		 *
		 * @param int $subscription_id Subscription ID.
		 * @return void
		 */
		public function trigger( $subscription_id ) {
			$subscription = $subscription_id ? wc_get_order( $subscription_id ) : false;
			if ( ! $subscription ) {
				return;
			}

			$email = $subscription->get_billing_email();
			if ( ! $email ) {
				$parent = wc_get_order( wps_sfw_get_meta_data( $subscription_id, 'wps_parent_order', true ) );
				$email  = $parent ? $parent->get_billing_email() : '';
			}

			$this->object    = absint( $subscription_id );
			$this->recipient = $email;

			if ( ! $this->is_enabled() || ! $this->get_recipient() ) {
				return;
			}

			$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}

		/**
		 * Template arguments.
		 *
		 * @param bool $plain_text Plain text.
		 * @return array
		 */
		protected function template_args( $plain_text ) {
			$cancel_allowed = 'on' === apply_filters( 'wps_sfw_customer_cancel_button', get_option( 'wps_sfw_cancel_subscription_for_customer', '' ), $this->object );
			return array(
				'wps_subscription' => $this->object,
				'renewal_date'     => absint( wps_sfw_get_meta_data( $this->object, 'wps_next_payment_date', true ) ),
				'manage_url'       => wc_get_endpoint_url( 'show-subscription', $this->object, wc_get_page_permalink( 'myaccount' ) ),
				'cancel_allowed'   => $cancel_allowed,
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
					'default' => 'no',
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
