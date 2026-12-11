<?php
/**
 * Compatibility matrix shown on the System Status tab.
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
 * Builds the compatibility matrix.
 */
class WPS_SFW_Compatibility {

	const STATUS_OK      = 'ok';
	const STATUS_WARNING = 'warning';
	const STATUS_ERROR   = 'error';

	/**
	 * Required / tested versions from the plugin header.
	 *
	 * @return array
	 */
	public static function plugin_requirements() {
		$headers = get_file_data(
			SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_PATH . 'subscriptions-for-woocommerce.php',
			array(
				'wp_requires'  => 'Requires at least',
				'wp_tested'    => 'Tested up to',
				'wc_requires'  => 'WC requires at least',
				'wc_tested'    => 'WC tested up to',
				'php_requires' => 'Requires PHP',
			),
			'plugin'
		);

		if ( '' === $headers['php_requires'] ) {
			$headers['php_requires'] = '7.4';
		}

		return $headers;
	}

	/**
	 * Status of a version against required / tested versions.
	 *
	 * @param string $current  Current version.
	 * @param string $requires Minimum version.
	 * @param string $tested   Highest tested version ('' when unknown).
	 * @return string
	 */
	public static function version_status( $current, $requires, $tested = '' ) {
		if ( '' !== $requires && version_compare( $current, $requires, '<' ) ) {
			return self::STATUS_ERROR;
		}

		// Compare on major.minor so patch releases of a tested version count as tested.
		if ( '' !== $tested && version_compare( self::major_minor( $current ), self::major_minor( $tested ), '>' ) ) {
			return self::STATUS_WARNING;
		}

		return self::STATUS_OK;
	}

	/**
	 * First two parts of a version.
	 *
	 * @param string $version Version.
	 * @return string
	 */
	private static function major_minor( $version ) {
		$parts = explode( '.', (string) $version );
		return implode( '.', array_slice( array_pad( $parts, 2, '0' ), 0, 2 ) );
	}

