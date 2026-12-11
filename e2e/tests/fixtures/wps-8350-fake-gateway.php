<?php
/**
 * Plugin Name: WPS e2e fake eWAY gateway (WPS-8350 test, removed after the run)
 *
 * Registers a bare gateway with the `eway` ID so the Pro-only gateway prompt
 * can be tested without installing a real eWAY plugin.
 *
 * @package Subscriptions_For_Woocommerce
 */

add_filter(
	'woocommerce_payment_gateways',
	function ( $gateways ) {
		if ( ! class_exists( 'WPS_E2E_Eway_Gateway' ) && class_exists( 'WC_Payment_Gateway' ) ) {
			// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
			class WPS_E2E_Eway_Gateway extends WC_Payment_Gateway {
				public function __construct() {
					$this->id           = 'eway';
					$this->method_title = 'eWAY (e2e)';
					$this->title        = 'eWAY (e2e)';
					$this->has_fields   = false;
					$this->init_form_fields();
					$this->init_settings();
					$this->enabled = $this->get_option( 'enabled', 'no' );
					add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
				}

				public function init_form_fields() {
					$this->form_fields = array(
						'enabled' => array(
							'title'   => 'Enable',
							'type'    => 'checkbox',
							'label'   => 'Enable eWAY (e2e)',
							'default' => 'no',
						),
					);
				}
			}
		}
		$gateways[] = 'WPS_E2E_Eway_Gateway';
		return $gateways;
	}
);
