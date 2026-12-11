<?php
/**
 * WPS-8346 fixture: WooCommerce Subscriptions-style source data.
 *
 * Writes `shop_subscription` records straight to the database (HPOS or posts,
 * matching the site) so the importer can be tested without WooCommerce
 * Subscriptions installed.
 *
 * Usage (WP-CLI eval-file):
 *   wps-8346-seed.php seed
 *   wps-8346-seed.php add-one <json>
 *   wps-8346-seed.php cleanup <json>
 *
 * @package Subscriptions_For_Woocommerce
 */

// phpcs:disable

use Automattic\WooCommerce\Utilities\OrderUtil;

global $wpdb;

$mode = isset( $args[0] ) ? $args[0] : 'seed';
$hpos = OrderUtil::custom_orders_table_usage_is_enabled();

/**
 * Insert one source subscription.
 */
$insert_source = function ( $status, $customer_id, $parent_id, $total, $items, $meta ) use ( $wpdb, $hpos ) {
	$now_gmt = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS * 30 );
	$billing = array(
		'first_name' => 'Wcs',
		'last_name'  => 'Customer',
		'address_1'  => '1 Test Street',
		'city'       => 'Testville',
		'postcode'   => '12345',
		'country'    => 'US',
		'email'      => 'wps8346@example.invalid',
	);

	if ( $hpos ) {
		$id = wp_insert_post( array( 'post_type' => 'shop_order_placehold', 'post_status' => 'draft', 'post_title' => 'wcs placeholder' ) );
		$wpdb->insert(
			$wpdb->prefix . 'wc_orders',
			array(
				'id'                   => $id,
				'status'               => $status,
				'currency'             => 'USD',
				'type'                 => 'shop_subscription',
				'tax_amount'           => 0,
				'total_amount'         => $total,
				'customer_id'          => $customer_id,
				'billing_email'        => $billing['email'],
				'date_created_gmt'     => $now_gmt,
				'date_updated_gmt'     => $now_gmt,
				'parent_order_id'      => $parent_id,
				'payment_method'       => 'bacs',
				'payment_method_title' => 'Direct bank transfer',
			)
		);
		$wpdb->insert( $wpdb->prefix . 'wc_order_addresses', array_merge( array( 'order_id' => $id, 'address_type' => 'billing' ), $billing ) );
		foreach ( $meta as $key => $value ) {
			$wpdb->insert( $wpdb->prefix . 'wc_orders_meta', array( 'order_id' => $id, 'meta_key' => $key, 'meta_value' => $value ) );
		}
	} else {
		$id = wp_insert_post(
			array(
				'post_type'     => 'shop_subscription',
				'post_status'   => $status,
				'post_parent'   => $parent_id,
				'post_date_gmt' => $now_gmt,
				'post_title'    => 'wcs subscription',
			)
		);
		$meta['_customer_user']        = $customer_id;
		$meta['_order_currency']       = 'USD';
		$meta['_order_total']          = $total;
		$meta['_payment_method']       = 'bacs';
		$meta['_payment_method_title'] = 'Direct bank transfer';
		foreach ( $billing as $key => $value ) {
			$meta[ '_billing_' . $key ] = $value;
		}
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}
	}

	foreach ( $items as $item ) {
		$wpdb->insert( $wpdb->prefix . 'woocommerce_order_items', array( 'order_item_name' => $item['name'], 'order_item_type' => $item['type'], 'order_id' => $id ) );
		$item_id = $wpdb->insert_id;
		foreach ( $item['meta'] as $key => $value ) {
			$wpdb->insert( $wpdb->prefix . 'woocommerce_order_itemmeta', array( 'order_item_id' => $item_id, 'meta_key' => $key, 'meta_value' => $value ) );
		}
	}

	return $id;
};

