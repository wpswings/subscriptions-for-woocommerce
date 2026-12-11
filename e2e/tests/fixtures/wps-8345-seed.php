<?php
/**
 * WPS-8345 fixture: seed or clean up cancellation survey test data.
 *
 * Usage (WP-CLI eval-file):
 *   wps-8345-seed.php seed <count>
 *   wps-8345-seed.php cleanup <json>
 *
 * @package Subscriptions_For_Woocommerce
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited

$mode = isset( $args[0] ) ? $args[0] : 'seed';

if ( 'cleanup' === $mode ) {
	$data = json_decode( isset( $args[1] ) ? $args[1] : '{}', true );
	foreach ( (array) ( isset( $data['subscription_ids'] ) ? $data['subscription_ids'] : array() ) as $id ) {
		$sub = wc_get_order( $id );
		if ( $sub ) {
			$sub->delete( true );
		}
	}
	if ( ! empty( $data['product_id'] ) ) {
		wp_delete_post( $data['product_id'], true );
	}
	if ( ! empty( $data['page_id'] ) ) {
		wp_delete_post( $data['page_id'], true );
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( array( 'customer_id', 'admin_id' ) as $key ) {
		if ( ! empty( $data[ $key ] ) ) {
			wp_delete_user( $data[ $key ] );
		}
	}
	echo wp_json_encode( array( 'ok' => true ) );
	return;
}

$count  = isset( $args[1] ) ? max( 1, (int) $args[1] ) : 1;
$suffix = wp_generate_password( 6, false );

$admin_id = wp_insert_user(
	array(
		'user_login' => 'wps8345_admin_' . $suffix,
		'user_email' => 'wps8345_admin_' . $suffix . '@example.invalid',
		'user_pass'  => wp_generate_password( 32 ),
		'role'       => 'administrator',
	)
);

$customer_id = wp_insert_user(
	array(
		'user_login' => 'wps8345_customer_' . $suffix,
		'user_email' => 'wps8345_customer_' . $suffix . '@example.invalid',
		'user_pass'  => wp_generate_password( 32 ),
		'role'       => 'customer',
	)
);

$product = new WC_Product_Simple();
$product->set_name( 'WPS-8345 Test Subscription ' . $suffix );
$product->set_regular_price( '10' );
$product->set_status( 'private' );
$product_id = $product->save();
update_post_meta( $product_id, '_wps_sfw_product', 'yes' );
update_post_meta( $product_id, 'wps_sfw_subscription_number', 1 );
update_post_meta( $product_id, 'wps_sfw_subscription_interval', 'month' );

$subscription_ids = array();
for ( $i = 0; $i < $count; $i++ ) {
	$subscription = wps_create_subscription( array( 'customer_id' => $customer_id ) );
	$subscription->add_product( wc_get_product( $product_id ), 1 );
	$subscription->calculate_totals();
	$subscription->save();

	$id = $subscription->get_id();
	wps_sfw_update_meta_data( $id, 'wps_subscription_status', 'active' );
	wps_sfw_update_meta_data( $id, 'wps_customer_id', $customer_id );
	wps_sfw_update_meta_data( $id, 'wps_product_id', $product_id );
	wps_sfw_update_meta_data( $id, 'product_name', $product->get_name() );
	wps_sfw_update_meta_data( $id, 'product_qty', 1 );
	wps_sfw_update_meta_data( $id, 'wps_parent_order', 'manual' );
	wps_sfw_update_meta_data( $id, 'wps_sfw_subscription_number', 1 );
	wps_sfw_update_meta_data( $id, 'wps_sfw_subscription_interval', 'month' );
	wps_sfw_update_meta_data( $id, 'wps_schedule_start', time() );
	wps_sfw_update_meta_data( $id, 'wps_next_payment_date', time() + MONTH_IN_SECONDS );
	wps_sfw_update_meta_data( $id, 'wps_susbcription_end', 0 );
	wps_sfw_update_meta_data( $id, 'wps_susbcription_trial_end', 0 );

	$subscription_ids[] = $id;
}

$page_id = wp_insert_post(
	array(
		'post_title'   => 'WPS-8345 Shortcode ' . $suffix,
		'post_content' => '[wps-subscription-dashboard]',
		'post_status'  => 'publish',
		'post_type'    => 'page',
	)
);

echo wp_json_encode(
	array(
		'admin_id'         => $admin_id,
		'customer_id'      => $customer_id,
		'product_id'       => $product_id,
		'subscription_ids' => $subscription_ids,
		'page_id'          => $page_id,
		'page_url'         => get_permalink( $page_id ),
		'view_urls'        => array_map(
			function ( $id ) {
				return wc_get_endpoint_url( 'show-subscription', $id, wc_get_page_permalink( 'myaccount' ) );
			},
			$subscription_ids
		),
		'edit_urls'        => array_map(
			function ( $id ) {
				return Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()
					? admin_url( 'admin.php?page=wc-orders--wps_subscriptions&action=edit&id=' . $id )
					: admin_url( 'post.php?post=' . $id . '&action=edit' );
			},
			$subscription_ids
		),
	)
);
