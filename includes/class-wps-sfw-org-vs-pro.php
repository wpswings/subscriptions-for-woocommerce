<?php
/**
 * ORG vs Pro feature comparison data.
 *
 * One list drives both parts of the "ORG vs Pro" tab: the feature lists per
 * area and the comparison table. Each feature says what the free plugin (ORG)
 * and Pro offer: true (included), false (not included) or a short text when
 * both have it in a different form.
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
 * ORG vs Pro features.
 */
class WPS_SFW_Org_Vs_Pro {

	const TAB_KEY = 'subscriptions-for-woocommerce-subscriptions-free-vs-pro';

	/**
	 * Feature areas, in display order.
	 *
	 * @return array slug => label
	 */
	public static function groups() {
		return array(
			'products' => __( 'Subscription products', 'subscriptions-for-woocommerce' ),
			'customer' => __( 'Customer self-service', 'subscriptions-for-woocommerce' ),
			'payments' => __( 'Payments and failed renewals', 'subscriptions-for-woocommerce' ),
			'emails'   => __( 'Emails', 'subscriptions-for-woocommerce' ),
			'admin'    => __( 'Store management and insights', 'subscriptions-for-woocommerce' ),
		);
	}

	/**
	 * All compared features.
	 *
	 * Keys: group, title, description, org (bool|string), pro (bool|string), new (bool, new in the free plugin 3.0.0).
	 *
	 * @return array
	 */
	public static function features() {
		$features = array(
			// Subscription products.
			array( 'products', __( 'Subscriptions on simple products', 'subscriptions-for-woocommerce' ), __( 'Sell any simple product as a recurring subscription.', 'subscriptions-for-woocommerce' ), true, true ),
			array( 'products', __( 'Billing interval and plan length', 'subscriptions-for-woocommerce' ), __( 'Bill every N days, weeks, months or years, and end the plan after a set number of payments.', 'subscriptions-for-woocommerce' ), true, true ),
			array( 'products', __( 'Sign-up fee and free trial', 'subscriptions-for-woocommerce' ), __( 'Charge a one-time sign-up fee and offer a free trial period.', 'subscriptions-for-woocommerce' ), true, true ),
			array( 'products', __( 'Subscription box', 'subscriptions-for-woocommerce' ), __( 'Let customers build a box of products that renews on a schedule.', 'subscriptions-for-woocommerce' ), true, true ),
			array( 'products', __( 'Multiple quantities', 'subscriptions-for-woocommerce' ), __( 'Customers buy more than one of a subscription product; the quantity is kept for every renewal.', 'subscriptions-for-woocommerce' ), true, true, true ),
			array( 'products', __( 'Variable subscription products', 'subscriptions-for-woocommerce' ), __( 'Different prices and billing schedules per variation.', 'subscriptions-for-woocommerce' ), false, true ),
			array( 'products', __( 'Several subscriptions in one cart', 'subscriptions-for-woocommerce' ), __( 'Buy different subscription products in a single order.', 'subscriptions-for-woocommerce' ), false, true ),
			array( 'products', __( 'Installment plans', 'subscriptions-for-woocommerce' ), __( 'Sell a product as N payments; the subscription ends after the last one.', 'subscriptions-for-woocommerce' ), false, true ),
			array( 'products', __( 'One-time purchase option', 'subscriptions-for-woocommerce' ), __( 'Offer the same product as a one-time purchase next to the subscription.', 'subscriptions-for-woocommerce' ), false, true ),
			array( 'products', __( 'Subscription start date', 'subscriptions-for-woocommerce' ), __( 'Start subscriptions on a set date or day of the month.', 'subscriptions-for-woocommerce' ), false, true ),
			array( 'products', __( 'Gift subscriptions', 'subscriptions-for-woocommerce' ), __( 'Buy a subscription for someone else.', 'subscriptions-for-woocommerce' ), false, true ),

			// Customer self-service.
			array( 'customer', __( 'Customer cancellation', 'subscriptions-for-woocommerce' ), __( 'Customers cancel from My Account.', 'subscriptions-for-woocommerce' ), true, true ),
			array( 'customer', __( 'Cancellation survey', 'subscriptions-for-woocommerce' ), __( 'Ask why customers cancel and see the reasons in a report.', 'subscriptions-for-woocommerce' ), true, true, true ),
			array( 'customer', __( 'Pause and resume', 'subscriptions-for-woocommerce' ), __( 'Customers pause a subscription and resume it later.', 'subscriptions-for-woocommerce' ), false, true ),
			array( 'customer', __( 'Skip next delivery', 'subscriptions-for-woocommerce' ), __( 'Move the next payment forward one period without cancelling.', 'subscriptions-for-woocommerce' ), false, true ),
			array( 'customer', __( 'Upgrade / downgrade with proration', 'subscriptions-for-woocommerce' ), __( 'Switch between plans with the price difference handled automatically.', 'subscriptions-for-woocommerce' ), false, true ),
			array( 'customer', __( 'Edit an active subscription', 'subscriptions-for-woocommerce' ), __( 'Customers change their active subscription themselves.', 'subscriptions-for-woocommerce' ), false, true ),
			array( 'customer', __( 'AI retention offer at cancel', 'subscriptions-for-woocommerce' ), __( 'Offer a discount or a pause before the customer cancels.', 'subscriptions-for-woocommerce' ), false, true ),

			// Payments and failed renewals.
			array( 'payments', __( 'Stripe (card and SEPA) and WPS PayPal', 'subscriptions-for-woocommerce' ), __( 'Automatic recurring payments with these gateways.', 'subscriptions-for-woocommerce' ), true, true ),
			array( 'payments', __( '3D Secure / SCA renewals', 'subscriptions-for-woocommerce' ), __( 'Renewals that need bank authentication email the customer a pay link.', 'subscriptions-for-woocommerce' ), true, true ),
			array( 'payments', __( 'More payment gateways', 'subscriptions-for-woocommerce' ), __( 'WooPayments, PayPal Payments, Braintree, Authorize.Net, eWAY, Mollie, MultiSafepay, PayHere and Payment Plugins Stripe.', 'subscriptions-for-woocommerce' ), false, true ),
			array( 'payments', __( 'Razorpay / UPI recurring', 'subscriptions-for-woocommerce' ), __( 'A Razorpay payment link for every renewal (UPI, card, netbanking).', 'subscriptions-for-woocommerce' ), false, true ),
			array( 'payments', __( 'Automatic retry of failed payments', 'subscriptions-for-woocommerce' ), __( 'Failed renewals are charged again automatically.', 'subscriptions-for-woocommerce' ), __( 'Fixed: 1, 3, 5 days', 'subscriptions-for-woocommerce' ), __( 'Your own schedule', 'subscriptions-for-woocommerce' ), true ),
			array( 'payments', __( 'Grace period after a failed renewal', 'subscriptions-for-woocommerce' ), __( 'Keep the subscription active for a few days while payment is retried.', 'subscriptions-for-woocommerce' ), false, true ),
			array( 'payments', __( 'Cancel after repeated failures', 'subscriptions-for-woocommerce' ), __( 'Cancel a subscription automatically after a set number of failed attempts.', 'subscriptions-for-woocommerce' ), false, true ),
			array( 'payments', __( 'Manual renewal payments', 'subscriptions-for-woocommerce' ), __( 'Accept renewals by bank transfer, cheque or cash on delivery.', 'subscriptions-for-woocommerce' ), false, true ),

			// Emails.
			array( 'emails', __( 'Cancelled, expired and on-hold emails', 'subscriptions-for-woocommerce' ), __( 'Tell customers when a subscription changes status.', 'subscriptions-for-woocommerce' ), true, true ),
			array( 'emails', __( 'Failed payment email with update-card link', 'subscriptions-for-woocommerce' ), __( 'Customers pay a failed renewal with a new card in one click.', 'subscriptions-for-woocommerce' ), true, true, true ),
			array( 'emails', __( 'Pre-renewal reminder email', 'subscriptions-for-woocommerce' ), __( 'Remind customers before they are charged, with manage and cancel links.', 'subscriptions-for-woocommerce' ), true, true, true ),
			array( 'emails', __( 'Win-back emails', 'subscriptions-for-woocommerce' ), __( 'Come-back emails with a coupon after a customer cancels.', 'subscriptions-for-woocommerce' ), false, true ),
			array( 'emails', __( 'More lifecycle emails', 'subscriptions-for-woocommerce' ), __( 'New subscription, payment received, plan expiring, paused and resumed.', 'subscriptions-for-woocommerce' ), false, true ),

			// Store management and insights.
			array( 'admin', __( 'Subscriptions list and management', 'subscriptions-for-woocommerce' ), __( 'View, search and manage every subscription.', 'subscriptions-for-woocommerce' ), true, true ),
			array( 'admin', __( 'Migration from WooCommerce Subscriptions', 'subscriptions-for-woocommerce' ), __( 'Import subscriptions and products in one click.', 'subscriptions-for-woocommerce' ), true, true, true ),
			array( 'admin', __( 'Memberships', 'subscriptions-for-woocommerce' ), __( 'Membership plans and restricted content linked to subscriptions.', 'subscriptions-for-woocommerce' ), true, true ),
			array( 'admin', __( 'AI Insights', 'subscriptions-for-woocommerce' ), __( 'A plain-language summary of subscription health on the dashboard.', 'subscriptions-for-woocommerce' ), true, true ),
			array( 'admin', __( 'AI churn analysis and forecasting', 'subscriptions-for-woocommerce' ), __( 'See which subscribers are at risk and where revenue is heading.', 'subscriptions-for-woocommerce' ), false, true ),
			array( 'admin', __( 'Renewal reports', 'subscriptions-for-woocommerce' ), __( 'Revenue reports plus upcoming and failed renewals views.', 'subscriptions-for-woocommerce' ), false, true ),
			array( 'admin', __( 'Create subscriptions manually', 'subscriptions-for-woocommerce' ), __( 'Admins create subscriptions for customers from the dashboard.', 'subscriptions-for-woocommerce' ), false, true ),
			array( 'admin', __( 'REST API, HPOS and WPML', 'subscriptions-for-woocommerce' ), __( 'REST API access, High-Performance Order Storage and WPML compatibility.', 'subscriptions-for-woocommerce' ), true, true ),
		);

		$features = array_map(
			function ( $f ) {
				return array(
					'group'       => $f[0],
					'title'       => $f[1],
					'description' => $f[2],
					'org'         => $f[3],
					'pro'         => $f[4],
					'new'         => ! empty( $f[5] ),
				);
			},
			$features
		);

		/**
		 * Filter the features compared on the ORG vs Pro tab.
		 *
		 * @since 3.0.0
		 * @param array $features Features (group, title, description, org, pro, new).
		 */
		return (array) apply_filters( 'wps_sfw_org_vs_pro_features', $features );
	}

	/**
	 * Features grouped by area, in display order.
	 *
	 * @return array slug => array( 'label' => string, 'features' => array )
	 */
	public static function grouped() {
		$out = array();
		foreach ( self::groups() as $slug => $label ) {
			$out[ $slug ] = array(
				'label'    => $label,
				'features' => array(),
			);
		}
		foreach ( self::features() as $feature ) {
			if ( isset( $out[ $feature['group'] ] ) ) {
				$out[ $feature['group'] ]['features'][] = $feature;
			}
		}
		return array_filter(
			$out,
			function ( $group ) {
				return ! empty( $group['features'] );
			}
		);
	}

	/**
	 * Where a feature is available: 'both', 'pro' (Pro only) or 'org' (free only).
	 *
	 * @param array $feature Feature.
	 * @return string
	 */
	public static function availability( $feature ) {
		if ( $feature['org'] && $feature['pro'] ) {
			return 'both';
		}
		return $feature['org'] ? 'org' : 'pro';
	}
}