$line = function ( $product_id, $name, $qty, $total, $variation_id = 0 ) {
	return array(
		'name' => $name,
		'type' => 'line_item',
		'meta' => array(
			'_product_id'        => $product_id,
			'_variation_id'      => $variation_id,
			'_qty'               => $qty,
			'_line_subtotal'     => $total,
			'_line_subtotal_tax' => 0,
			'_line_total'        => $total,
			'_line_tax'          => 0,
			'_line_tax_data'     => serialize( array( 'total' => array(), 'subtotal' => array() ) ),
		),
	);
};

if ( 'cleanup' === $mode ) {
	$data = json_decode( isset( $args[1] ) ? $args[1] : '{}', true );

	foreach ( WPS_SFW_WCS_Migrator::get_migrated_map() as $source => $new_id ) {
		if ( in_array( $source, (array) $data['source_ids'], true ) ) {
			$sub = wc_get_order( $new_id );
			if ( $sub ) {
				$sub->delete( true );
			}
		}
	}

	foreach ( (array) $data['source_ids'] as $id ) {
		$item_ids = $wpdb->get_col( $wpdb->prepare( "SELECT order_item_id FROM {$wpdb->prefix}woocommerce_order_items WHERE order_id = %d", $id ) );
		foreach ( $item_ids as $item_id ) {
			$wpdb->delete( $wpdb->prefix . 'woocommerce_order_itemmeta', array( 'order_item_id' => $item_id ) );
		}
		$wpdb->delete( $wpdb->prefix . 'woocommerce_order_items', array( 'order_id' => $id ) );
		if ( $hpos ) {
			$wpdb->delete( $wpdb->prefix . 'wc_orders', array( 'id' => $id ) );
			$wpdb->delete( $wpdb->prefix . 'wc_orders_meta', array( 'order_id' => $id ) );
			$wpdb->delete( $wpdb->prefix . 'wc_order_addresses', array( 'order_id' => $id ) );
		}
		wp_delete_post( $id, true );
	}

	if ( ! empty( $data['parent_order_id'] ) ) {
		$order = wc_get_order( $data['parent_order_id'] );
		if ( $order ) {
			$order->delete( true );
		}
	}

	foreach ( (array) $data['product_ids'] as $product_id ) {
		$product = wc_get_product( $product_id );
		if ( $product ) {
			foreach ( $product->get_children() as $child ) {
				wp_delete_post( $child, true );
			}
		}
		wp_delete_post( $product_id, true );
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

if ( 'add-one' === $mode ) {
	$data = json_decode( isset( $args[1] ) ? $args[1] : '{}', true );
	$id   = $insert_source(
		'wc-active',
		$data['customer_id'],
		$data['parent_order_id'],
		'15.00',
		array( $line( $data['simple_id'], 'WPS-8346 Simple', 1, '15.00' ) ),
		array( '_billing_period' => 'month', '_billing_interval' => 1, '_schedule_next_payment' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS * 5 ) )
	);
	echo wp_json_encode( array( 'source_id' => $id ) );
	return;
}

$suffix = wp_generate_password( 6, false );

$admin_id = wp_insert_user(
	array(
		'user_login' => 'wps8346_admin_' . $suffix,
		'user_email' => 'wps8346_admin_' . $suffix . '@example.invalid',
		'user_pass'  => wp_generate_password( 32 ),
		'role'       => 'administrator',
	)
);

$customer_id = wp_insert_user(
	array(
		'user_login' => 'wps8346_customer_' . $suffix,
		'user_email' => 'wps8346_customer_' . $suffix . '@example.invalid',
		'user_pass'  => wp_generate_password( 32 ),
		'role'       => 'customer',
	)
);

// Simple WooCommerce Subscriptions product.
$simple = new WC_Product_Simple();
$simple->set_name( 'WPS-8346 Simple ' . $suffix );
$simple->set_regular_price( '15' );
$simple->set_status( 'private' );
$simple_id = $simple->save();
wp_set_object_terms( $simple_id, 'subscription', 'product_type' );
foreach (
	array(
		'_subscription_price'           => '15',
		'_subscription_period'          => 'month',
		'_subscription_period_interval' => '1',
		'_subscription_length'          => '12',
		'_subscription_trial_length'    => '7',
		'_subscription_trial_period'    => 'day',
		'_subscription_sign_up_fee'     => '5',
	) as $key => $value
) {
	update_post_meta( $simple_id, $key, $value );
}

// Variable WooCommerce Subscriptions product with two variations.
$variable = new WC_Product_Variable();
$variable->set_name( 'WPS-8346 Variable ' . $suffix );
$variable->set_status( 'private' );
$variable_id   = $variable->save();
$variation_ids = array();
foreach ( array( 'week' => '4', 'year' => '120' ) as $period => $price ) {
	$variation = new WC_Product_Variation();
	$variation->set_parent_id( $variable_id );
	$variation->set_regular_price( $price );
	$variation_ids[] = $variation->save();
	update_post_meta( end( $variation_ids ), '_subscription_period', $period );
	update_post_meta( end( $variation_ids ), '_subscription_period_interval', '1' );
}
wp_set_object_terms( $variable_id, 'variable-subscription', 'product_type' );

// Real parent order.
$order = wc_create_order( array( 'customer_id' => $customer_id ) );
$order->add_product( wc_get_product( $simple_id ), 1 );
$order->set_payment_method( 'bacs' );
$order->calculate_totals();
$order->set_status( 'completed' );
$order->save();
$parent_id = $order->get_id();

$next  = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS * 10 );
$end   = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS * 20 );
$past  = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS * 2 );
$base  = array( '_billing_period' => 'month', '_billing_interval' => '1' );
$items = array( $line( $simple_id, 'WPS-8346 Simple', 2, '30.00' ) );

