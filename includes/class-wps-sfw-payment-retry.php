<?php
/**
 * Automatic retry of failed renewal payments (moved from Pro).
 *
 * The free plugin retries a failed renewal payment on a fixed schedule:
 * 1 day after the first failure, then 3 days, then 5 days (three retries).
 * Pro keeps its editable schedule, retry cap and cancellation rules: when Pro's
 * retry is present (any Pro version), this class does nothing, so only one
 * plugin ever retries a payment.
 *
 * The option and meta keys are the ones Pro has always used, so settings and
 * in-flight retries carry over in both directions when Pro is added or removed.
 *
 * @link       https://wpswings.com/
 * @since      3.0.0
 *
 * @package    Subscriptions_For_Woocommerce
 * @subpackage Subscriptions_For_Woocommerce/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fixed-schedule payment retry.
 */
class WPS_SFW_Payment_Retry {

	const OPTION      = 'wsp_enable_automatic_retry_failed_attempts';
	const SCHEDULE    = array( 1, 3, 5 );
	const CRON_HOOK   = 'wps_sfw_retry_failed_renewal_orders';
	const META_NEXT   = 'wps_wsp_next_retry_at';
	const META_COUNT  = 'wps_wsp_no_of_retry_attempt';
	const META_REASON = 'wps_wsp_last_failure_reason';
	const META_CODE   = 'wps_wsp_last_failure_code';
	const META_TYPE   = 'wps_wsp_last_failure_type';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'wps_sfw_recurring_payment_failed', array( $this, 'record_failure' ), 20, 2 );
		add_action( 'wps_sfw_recurring_payment_failed', array( $this, 'send_failed_payment_email' ), 30, 2 );
		add_action( self::CRON_HOOK, array( $this, 'process_due_retries' ) );
		add_action( 'init', array( $this, 'maybe_schedule' ), 30 );
		add_filter( 'wps_sfw_general_settings_array', array( $this, 'add_settings_field' ), 98 );
	}

	/**
	 * Whether Pro (any version) handles payment retries.
	 *
	 * @return bool
	 */
	public static function pro_handles() {
		$pro = has_action( 'wps_wsp_retry_failed_renewal_order_schedule' )
			|| function_exists( 'wps_wsp_handle_recurring_payment_failed_callback' );

		/**
		 * Filter whether failed payment retries are handled outside the free plugin (Pro).
		 *
		 * @since 3.0.0
		 * @param bool $pro Whether Pro handles retries.
		 */
		return (bool) apply_filters( 'wps_sfw_payment_retry_handled_externally', $pro );
	}

	/**
	 * Whether the free plugin should retry payments right now.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return 'on' === get_option( self::OPTION, '' ) && ! self::pro_handles();
	}

	/**
	 * Retry offsets in days.
	 *
	 * @return int[]
	 */
	public static function schedule() {
		return self::SCHEDULE;
	}

	/**
	 * Keep the 30-minute retry pass scheduled only while it is needed.
	 *
	 * @return void
	 */
	public function maybe_schedule() {
		if ( ! function_exists( 'as_next_scheduled_action' ) ) {
			return;
		}
		$scheduled = false !== as_next_scheduled_action( self::CRON_HOOK );
		if ( self::is_active() && ! $scheduled ) {
			as_schedule_recurring_action( time() + 5 * MINUTE_IN_SECONDS, 30 * MINUTE_IN_SECONDS, self::CRON_HOOK );
		} elseif ( ! self::is_active() && $scheduled ) {
			as_unschedule_all_actions( self::CRON_HOOK );
		}
	}

	/**
	 * Whether a gateway failure code means retrying cannot help.
	 *
	 * @param string $code Failure code.
	 * @return bool
	 */
	public static function is_hard_failure( $code ) {
		$hard = array( 'expired_card', 'stolen_card', 'lost_card', 'do_not_honor', 'fraudulent', 'revocation_of_authorization', 'invalid_account', 'card_not_supported', 'currency_not_supported', 'payment_method_detached' );
		/** This filter is documented in Pro: same list, same name. */
		$hard = (array) apply_filters( 'wps_wsp_dunning_hard_failure_codes', $hard );
		return '' !== (string) $code && in_array( strtolower( (string) $code ), array_map( 'strtolower', $hard ), true );
	}

	/**
	 * Record a failed renewal payment and set the next retry date.
	 *
	 * @param int                $order_id Renewal order ID.
	 * @param WP_Error|Throwable $error    Gateway error.
	 * @return void
	 */
	public function record_failure( $order_id, $error = null ) {
		if ( empty( $order_id ) || ! self::is_active() ) {
			return;
		}
		if ( 'yes' !== wps_sfw_get_meta_data( $order_id, 'wps_sfw_renewal_order', true ) ) {
			return;
		}

		$reason = '';
		$code   = '';
		if ( is_wp_error( $error ) ) {
			$reason = $error->get_error_message();
			$code   = (string) $error->get_error_code();
		} elseif ( $error instanceof Throwable ) {
			$reason = $error->getMessage();
			$code   = (string) $error->getCode();
		}
		$hard = self::is_hard_failure( $code );

		wps_sfw_update_meta_data( $order_id, self::META_REASON, $reason );
		wps_sfw_update_meta_data( $order_id, self::META_CODE, $code );
		wps_sfw_update_meta_data( $order_id, self::META_TYPE, $hard ? 'hard' : 'soft' );

		$done     = absint( wps_sfw_get_meta_data( $order_id, self::META_COUNT, true ) );
		$schedule = self::schedule();
		$order    = wc_get_order( $order_id );

		if ( $hard || ! isset( $schedule[ $done ] ) ) {
			wps_sfw_update_meta_data( $order_id, self::META_NEXT, 0 );
			if ( $order ) {
				$order->add_order_note( $hard ? __( 'Renewal payment failed and will not be retried automatically: the payment method needs to be updated.', 'subscriptions-for-woocommerce' ) : __( 'Renewal payment failed. All automatic retries have been used.', 'subscriptions-for-woocommerce' ) );
			}
			if ( ! $hard ) {
				/**
				 * Fires when a renewal payment still fails after all automatic retries.
				 *
				 * @since 3.0.0
				 * @param int $order_id        Renewal order ID.
				 * @param int $subscription_id Subscription ID.
				 */
				do_action( 'wps_sfw_payment_retries_exhausted', $order_id, absint( wps_sfw_get_meta_data( $order_id, 'wps_sfw_subscription', true ) ) );
			}
			return;
		}

		$next = time() + $schedule[ $done ] * DAY_IN_SECONDS;
		wps_sfw_update_meta_data( $order_id, self::META_NEXT, $next );
		if ( $order ) {
			/* translators: 1: retry number, 2: retry date */
			$order->add_order_note( sprintf( __( 'Renewal payment failed. Automatic retry %1$d of 3 scheduled for %2$s.', 'subscriptions-for-woocommerce' ), $done + 1, wps_sfw_get_the_wordpress_date_format( $next ) ) );
		}
	}

	/**
	 * Tell the customer their renewal payment failed (after the retry date is set, so the email can show it).
	 * Pro sends this email from its own failure handler, so nothing is sent here while Pro handles failures.
	 *
	 * @param int                $order_id Renewal order ID.
	 * @param WP_Error|Throwable $error    Gateway error.
	 * @return void
	 */
	public function send_failed_payment_email( $order_id, $error = null ) {
		if ( empty( $order_id ) || self::pro_handles() || 'yes' !== wps_sfw_get_meta_data( $order_id, 'wps_sfw_renewal_order', true ) ) {
			return;
		}
		if ( '' === (string) wps_sfw_get_meta_data( $order_id, self::META_TYPE, true ) && is_wp_error( $error ) ) {
			// Retry is off, so the failure was not recorded yet: store the reason for the email.
			wps_sfw_update_meta_data( $order_id, self::META_REASON, $error->get_error_message() );
			wps_sfw_update_meta_data( $order_id, self::META_CODE, (string) $error->get_error_code() );
			wps_sfw_update_meta_data( $order_id, self::META_TYPE, self::is_hard_failure( $error->get_error_code() ) ? 'hard' : 'soft' );
		}
		$mailer = WC()->mailer()->get_emails();
		if ( isset( $mailer['wps_wsp_payment_failed_retry'] ) ) {
			$mailer['wps_wsp_payment_failed_retry']->trigger( $order_id );
		}
	}

	/**
	 * Failed renewal orders that are due for a retry.
	 *
	 * @return int[]
	 */
	public static function due_orders() {
		return wc_get_orders(
			array(
				'type'       => 'shop_order',
				'status'     => array( 'wc-failed' ),
				'limit'      => 50,
				'return'     => 'ids',
				'orderby'    => 'date',
				'order'      => 'ASC',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => 'wps_sfw_renewal_order',
						'value' => 'yes',
					),
					array(
						'key'     => self::META_NEXT,
						'value'   => array( 1, time() ),
						'compare' => 'BETWEEN',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
	}

	/**
	 * Retry every due failed renewal (30-minute pass).
	 *
	 * @return void
	 */
	public function process_due_retries() {
		if ( ! self::is_active() ) {
			return;
		}
		foreach ( self::due_orders() as $order_id ) {
			$this->retry( $order_id );
		}
	}

	/**
	 * Retry one renewal order.
	 *
	 * @param int $order_id Renewal order ID.
	 * @return bool Whether the payment went through.
	 */
	public function retry( $order_id ) {
		$order           = wc_get_order( $order_id );
		$subscription_id = absint( wps_sfw_get_meta_data( $order_id, 'wps_sfw_subscription', true ) );
		if ( ! $order || $order->is_paid() || ! $subscription_id || ! wps_sfw_check_valid_subscription( $subscription_id ) ) {
			return false;
		}
		if ( 'cancelled' === wps_sfw_get_meta_data( $subscription_id, 'wps_subscription_status', true ) ) {
			wps_sfw_update_meta_data( $order_id, self::META_NEXT, 0 );
			return false;
		}

		$done = absint( wps_sfw_get_meta_data( $order_id, self::META_COUNT, true ) );
		if ( $done >= count( self::schedule() ) ) {
			wps_sfw_update_meta_data( $order_id, self::META_NEXT, 0 );
			return false;
		}

		// Count the attempt and clear the date first, so a crash or a gateway that never reports back cannot loop.
		wps_sfw_update_meta_data( $order_id, self::META_COUNT, $done + 1 );
		wps_sfw_update_meta_data( $order_id, self::META_NEXT, 0 );

		$subscription   = wc_get_order( $subscription_id );
		$payment_method = $subscription ? $subscription->get_payment_method() : '';
		if ( ! $payment_method ) {
			$payment_method = $order->get_payment_method();
		}

		/* translators: 1: retry number */
		$order->add_order_note( sprintf( __( 'Automatic payment retry %1$d of 3.', 'subscriptions-for-woocommerce' ), $done + 1 ) );
		do_action( 'wps_sfw_other_payment_gateway_renewal', $order, $subscription_id, $payment_method );
		do_action( 'wps_sfw_payment_retry_attempted', $order_id, $subscription_id, $done + 1 );

		$order = wc_get_order( $order_id );
		return $order && $order->is_paid();
	}

	/**
	 * Free plugin setting (only when Pro is not handling retries; Pro shows its own).
	 *
	 * @param array $settings General settings.
	 * @return array
	 */
	public function add_settings_field( $settings ) {
		if ( self::pro_handles() ) {
			return $settings;
		}
		$field = array(
			'title'       => __( 'Retry Failed Renewal Payments', 'subscriptions-for-woocommerce' ),
			'type'        => 'checkbox',
			'description' => __( 'Automatically retry a failed renewal payment 1, 3 and 5 days after it fails.', 'subscriptions-for-woocommerce' ),
			'subtitle'    => __( 'Up to three retries with the saved payment method. Cards that are expired, lost or blocked are not retried.', 'subscriptions-for-woocommerce' ),
			'id'          => self::OPTION,
			'checked'     => ( 'on' === get_option( self::OPTION, '' ) ? 'on' : 'off' ),
			'value'       => 'on',
			'class'       => 'sfw-checkbox-class',
		);

		$button = array_search( 'button', array_column( $settings, 'type' ), true );
		array_splice( $settings, false === $button ? count( $settings ) : $button, 0, array( $field ) );
		return $settings;
	}
}
