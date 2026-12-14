<?php
/**
 * Multiple quantities of a subscription product (moved from Pro).
 *
 * The quantity filter lives in the public class (wps_sfw_hide_quantity_fields_for_subscription);
 * this class only adds the General setting. The setting uses Pro's option key
 * (`wsp_allow_multiple_quantity_subscription`) and is hidden while an older Pro
 * still shows its own copy. "Multiple subscriptions per cart" stays in Pro.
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
 * Multiple quantity setting.
 */
class WPS_SFW_Multiple_Quantity {

	const OPTION = 'wsp_allow_multiple_quantity_subscription';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_filter( 'wps_sfw_general_settings_array', array( $this, 'add_settings_field' ), 97 );
	}

	/**
	 * Whether an older Pro still handles the setting (it hooks its own quantity filter).
	 *
	 * @return bool
	 */
	public static function older_pro_handles() {
		global $wp_filter;
		if ( empty( $wp_filter['wps_sfw_show_quantity_fields_for_susbcriptions'] ) ) {
			return false;
		}
		foreach ( $wp_filter['wps_sfw_show_quantity_fields_for_susbcriptions']->callbacks as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( is_array( $callback['function'] ) && 'wps_wsp_show_quantity_fields_for_susbcriptions' === $callback['function'][1] ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * General setting.
	 *
	 * @param array $settings General settings.
	 * @return array
	 */
	public function add_settings_field( $settings ) {
		if ( self::older_pro_handles() ) {
			return $settings;
		}
		$field = array(
			'title'       => __( 'Allow Multiple Quantities', 'subscriptions-for-woocommerce' ),
			'type'        => 'checkbox',
			'description' => __( 'Let customers buy more than one of a subscription product.', 'subscriptions-for-woocommerce' ),
			'subtitle'    => __( 'The quantity is kept for every renewal. Adding different subscription products to one cart is a Pro feature.', 'subscriptions-for-woocommerce' ),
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
