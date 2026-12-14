<?php
/**
 * Pre-renewal reminder email (moved from Pro).
 *
 * Once a day, subscriptions that renew within the next N days (default 7)
 * get one reminder email per payment date, with a link to manage or cancel.
 *
 * Uses Pro's option (`wsp_send_before_recurring_reminder`), email ID
 * (`wps_wsp_recurring_reminder`), template names and "sent" meta, so settings
 * carry over and no reminder is sent twice when Pro is added or removed.
 * While an older Pro still runs its own reminder, this class stays out.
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

use Automattic\WooCommerce\Utilities\OrderUtil;

/**
 * Renewal reminder.
 */
class WPS_SFW_Renewal_Reminder {

	const OPTION     = 'wsp_send_before_recurring_reminder';
	const DEFAULT    = 7;
	const CRON_HOOK  = 'wps_sfw_send_renewal_reminders';
	const EMAIL_ID   = 'wps_wsp_recurring_reminder';
	const META_FOR   = 'wps_wsp_recurring_reminder_sent_for';
	const META_FLAG  = 'wps_sfw_is_recurring_reminder_sent';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'init', array( $this, 'maybe_schedule' ), 30 );
		add_action( self::CRON_HOOK, array( $this, 'send_due_reminders' ) );
		add_filter( 'wps_sfw_general_settings_array', array( $this, 'add_settings_field' ), 96 );
	}

	/**
	 * Whether an older Pro still runs its own reminder.
	 *
	 * @return bool
	 */
	public static function older_pro_handles() {
		return (bool) has_action( 'wps_wsp_send_reminder_recurring' );
	}

	/**
	 * Keep the daily pass scheduled only while the free plugin runs reminders.
	 *
	 * @return void
	 */
	public function maybe_schedule() {
		if ( ! function_exists( 'as_next_scheduled_action' ) ) {
			return;
		}
		$scheduled = false !== as_next_scheduled_action( self::CRON_HOOK );
		if ( ! self::older_pro_handles() && wps_sfw_check_plugin_enable() && ! $scheduled ) {
			as_schedule_recurring_action( strtotime( 'tomorrow 08:00' ), DAY_IN_SECONDS, self::CRON_HOOK );
		} elseif ( self::older_pro_handles() && $scheduled ) {
			as_unschedule_all_actions( self::CRON_HOOK );
		}
	}

	/**
	 * Subscriptions renewing after $from and on or before $to.
	 *
	 * @param int $from Start timestamp.
	 * @param int $to   End timestamp.
	 * @return int[]
	 */
	public static function due_subscription_ids( $from, $to ) {
		global $wpdb;

		if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
			$query = "
				SELECT DISTINCT orders.id
				FROM {$wpdb->prefix}wc_orders AS orders
				INNER JOIN {$wpdb->prefix}wc_orders_meta AS status_meta
					ON orders.id = status_meta.order_id AND status_meta.meta_key = 'wps_subscription_status'
				INNER JOIN {$wpdb->prefix}wc_orders_meta AS parent_meta
					ON orders.id = parent_meta.order_id AND parent_meta.meta_key = 'wps_parent_order'
				INNER JOIN {$wpdb->prefix}wc_orders_meta AS payment_meta
					ON orders.id = payment_meta.order_id AND payment_meta.meta_key = 'wps_next_payment_date'
				WHERE orders.type = 'wps_subscriptions'
					AND orders.status = 'wc-wps_renewal'
					AND status_meta.meta_value IN ( 'active', 'pending' )
					AND CAST( payment_meta.meta_value AS UNSIGNED ) > %d
					AND CAST( payment_meta.meta_value AS UNSIGNED ) <= %d
			";
		} else {
			$query = "
				SELECT DISTINCT posts.ID
				FROM {$wpdb->posts} AS posts
				INNER JOIN {$wpdb->postmeta} AS status_meta
					ON posts.ID = status_meta.post_id AND status_meta.meta_key = 'wps_subscription_status'
				INNER JOIN {$wpdb->postmeta} AS parent_meta
					ON posts.ID = parent_meta.post_id AND parent_meta.meta_key = 'wps_parent_order'
				INNER JOIN {$wpdb->postmeta} AS payment_meta
					ON posts.ID = payment_meta.post_id AND payment_meta.meta_key = 'wps_next_payment_date'
				WHERE posts.post_type = 'wps_subscriptions'
					AND posts.post_status = 'wc-wps_renewal'
					AND status_meta.meta_value IN ( 'active', 'pending' )
					AND CAST( payment_meta.meta_value AS UNSIGNED ) > %d
					AND CAST( payment_meta.meta_value AS UNSIGNED ) <= %d
			";
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- only $wpdb->prefix identifiers are interpolated; values use %d.
		$ids = $wpdb->get_col( $wpdb->prepare( $query, $from, $to ) );

		/**
		 * Filter the subscriptions that get a renewal reminder in this pass.
		 *
		 * @since 3.0.0
		 * @param int[] $ids  Subscription IDs.
		 * @param int   $from Window start.
		 * @param int   $to   Window end.
		 */
		return array_map( 'absint', (array) apply_filters( 'wps_sfw_renewal_reminder_subscription_ids', $ids, $from, $to ) );
	}

	/**
	 * Daily pass: one reminder per subscription per payment date.
	 *
	 * @return int Number of reminders sent.
	 */
	public function send_due_reminders() {
		if ( self::older_pro_handles() || ! wps_sfw_check_plugin_enable() ) {
			return 0;
		}

		$now = current_time( 'timestamp' );
		$end = strtotime( gmdate( 'Y-m-d', $now ) . ' 23:59:59 UTC' ) + wps_sfw_renewal_reminder_days() * DAY_IN_SECONDS;

		// A window (not an exact day) so a late or skipped daily run still sends the reminder.
		$ids    = self::due_subscription_ids( $now, $end );
		$mailer = $ids ? WC()->mailer()->get_emails() : array();
		$sent   = 0;

		foreach ( $ids as $subscription_id ) {
			if ( ! wps_sfw_check_valid_subscription( $subscription_id ) ) {
				continue;
			}
			$payment_date = absint( wps_sfw_get_meta_data( $subscription_id, 'wps_next_payment_date', true ) );
			if ( ! $payment_date || absint( wps_sfw_get_meta_data( $subscription_id, self::META_FOR, true ) ) === $payment_date ) {
				continue;
			}
			if ( ! wps_sfw_get_meta_data( $subscription_id, self::META_FOR, true ) && 'sent' === wps_sfw_get_meta_data( $subscription_id, self::META_FLAG, true ) ) {
				// Already sent for this cycle by the old flag-only logic: adopt it instead of sending twice.
				wps_sfw_update_meta_data( $subscription_id, self::META_FOR, $payment_date );
				continue;
			}

			if ( isset( $mailer[ self::EMAIL_ID ] ) ) {
				$mailer[ self::EMAIL_ID ]->trigger( $subscription_id );
			}
			wps_sfw_update_meta_data( $subscription_id, self::META_FLAG, 'sent' );
			wps_sfw_update_meta_data( $subscription_id, self::META_FOR, $payment_date );
			++$sent;
		}
		return $sent;
	}

	/**
	 * Days-before setting (General tab), hidden while an older Pro shows its own.
	 *
	 * @param array $settings General settings.
	 * @return array
	 */
	public function add_settings_field( $settings ) {
		if ( self::older_pro_handles() ) {
			return $settings;
		}
		$field = array(
			'title'       => __( 'Renewal Reminder (days before)', 'subscriptions-for-woocommerce' ),
			'type'        => 'number',
			'description' => __( 'Days before a renewal to send the "Subscription Recurring Payment Notification" email (turn it on in WooCommerce → Settings → Emails).', 'subscriptions-for-woocommerce' ),
			'subtitle'    => __( 'The email shows the renewal date and amount, with a link to manage or cancel the subscription.', 'subscriptions-for-woocommerce' ),
			'id'          => self::OPTION,
			'value'       => wps_sfw_renewal_reminder_days(),
			'class'       => 'sfw-number-class',
			'placeholder' => (string) self::DEFAULT,
			'min'         => 1,
		);

		$button = array_search( 'button', array_column( $settings, 'type' ), true );
		array_splice( $settings, false === $button ? count( $settings ) : $button, 0, array( $field ) );
		return $settings;
	}
}