$sources = array(
	'active'         => $insert_source( 'wc-active', $customer_id, $parent_id, '30.00', $items, $base + array( '_schedule_next_payment' => $next, '_stripe_customer_id' => 'cus_test8346', '_stripe_source_id' => 'pm_test8346' ) ),
	'on_hold'        => $insert_source( 'wc-on-hold', $customer_id, $parent_id, '30.00', $items, $base + array( '_schedule_next_payment' => $next ) ),
	'cancelled'      => $insert_source( 'wc-cancelled', $customer_id, $parent_id, '30.00', $items, $base + array( '_schedule_cancelled' => $past ) ),
	'pending_cancel' => $insert_source( 'wc-pending-cancel', $customer_id, $parent_id, '30.00', $items, $base + array( '_schedule_end' => $end ) ),
	'expired'        => $insert_source( 'wc-expired', $customer_id, $parent_id, '30.00', $items, $base + array( '_schedule_end' => $past ) ),
	'switched'       => $insert_source( 'wc-switched', $customer_id, $parent_id, '30.00', $items, $base ),
	'multi'          => $insert_source( 'wc-active', $customer_id, $parent_id, '45.00', array( $line( $simple_id, 'WPS-8346 Simple', 1, '15.00' ), $line( $variable_id, 'WPS-8346 Variable', 1, '30.00', $variation_ids[0] ) ), $base + array( '_schedule_next_payment' => $next ) ),
	'missing'        => $insert_source( 'wc-active', $customer_id, $parent_id, '9.00', array( $line( 999999999, 'Deleted product', 1, '9.00' ) ), $base + array( '_schedule_next_payment' => $next ) ),
	'no_parent'      => $insert_source( 'wc-active', $customer_id, 0, '4.00', array( $line( $variable_id, 'WPS-8346 Variable', 1, '4.00', $variation_ids[0] ) ), array( '_billing_period' => 'week', '_billing_interval' => '2', '_schedule_next_payment' => $next ) ),
);

echo wp_json_encode(
	array(
		'admin_id'        => $admin_id,
		'customer_id'     => $customer_id,
		'simple_id'       => $simple_id,
		'variable_id'     => $variable_id,
		'variation_ids'   => $variation_ids,
		'product_ids'     => array( $simple_id, $variable_id ),
		'parent_order_id' => $parent_id,
		'sources'         => $sources,
		'source_ids'      => array_values( $sources ),
		'next_gmt'        => $next,
		'end_gmt'         => $end,
		'hpos'            => $hpos,
	)
);