	/**
	 * Matrix rows: label, current value, expected value, status, note.
	 *
	 * @return array
	 */
	public static function get_matrix() {
		global $wp_version;

		$req  = self::plugin_requirements();
		$rows = array();

		$rows['wordpress'] = array(
			'label'    => __( 'WordPress', 'subscriptions-for-woocommerce' ),
			'current'  => $wp_version,
			/* translators: 1: minimum version, 2: tested version */
			'expected' => sprintf( __( '%1$s – %2$s', 'subscriptions-for-woocommerce' ), $req['wp_requires'], $req['wp_tested'] ),
			'status'   => self::version_status( $wp_version, $req['wp_requires'], $req['wp_tested'] ),
		);

		$wc_version     = defined( 'WC_VERSION' ) ? WC_VERSION : '0';
		$rows['woocommerce'] = array(
			'label'    => __( 'WooCommerce', 'subscriptions-for-woocommerce' ),
			'current'  => $wc_version,
			/* translators: 1: minimum version, 2: tested version */
			'expected' => sprintf( __( '%1$s – %2$s', 'subscriptions-for-woocommerce' ), $req['wc_requires'], $req['wc_tested'] ),
			'status'   => self::version_status( $wc_version, $req['wc_requires'], $req['wc_tested'] ),
		);

		$rows['php'] = array(
			'label'    => __( 'PHP', 'subscriptions-for-woocommerce' ),
			'current'  => PHP_VERSION,
			/* translators: %s: minimum PHP version */
			'expected' => sprintf( __( '%s or newer', 'subscriptions-for-woocommerce' ), $req['php_requires'] ),
			'status'   => self::version_status( PHP_VERSION, $req['php_requires'] ),
		);

		$hpos = class_exists( OrderUtil::class ) && OrderUtil::custom_orders_table_usage_is_enabled();
		$sync = 'yes' === get_option( 'woocommerce_custom_orders_table_data_sync_enabled', 'no' );
		$rows['hpos'] = array(
			'label'    => __( 'Order storage', 'subscriptions-for-woocommerce' ),
			'current'  => $hpos
				? ( $sync ? __( 'High-performance order storage (HPOS), compatibility mode on', 'subscriptions-for-woocommerce' ) : __( 'High-performance order storage (HPOS)', 'subscriptions-for-woocommerce' ) )
				: ( $sync ? __( 'WordPress posts storage, compatibility mode on', 'subscriptions-for-woocommerce' ) : __( 'WordPress posts storage', 'subscriptions-for-woocommerce' ) ),
			'expected' => __( 'HPOS and posts storage, with or without compatibility mode', 'subscriptions-for-woocommerce' ),
			'status'   => self::STATUS_OK,
		);

		$checkout_page = function_exists( 'wc_get_page_id' ) ? wc_get_page_id( 'checkout' ) : 0;
		$blocks        = $checkout_page > 0 && has_block( 'woocommerce/checkout', $checkout_page );
		$rows['checkout'] = array(
			'label'    => __( 'Checkout', 'subscriptions-for-woocommerce' ),
			'current'  => $blocks ? __( 'Checkout block', 'subscriptions-for-woocommerce' ) : __( 'Classic checkout (shortcode)', 'subscriptions-for-woocommerce' ),
			'expected' => __( 'Checkout block and classic checkout', 'subscriptions-for-woocommerce' ),
			'status'   => self::STATUS_OK,
		);

		$declared = self::declared_features();
		$missing  = array_diff( array( 'custom_order_tables', 'cart_checkout_blocks' ), $declared['compatible'] );
		$rows['features'] = array(
			'label'    => __( 'Declared WooCommerce features', 'subscriptions-for-woocommerce' ),
			'current'  => $declared['compatible'] ? implode( ', ', $declared['compatible'] ) : __( 'None', 'subscriptions-for-woocommerce' ),
			'expected' => 'custom_order_tables, cart_checkout_blocks',
			'status'   => $missing ? self::STATUS_ERROR : self::STATUS_OK,
		);

		if ( defined( 'WOOCOMMERCE_SUBSCRIPTIONS_PRO_VERSION' ) ) {
			$rows['pro'] = array(
				'label'    => __( 'Subscriptions for WooCommerce Pro', 'subscriptions-for-woocommerce' ),
				'current'  => WOOCOMMERCE_SUBSCRIPTIONS_PRO_VERSION,
				'expected' => __( 'Active', 'subscriptions-for-woocommerce' ),
				'status'   => self::STATUS_OK,
			);
		}

		/**
		 * Filter the compatibility matrix rows.
		 *
		 * @since 3.0.0
		 * @param array $rows Rows keyed by check.
		 */
		return (array) apply_filters( 'wps_sfw_compatibility_matrix', $rows );
	}

	/**
	 * WooCommerce features this plugin declares itself compatible / incompatible with.
	 *
	 * @return array { compatible: string[], incompatible: string[] }
	 */
	public static function declared_features() {
		$result = array(
			'compatible'   => array(),
			'incompatible' => array(),
		);

		if ( ! function_exists( 'wc_get_container' ) || ! class_exists( '\Automattic\WooCommerce\Internal\Features\FeaturesController' ) ) {
			return $result;
		}

		$controller = wc_get_container()->get( \Automattic\WooCommerce\Internal\Features\FeaturesController::class );
		if ( ! method_exists( $controller, 'get_compatible_features_for_plugin' ) ) {
			return $result;
		}

		$features = $controller->get_compatible_features_for_plugin( plugin_basename( SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_PATH . 'subscriptions-for-woocommerce.php' ) );

		foreach ( array( 'compatible', 'incompatible' ) as $key ) {
			if ( ! empty( $features[ $key ] ) ) {
				$result[ $key ] = array_values( (array) $features[ $key ] );
				sort( $result[ $key ] );
			}
		}

		return $result;
	}
}
