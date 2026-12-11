<?php
/**
 * WooCommerce Subscriptions importer.
 *
 * Copies WooCommerce Subscriptions (`shop_subscription`) records into WPS
 * subscriptions and converts WooCommerce Subscriptions products into WPS
 * subscription products. Source data is read straight from the database
 * (HPOS or posts storage), so the migration also works after WooCommerce
 * Subscriptions has been deactivated. Source subscriptions are never changed.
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
 * WooCommerce Subscriptions → WPS subscriptions migrator.
 */
class WPS_SFW_WCS_Migrator {

	const SOURCE_TYPE      = 'shop_subscription';
	const SOURCE_META      = 'wps_sfw_wcs_source_id';
	const PRODUCT_BACKUP   = '_wps_sfw_wcs_original_type';
	const TAB_KEY          = 'wps-sfw-wcs-migration';
	const AJAX_ACTION      = 'wps_sfw_wcs_migrate_batch';
	const NONCE_ACTION     = 'wps_sfw_wcs_migrate';
	const DEFAULT_BATCH    = 20;
	const SKIPPED_STATUSES = array( 'wc-switched', 'trash', 'draft', 'auto-draft', 'checkout-draft' );

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_filter( 'wps_sfw_sfw_plugin_standard_admin_settings_tabs_before', array( $this, 'add_tab' ) );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( $this, 'ajax_batch' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::add_command( 'wps-sfw migrate-wcs', array( $this, 'cli_migrate' ) );
		}
	}

	/**
	 * Whether WooCommerce Subscriptions is active.
	 *
	 * @return bool
	 */
	public static function is_wcs_active() {
		return class_exists( 'WC_Subscriptions' ) || function_exists( 'wcs_get_subscription' );
	}

	/**
	 * Whether the HPOS orders table holds WooCommerce Subscriptions data.
	 *
	 * @return bool
	 */
	public static function uses_hpos_source() {
		global $wpdb;

		$table = $wpdb->prefix . 'wc_orders';
		if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return false;
		}

		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$table} WHERE type = %s LIMIT 1", self::SOURCE_TYPE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Source subscription counts per status.
	 *
	 * @return array status => count
	 */
	public static function count_source_by_status() {
		global $wpdb;

		if ( self::uses_hpos_source() ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS total FROM {$wpdb->prefix}wc_orders WHERE type = %s GROUP BY status", self::SOURCE_TYPE ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_status AS status, COUNT(*) AS total FROM {$wpdb->posts} WHERE post_type = %s GROUP BY post_status", self::SOURCE_TYPE ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		$counts = array();
		foreach ( (array) $rows as $row ) {
			$counts[ $row['status'] ] = (int) $row['total'];
		}

		return $counts;
	}

	/**
	 * All source subscription IDs that can be imported, oldest first.
	 *
	 * @return int[]
	 */
	public static function get_source_ids() {
		global $wpdb;

		$skip         = self::SKIPPED_STATUSES;
		$placeholders = implode( ', ', array_fill( 0, count( $skip ), '%s' ) );

		if ( self::uses_hpos_source() ) {
			$sql = "SELECT id FROM {$wpdb->prefix}wc_orders WHERE type = %s AND status NOT IN ( {$placeholders} ) ORDER BY id ASC";
		} else {
			$sql = "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status NOT IN ( {$placeholders} ) ORDER BY ID ASC";
		}

		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( $sql, array_merge( array( self::SOURCE_TYPE ), $skip ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Map of source ID => WPS subscription ID for everything already imported.
	 *
	 * @return array
	 */
	public static function get_migrated_map() {
		global $wpdb;

		$map  = array();
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id AS id, meta_value AS source FROM {$wpdb->postmeta} WHERE meta_key = %s", self::SOURCE_META ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$meta_table = $wpdb->prefix . 'wc_orders_meta';
		if ( $meta_table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $meta_table ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$rows = array_merge( (array) $rows, (array) $wpdb->get_results( $wpdb->prepare( "SELECT order_id AS id, meta_value AS source FROM {$meta_table} WHERE meta_key = %s", self::SOURCE_META ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		foreach ( (array) $rows as $row ) {
			$map[ (int) $row['source'] ] = (int) $row['id'];
		}

		return $map;
	}

	/**
	 * Source IDs still waiting to be imported (not yet imported and not reported as failed).
	 *
	 * @param array $exclude Source IDs to leave out (e.g. failures in this run).
	 * @return int[]
	 */
	public static function get_pending_ids( $exclude = array() ) {
		$migrated = self::get_migrated_map();

		return array_values(
			array_filter(
				self::get_source_ids(),
				function ( $id ) use ( $migrated, $exclude ) {
					return ! isset( $migrated[ $id ] ) && ! in_array( $id, $exclude, true );
				}
			)
		);
	}

	/**
	 * Products created by WooCommerce Subscriptions that are not converted yet.
	 *
	 * @return int[]
	 */
	public static function get_source_product_ids() {
		$ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
						'taxonomy' => 'product_type',
						'field'    => 'slug',
						'terms'    => array( 'subscription', 'variable-subscription' ),
					),
				),
			)
		);

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Read one source subscription into a normalized array.
	 *
	 * @param int $id Source subscription ID.
	 * @return array|null
	 */
	public static function read_source( $id ) {
		global $wpdb;

		$id = absint( $id );

		if ( self::uses_hpos_source() ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wc_orders WHERE id = %d AND type = %s", $id, self::SOURCE_TYPE ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( ! $row ) {
				return null;
			}

			$meta = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->prefix}wc_orders_meta WHERE order_id = %d", $id ), ARRAY_A ) as $m ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$meta[ $m['meta_key'] ] = $m['meta_value'];
			}

			$addresses = array(
				'billing'  => array(),
				'shipping' => array(),
			);
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wc_order_addresses WHERE order_id = %d", $id ), ARRAY_A ) as $address ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$type = $address['address_type'];
				unset( $address['id'], $address['order_id'], $address['address_type'] );
				if ( isset( $addresses[ $type ] ) ) {
					$addresses[ $type ] = array_filter( $address, 'is_string' );
				}
			}

			$source = array(
				'id'                   => $id,
				'status'               => $row['status'],
				'customer_id'          => (int) $row['customer_id'],
				'parent_id'            => (int) $row['parent_order_id'],
				'currency'             => $row['currency'],
				'payment_method'       => (string) $row['payment_method'],
				'payment_method_title' => (string) $row['payment_method_title'],
				'total'                => (float) $row['total_amount'],
				'date_created_gmt'     => $row['date_created_gmt'],
				'billing'              => $addresses['billing'],
				'shipping'             => $addresses['shipping'],
				'meta'                 => $meta,
			);
		} else {
			$post = get_post( $id );
			if ( ! $post || self::SOURCE_TYPE !== $post->post_type ) {
				return null;
			}

			$meta = array();
			foreach ( (array) get_post_meta( $id ) as $key => $values ) {
				$meta[ $key ] = is_array( $values ) ? reset( $values ) : $values;
			}

			$address = function ( $type ) use ( $meta ) {
				$fields = array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'email', 'phone' );
				$out    = array();
				foreach ( $fields as $field ) {
					if ( isset( $meta[ '_' . $type . '_' . $field ] ) ) {
						$out[ $field ] = $meta[ '_' . $type . '_' . $field ];
					}
				}
				return $out;
			};

			$source = array(
				'id'                   => $id,
				'status'               => $post->post_status,
				'customer_id'          => isset( $meta['_customer_user'] ) ? (int) $meta['_customer_user'] : 0,
				'parent_id'            => (int) $post->post_parent,
				'currency'             => isset( $meta['_order_currency'] ) ? $meta['_order_currency'] : get_woocommerce_currency(),
				'payment_method'       => isset( $meta['_payment_method'] ) ? $meta['_payment_method'] : '',
				'payment_method_title' => isset( $meta['_payment_method_title'] ) ? $meta['_payment_method_title'] : '',
				'total'                => isset( $meta['_order_total'] ) ? (float) $meta['_order_total'] : 0,
				'date_created_gmt'     => $post->post_date_gmt,
				'billing'              => $address( 'billing' ),
				'shipping'             => $address( 'shipping' ),
				'meta'                 => $meta,
			);
		}

		$source['items'] = self::read_items( $id );

		return $source;
	}

	/**
	 * Read the order items of a source subscription.
	 *
	 * @param int $id Source subscription ID.
	 * @return array
	 */
	private static function read_items( $id ) {
		global $wpdb;

		$items = array();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT order_item_id, order_item_name, order_item_type FROM {$wpdb->prefix}woocommerce_order_items WHERE order_id = %d ORDER BY order_item_id ASC", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		foreach ( (array) $rows as $row ) {
			$meta = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->prefix}woocommerce_order_itemmeta WHERE order_item_id = %d", $row['order_item_id'] ), ARRAY_A ) as $m ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$meta[ $m['meta_key'] ] = $m['meta_value'];
			}

			$items[] = array(
				'name' => $row['order_item_name'],
				'type' => $row['order_item_type'],
				'meta' => $meta,
			);
		}

		return $items;
	}

	/**
	 * Map a WooCommerce Subscriptions status to a WPS status.
	 *
	 * @param string $status Source status.
	 * @return string
	 */
	public static function map_status( $status ) {
		$map = array(
			'wc-active'         => 'active',
			'wc-pending-cancel' => 'active',
			'wc-on-hold'        => 'on-hold',
			'wc-cancelled'      => 'cancelled',
			'wc-expired'        => 'expired',
			'wc-pending'        => 'pending',
		);

		return isset( $map[ $status ] ) ? $map[ $status ] : 'pending';
	}

	/**
	 * Convert a WooCommerce Subscriptions GMT date (Y-m-d H:i:s) to the site-local
	 * timestamp format WPS stores, or 0 when empty.
	 *
	 * @param mixed $gmt GMT date.
	 * @return int
	 */
	public static function to_local_timestamp( $gmt ) {
		if ( empty( $gmt ) || '0' === (string) $gmt ) {
			return 0;
		}

		$local = get_date_from_gmt( (string) $gmt );

		return $local ? (int) strtotime( $local ) : 0;
	}

	/**
	 * Import one source subscription.
	 *
	 * @param int $source_id Source subscription ID.
	 * @return int|WP_Error New WPS subscription ID.
	 */
	public static function import_subscription( $source_id ) {
		$migrated = self::get_migrated_map();
		if ( isset( $migrated[ $source_id ] ) ) {
			return new WP_Error( 'already_imported', __( 'Already imported.', 'subscriptions-for-woocommerce' ) );
		}

		$source = self::read_source( $source_id );
		if ( ! $source ) {
			return new WP_Error( 'not_found', __( 'Subscription not found.', 'subscriptions-for-woocommerce' ) );
		}

		$line_items = array_values(
			array_filter(
				$source['items'],
				function ( $item ) {
					return 'line_item' === $item['type'];
				}
			)
		);

		if ( empty( $line_items ) ) {
			return new WP_Error( 'no_products', __( 'The subscription has no products.', 'subscriptions-for-woocommerce' ) );
		}

		if ( count( $line_items ) > 1 ) {
			return new WP_Error( 'multiple_products', __( 'The subscription has more than one product. WPS renews one product per subscription, so it needs to be split manually.', 'subscriptions-for-woocommerce' ) );
		}

		$item       = $line_items[0];
		$product_id = ! empty( $item['meta']['_variation_id'] ) ? (int) $item['meta']['_variation_id'] : ( isset( $item['meta']['_product_id'] ) ? (int) $item['meta']['_product_id'] : 0 );
		$product    = $product_id ? wc_get_product( $product_id ) : false;

		if ( ! $product ) {
			return new WP_Error( 'missing_product', __( 'The subscription product no longer exists.', 'subscriptions-for-woocommerce' ) );
		}

		$meta     = $source['meta'];
		$qty      = isset( $item['meta']['_qty'] ) ? max( 1, (int) $item['meta']['_qty'] ) : 1;
		$period   = isset( $meta['_billing_period'] ) && in_array( $meta['_billing_period'], array( 'day', 'week', 'month', 'year' ), true ) ? $meta['_billing_period'] : 'month';
		$interval = isset( $meta['_billing_interval'] ) ? max( 1, (int) $meta['_billing_interval'] ) : 1;
		$status   = self::map_status( $source['status'] );

		$subscription = wps_create_subscription(
			array(
				'customer_id'  => $source['customer_id'],
				'date_created' => $source['date_created_gmt'] ? strtotime( $source['date_created_gmt'] . ' UTC' ) : time(),
				'currency'     => $source['currency'],
				'created_via'  => 'wcs_migration',
			)
		);

		$subscription->set_address( $source['billing'], 'billing' );
		$subscription->set_address( $source['shipping'], 'shipping' );
		$subscription->set_payment_method( $source['payment_method'] );
		$subscription->set_payment_method_title( $source['payment_method_title'] );
		$subscription->set_order_key( wc_generate_order_key() );

		foreach ( $source['items'] as $source_item ) {
			$new_item = self::build_item( $source_item );
			if ( $new_item ) {
				$subscription->add_item( $new_item );
			}
		}

		$subscription->update_taxes();
		$subscription->set_total( $source['total'] );
		$subscription->save();

		$subscription_id = $subscription->get_id();
		$item_meta       = $item['meta'];
		$parent_valid    = $source['parent_id'] && wc_get_order( $source['parent_id'] );

		$args = array(
			self::SOURCE_META               => $source_id,
			'wps_sfw_new_sub'               => 'yes',
			'wps_subscription_status'       => $status,
			'wps_customer_id'               => $source['customer_id'],
			'wps_parent_order'              => $parent_valid ? $source['parent_id'] : 'manual',
			'wps_schedule_start'            => self::to_local_timestamp( isset( $meta['_schedule_start'] ) ? $meta['_schedule_start'] : $source['date_created_gmt'] ),
			'wps_next_payment_date'         => self::to_local_timestamp( isset( $meta['_schedule_next_payment'] ) ? $meta['_schedule_next_payment'] : '' ),
			'wps_susbcription_end'          => self::to_local_timestamp( isset( $meta['_schedule_end'] ) ? $meta['_schedule_end'] : '' ),
			'wps_susbcription_trial_end'    => self::to_local_timestamp( isset( $meta['_schedule_trial_end'] ) ? $meta['_schedule_trial_end'] : '' ),
			'wps_sfw_subscription_number'   => $interval,
			'wps_sfw_subscription_interval' => $period,
			'wps_order_currency'            => $source['currency'],
			'product_id'                    => $product_id,
			'product_name'                  => $product->get_name(),
			'product_qty'                   => $qty,
			'line_subtotal'                 => isset( $item_meta['_line_subtotal'] ) ? $item_meta['_line_subtotal'] : 0,
			'line_subtotal_tax'             => isset( $item_meta['_line_subtotal_tax'] ) ? $item_meta['_line_subtotal_tax'] : 0,
			'line_total'                    => isset( $item_meta['_line_total'] ) ? $item_meta['_line_total'] : 0,
			'line_tax'                      => isset( $item_meta['_line_tax'] ) ? $item_meta['_line_tax'] : 0,
			'line_tax_data'                 => isset( $item_meta['_line_tax_data'] ) ? maybe_unserialize( $item_meta['_line_tax_data'] ) : array(),
			'wps_recurring_total'           => isset( $item_meta['_line_total'] ) ? $item_meta['_line_total'] : $source['total'],
			'_payment_method'               => $source['payment_method'],
			'_payment_method_title'         => $source['payment_method_title'],
		);

		if ( 'wc-cancelled' === $source['status'] ) {
			$args['wps_subscription_cancelled_by']   = 'wcs_migration';
			$args['wps_subscription_cancelled_date'] = self::to_local_timestamp( isset( $meta['_schedule_cancelled'] ) ? $meta['_schedule_cancelled'] : '' );
		}

		// Payment tokens stored on the source subscription by the Stripe gateway.
		foreach ( array( '_stripe_customer_id', '_stripe_source_id' ) as $token_key ) {
			if ( ! empty( $meta[ $token_key ] ) ) {
				$args[ $token_key ] = $meta[ $token_key ];
			}
		}

		/**
		 * Filter the meta saved on a subscription imported from WooCommerce Subscriptions.
		 *
		 * @since 3.0.0
		 * @param array $args            Meta key => value.
		 * @param array $source          Normalized source subscription.
		 * @param int   $subscription_id New WPS subscription ID.
		 */
		$args = apply_filters( 'wps_sfw_wcs_migrated_subscription_meta', $args, $source, $subscription_id );

		wps_sfw_update_meta_key_for_susbcription( $subscription_id, $args );

		$subscription = wc_get_order( $subscription_id );
		if ( $subscription ) {
			/* translators: %d: WooCommerce Subscriptions subscription ID */
			$subscription->add_order_note( sprintf( __( 'Imported from WooCommerce Subscriptions #%d.', 'subscriptions-for-woocommerce' ), $source_id ) );
		}

		if ( $parent_valid ) {
			wps_sfw_update_meta_data( $source['parent_id'], 'wps_subscription_id', $subscription_id );
		}

		/**
		 * Fires after a WooCommerce Subscriptions subscription is imported.
		 *
		 * @since 3.0.0
		 * @param int   $subscription_id New WPS subscription ID.
		 * @param int   $source_id       Source subscription ID.
		 * @param array $source          Normalized source subscription.
		 */
		do_action( 'wps_sfw_wcs_subscription_migrated', $subscription_id, $source_id, $source );

		return $subscription_id;
	}

	/**
	 * Build a new order item from a source item.
	 *
	 * @param array $source_item Source item.
	 * @return WC_Order_Item|null
	 */
	private static function build_item( $source_item ) {
		$meta = $source_item['meta'];

		switch ( $source_item['type'] ) {
			case 'line_item':
				$item = new WC_Order_Item_Product();
				$item->set_props(
					array(
						'name'         => $source_item['name'],
						'product_id'   => isset( $meta['_product_id'] ) ? (int) $meta['_product_id'] : 0,
						'variation_id' => isset( $meta['_variation_id'] ) ? (int) $meta['_variation_id'] : 0,
						'quantity'     => isset( $meta['_qty'] ) ? (int) $meta['_qty'] : 1,
						'subtotal'     => isset( $meta['_line_subtotal'] ) ? $meta['_line_subtotal'] : 0,
						'total'        => isset( $meta['_line_total'] ) ? $meta['_line_total'] : 0,
						'subtotal_tax' => isset( $meta['_line_subtotal_tax'] ) ? $meta['_line_subtotal_tax'] : 0,
						'total_tax'    => isset( $meta['_line_tax'] ) ? $meta['_line_tax'] : 0,
					)
				);
				return $item;

			case 'shipping':
				$item = new WC_Order_Item_Shipping();
				$item->set_props(
					array(
						'method_title' => $source_item['name'],
						'method_id'    => isset( $meta['method_id'] ) ? $meta['method_id'] : '',
						'total'        => isset( $meta['cost'] ) ? $meta['cost'] : 0,
					)
				);
				return $item;

			case 'fee':
				$item = new WC_Order_Item_Fee();
				$item->set_props(
					array(
						'name'      => $source_item['name'],
						'total'     => isset( $meta['_line_total'] ) ? $meta['_line_total'] : 0,
						'total_tax' => isset( $meta['_line_tax'] ) ? $meta['_line_tax'] : 0,
					)
				);
				return $item;
		}

		return null;
	}

	/**
	 * Convert a WooCommerce Subscriptions product into a WPS subscription product.
	 *
	 * @param int $product_id Product ID.
	 * @return bool True when converted.
	 */
	public static function convert_product( $product_id ) {
		$terms = wp_get_object_terms( $product_id, 'product_type', array( 'fields' => 'slugs' ) );
		$type  = is_array( $terms ) && $terms ? $terms[0] : '';

		if ( ! in_array( $type, array( 'subscription', 'variable-subscription' ), true ) ) {
			return false;
		}

		update_post_meta( $product_id, self::PRODUCT_BACKUP, $type );

		if ( 'subscription' === $type ) {
			self::copy_product_meta( $product_id, $product_id );
			wp_set_object_terms( $product_id, 'simple', 'product_type' );
		} else {
			$variation_ids = get_children(
				array(
					'post_parent' => $product_id,
					'post_type'   => 'product_variation',
					'fields'      => 'ids',
				)
			);
			foreach ( (array) $variation_ids as $variation_id ) {
				self::copy_product_meta( $variation_id, $variation_id );
				update_post_meta( $variation_id, 'wps_sfw_variable_product', 'yes' );
			}
			if ( $variation_ids ) {
				self::copy_product_meta( reset( $variation_ids ), $product_id );
			}
			update_post_meta( $product_id, 'wps_sfw_variable_product', 'yes' );
			wp_set_object_terms( $product_id, 'variable', 'product_type' );
		}

		if ( function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients( $product_id );
		}

		/**
		 * Fires after a WooCommerce Subscriptions product is converted.
		 *
		 * @since 3.0.0
		 * @param int    $product_id Product ID.
		 * @param string $type       Original product type.
		 */
		do_action( 'wps_sfw_wcs_product_migrated', $product_id, $type );

		return true;
	}

	/**
	 * Copy WooCommerce Subscriptions product settings to WPS product meta.
	 *
	 * @param int $from Product/variation holding WooCommerce Subscriptions meta.
	 * @param int $to   Product/variation receiving WPS meta.
	 * @return void
	 */
	private static function copy_product_meta( $from, $to ) {
		$period   = get_post_meta( $from, '_subscription_period', true );
		$period   = in_array( $period, array( 'day', 'week', 'month', 'year' ), true ) ? $period : 'month';
		$interval = max( 1, (int) get_post_meta( $from, '_subscription_period_interval', true ) );
		$length   = (int) get_post_meta( $from, '_subscription_length', true );
		$trial    = (int) get_post_meta( $from, '_subscription_trial_length', true );
		$fee      = get_post_meta( $from, '_subscription_sign_up_fee', true );

		update_post_meta( $to, '_wps_sfw_product', 'yes' );
		update_post_meta( $to, 'wps_sfw_subscription_number', $interval );
		update_post_meta( $to, 'wps_sfw_subscription_interval', $period );

		if ( $length > 0 ) {
			update_post_meta( $to, 'wps_sfw_subscription_expiry_number', $length );
			update_post_meta( $to, 'wps_sfw_subscription_expiry_interval', $period );
		}

		if ( $trial > 0 ) {
			$trial_period = get_post_meta( $from, '_subscription_trial_period', true );
			update_post_meta( $to, 'wps_sfw_subscription_free_trial_number', $trial );
			update_post_meta( $to, 'wps_sfw_subscription_free_trial_interval', in_array( $trial_period, array( 'day', 'week', 'month', 'year' ), true ) ? $trial_period : $period );
		}

		if ( '' !== (string) $fee && (float) $fee > 0 ) {
			update_post_meta( $to, 'wps_sfw_subscription_initial_signup_price', $fee );
		}
	}

	/**
	 * Run one migration batch: products first, then subscriptions.
	 *
	 * @param int   $limit            Subscriptions per batch.
	 * @param bool  $convert_products Whether to convert products.
	 * @param array $exclude          Source IDs that already failed in this run.
	 * @return array
	 */
	public static function run_batch( $limit = self::DEFAULT_BATCH, $convert_products = true, $exclude = array() ) {
		$result = array(
			'products' => 0,
			'imported' => array(),
			'failed'   => array(),
		);

		if ( $convert_products ) {
			foreach ( self::get_source_product_ids() as $product_id ) {
				if ( self::convert_product( $product_id ) ) {
					++$result['products'];
				}
			}
		}

		foreach ( array_slice( self::get_pending_ids( $exclude ), 0, max( 1, (int) $limit ) ) as $source_id ) {
			$imported = self::import_subscription( $source_id );
			if ( is_wp_error( $imported ) ) {
				$result['failed'][ $source_id ] = $imported->get_error_message();
			} else {
				$result['imported'][ $source_id ] = $imported;
			}
		}

		$result['remaining'] = count( self::get_pending_ids( array_merge( $exclude, array_keys( $result['failed'] ) ) ) );

		return $result;
	}

	/**
	 * AJAX: run one batch.
	 *
	 * @return void
	 */
	public function ajax_batch() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to run the migration.', 'subscriptions-for-woocommerce' ) ), 403 );
		}

		$convert = ! empty( $_POST['convert_products'] ) && 'false' !== $_POST['convert_products'];
		$exclude = isset( $_POST['exclude'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['exclude'] ) ) : array();

		wp_send_json_success( self::run_batch( self::DEFAULT_BATCH, $convert, $exclude ) );
	}

	/**
	 * Import subscriptions from WooCommerce Subscriptions.
	 *
	 * ## OPTIONS
	 *
	 * [--batch=<number>]
	 * : Subscriptions per batch. Default 50.
	 *
	 * [--skip-products]
	 * : Do not convert WooCommerce Subscriptions products.
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 * @return void
	 */
	public function cli_migrate( $args, $assoc_args ) {
		$batch   = isset( $assoc_args['batch'] ) ? max( 1, (int) $assoc_args['batch'] ) : 50;
		$convert = empty( $assoc_args['skip-products'] );
		$failed  = array();
		$done    = 0;
		$prods   = 0;

		do {
			$result  = self::run_batch( $batch, $convert, array_keys( $failed ) );
			$convert = false;
			$prods  += $result['products'];
			$done   += count( $result['imported'] );
			$failed += $result['failed'];
		} while ( $result['remaining'] > 0 && ( $result['imported'] || $result['failed'] ) );

		foreach ( $failed as $id => $message ) {
			WP_CLI::warning( sprintf( '#%d: %s', $id, $message ) );
		}

		WP_CLI::success( sprintf( 'Imported %d subscriptions, converted %d products, %d failed.', $done, $prods, count( $failed ) ) );
	}

	/**
	 * Add the migration tab when there is something to migrate.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public function add_tab( $tabs ) {
		if ( ! self::count_source_by_status() && ! self::get_migrated_map() ) {
			return $tabs;
		}

		$tabs[ self::TAB_KEY ] = array(
			'title'     => esc_html__( 'Migrate from WooCommerce Subscriptions', 'subscriptions-for-woocommerce' ),
			'name'      => self::TAB_KEY,
			'file_path' => SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_PATH,
		);

		return $tabs;
	}

	/**
	 * Enqueue the migration screen script.
	 *
	 * @return void
	 */
	public function enqueue_admin_assets() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['sfw_tab'] ) || self::TAB_KEY !== sanitize_key( wp_unslash( $_GET['sfw_tab'] ) ) ) {
			return;
		}

		wp_enqueue_script( 'wps-sfw-wcs-migration', SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'admin/js/wps-sfw-wcs-migration.js', array( 'jquery' ), SUBSCRIPTIONS_FOR_WOOCOMMERCE_VERSION, true );
		wp_localize_script(
			'wps-sfw-wcs-migration',
			'wpsSfwWcsMigration',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => self::AJAX_ACTION,
				'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
				'i18n'    => array(
					/* translators: 1: imported count, 2: remaining count */
					'progress' => __( 'Imported %1$d so far, %2$d left…', 'subscriptions-for-woocommerce' ),
					/* translators: 1: imported count, 2: products count, 3: failed count */
					'done'     => __( 'Migration finished: %1$d subscriptions imported, %2$d products converted, %3$d need attention.', 'subscriptions-for-woocommerce' ),
					'error'    => __( 'The migration stopped because of an error. You can run it again; already imported subscriptions are skipped.', 'subscriptions-for-woocommerce' ),
				),
			)
		);
	}
}
