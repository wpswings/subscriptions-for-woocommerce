<?php
/**
 * WPS-8349 fixture: active subscriptions for the milestone notice.
 *
 * Usage (WP-CLI eval-file):
 *   wps-8349-seed.php setup
 *   wps-8349-seed.php add <json> <count>
 *   wps-8349-seed.php cleanup <json>
 *
 * @package Subscriptions_For_Woocommerce
 */

// phpcs:disable

$mode = isset( $args[0] ) ? $args[0] : 'setup';
$data = isset( $args[1] ) ? json_decode( $args[1], true ) : array();

if ( 'setup' === $mode ) {
	$s        = wp_generate_password( 6, false );
	$admin    = wp_insert_user( array( 'user_login' => 'wps8349_admin_' . $s, 'user_email' => 'wps8349_admin_' . $s . '@example.invalid', 'user_pass' => wp_generate_password( 32 ), 'role' => 'administrator' ) );
	$customer = wp_insert_user( array( 'user_login' => 'wps8349_customer_' . $s, 'user_email' => 'wps8349_customer_' . $s . '@example.invalid', 'user_pass' => wp_generate_password( 32 ), 'role' => 'customer' ) );
	$product  = new WC_Product_Simple();
	$product->set_name( 'WPS-8349 Plan ' . $s );
	$product->set_regular_price( '10' );
	$product->set_status( 'private' );
	echo wp_json_encode( array( 'admin_id' => $admin, 'customer_id' => $customer, 'product_id' => $product->save(), 'subscription_ids' => array() ) );
	return;
}

if ( 'add' === $mode ) {
	$count   = isset( $args[2] ) ? max( 0, (int) $args[2] ) : 0;
	$product = wc_get_product( $data['product_id'] );
	for ( $i = 0; $i < $count; $i++ ) {
		$sub = wps_create_subscription( array( 'customer_id' => $data['customer_id'] ) );
		$sub->add_product( $product, 1 );
		$sub->calculate_totals();
		$sub->save();
		$id = $sub->get_id();
		wps_sfw_update_meta_key_for_susbcription(
			$id,
			array(
				'wps_subscription_status'       => 'active',
				'wps_customer_id'               => $data['customer_id'],
				'wps_parent_order'              => 'manual',
				'product_id'                    => $data['product_id'],
				'product_qty'                   => 1,
				'wps_sfw_subscription_number'   => 1,
				'wps_sfw_subscription_interval' => 'month',
				'wps_next_payment_date'         => time() + MONTH_IN_SECONDS,
			)
		);
		$data['subscription_ids'][] = $id;
	}
	delete_transient( 'wps_sfw_active_subscriber_count' );
	echo wp_json_encode( $data );
	return;
}

if ( 'cleanup' === $mode ) {
	foreach ( (array) $data['subscription_ids'] as $id ) {
		$sub = wc_get_order( $id );
		if ( $sub ) {
			$sub->delete( true );
		}
	}
	wp_delete_post( $data['product_id'], true );
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( $data['customer_id'] );
	wp_delete_user( $data['admin_id'] );
	delete_transient( 'wps_sfw_active_subscriber_count' );
	echo wp_json_encode( array( 'ok' => true ) );
}
