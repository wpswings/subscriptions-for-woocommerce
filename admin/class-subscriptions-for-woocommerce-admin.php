<?php
/**
 * The admin-specific functionality of the plugin.
 *
 * @link       https://wpswings.com/
 * @since      1.0.0
 *
 * @package    Subscriptions_For_Woocommerce
 * @subpackage Subscriptions_For_Woocommerce/admin
 */

/**
 * The admin-specific functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the admin-specific stylesheet and JavaScript.
 *
 * @package    Subscriptions_For_Woocommerce
 * @subpackage Subscriptions_For_Woocommerce/admin
 * @author     WP Swings <webmaster@wpswings.com>
 */
class Subscriptions_For_Woocommerce_Admin {

	/**
	 * The ID of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $plugin_name    The ID of this plugin.
	 */
	private $plugin_name;

	/**
	 * The version of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $version    The current version of this plugin.
	 */
	private $version;

	/**
	 * Get a stable asset version for cache-busting.
	 *
	 * Uses file modification time when possible, otherwise falls back to the plugin version.
	 *
	 * @param string $relative_path Path relative to plugin root.
	 * @return string
	 */
	private function wps_sfw_asset_version( $relative_path ) {
		$relative_path = ltrim( (string) $relative_path, '/' );
		$path          = SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_PATH . $relative_path;

		if ( $relative_path && file_exists( $path ) ) {
			$mtime = filemtime( $path );
			if ( false !== $mtime ) {
				return (string) $mtime;
			}
		}

		return (string) $this->version;
	}

	/**
	 * Return a saved option when present, otherwise fall back to a setup default.
	 *
	 * @param string $option_name Option name.
	 * @param mixed  $default     Default value.
	 * @return mixed
	 */
	private function wps_sfw_get_multistep_default_option( $option_name, $default ) {
		$value = function_exists( 'wps_sfw_get_option_with_legacy_fallback' ) ? wps_sfw_get_option_with_legacy_fallback( $option_name, null ) : get_option( $option_name, null );

		if ( null === $value || '' === $value ) {
			return $default;
		}

		return $value;
	}

	/**
	 * Get the wizard-created subscription product data when available.
	 *
	 * @return array
	 */
	private function wps_sfw_get_multistep_product_defaults() {
		$defaults   = array(
			'ProductName'             => 'Subscription',
			'ProductDescription'      => 'This is Subscription',
			'ProductShortDescription' => 'This is Subscription Product',
			'ProductPrice'            => '10',
			'SubscriptionNumber'      => '1',
			'SubscriptionInterval'    => 'day',
		);
		$product_id = absint( get_option( 'wps_sfw_multistep_product_id', 0 ) );

		if ( ! $product_id || 'product' !== get_post_type( $product_id ) ) {
			return $defaults;
		}

		$product = wc_get_product( $product_id );
		$post    = get_post( $product_id );

		if ( ! $product || ! $post ) {
			return $defaults;
		}

		$defaults['ProductName']             = $post->post_title ? $post->post_title : $defaults['ProductName'];
		$defaults['ProductDescription']      = $post->post_content ? $post->post_content : $defaults['ProductDescription'];
		$defaults['ProductShortDescription'] = $post->post_excerpt ? $post->post_excerpt : $defaults['ProductShortDescription'];
		$defaults['ProductPrice']            = '' !== (string) $product->get_regular_price() ? (string) $product->get_regular_price() : $defaults['ProductPrice'];
		$defaults['SubscriptionNumber']      = (string) ( wps_sfw_get_meta_data( $product_id, 'wps_sfw_subscription_number', true ) ? wps_sfw_get_meta_data( $product_id, 'wps_sfw_subscription_number', true ) : $defaults['SubscriptionNumber'] );
		$defaults['SubscriptionInterval']    = (string) ( wps_sfw_get_meta_data( $product_id, 'wps_sfw_subscription_interval', true ) ? wps_sfw_get_meta_data( $product_id, 'wps_sfw_subscription_interval', true ) : $defaults['SubscriptionInterval'] );

		return $defaults;
	}

	/**
	 * Check whether plugin-specific admin assets should be loaded on this screen.
	 *
	 * @param WP_Screen|null $screen Current screen.
	 * @return bool
	 */
	private function wps_sfw_should_load_assets( $screen ) {
		$wps_sfw_screen_ids = function_exists( 'wps_sfw_get_page_screen' ) ? wps_sfw_get_page_screen() : array();
		$screen_id          = ( $screen && isset( $screen->id ) ) ? $screen->id : '';

		if ( $screen_id && in_array( $screen_id, $wps_sfw_screen_ids, true ) ) {
			return true;
		}

		return (bool) ( $screen_id && in_array( $screen_id, array( 'wp-swings_page_home', 'woocommerce_page_wc-settings', 'wps_subscriptions' ), true ) );
	}

	/**
	 * Check whether the banner notice JS is needed on this screen.
	 *
	 * @param WP_Screen|null $screen Current screen.
	 * @return bool
	 */
	private function wps_sfw_should_load_notice_script( $screen ) {
		global $pagenow;
		if ( 'plugins.php' === $pagenow ) {
			return true;
		}

		return $this->wps_sfw_should_load_assets( $screen );
	}

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 * @param      string $plugin_name       The name of this plugin.
	 * @param      string $version    The version of this plugin.
	 */
	public function __construct( $plugin_name, $version ) {

		$this->plugin_name = $plugin_name;
		$this->version     = $version;
	}

	/**
	 * Register the stylesheets for the admin area.
	 *
	 * @since    1.0.0
	 * @param    string $hook      The plugin page slug.
	 */
	public function wps_sfw_admin_enqueue_styles( $hook ) {

		$wps_sfw_screen_ids = wps_sfw_get_page_screen();
		$screen             = get_current_screen();
		if ( isset( $screen->id ) ) {
			$pagescreen = $screen->id;
		}

		if ( isset( $screen->id ) && ( in_array( $screen->id, $wps_sfw_screen_ids ) || ( 'wp-swings_page_home' == $screen->id ) ) ) {
			// Multistep form css.
			if ( ! wps_sfw_check_multistep() ) {
				wp_enqueue_style( 'wps-sfw-meterial-icons-css', SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'package/lib/material-design/icon.css', array(), $this->wps_sfw_asset_version( 'package/lib/material-design/icon.css' ), 'all' );

				$style_url = SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'build/style-index.css';
				wp_enqueue_style(
					'wps-sfw-admin-react-styles',
					$style_url,
					array(),
					$this->wps_sfw_asset_version( 'build/style-index.css' ),
					false
				);

				wp_enqueue_style( $this->plugin_name . '-admin-global', SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'admin/css/subscriptions-for-woocommerce-admin-global.css', array( 'wps-sfw-meterial-icons-css' ), $this->wps_sfw_asset_version( 'admin/css/subscriptions-for-woocommerce-admin-global.css' ), 'all' );
				wp_enqueue_style( $this->plugin_name, SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'admin/css/subscriptions-for-woocommerce-admin.css', array(), $this->wps_sfw_asset_version( 'admin/css/subscriptions-for-woocommerce-admin.css' ), 'all' );
				return;
			}
			wp_enqueue_style( 'wps-sfw-select2-css', SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'package/lib/select-2/subscriptions-for-woocommerce-select2.css', array(), $this->wps_sfw_asset_version( 'package/lib/select-2/subscriptions-for-woocommerce-select2.css' ), 'all' );

			wp_enqueue_style( 'wps-sfw-meterial-css', SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'package/lib/material-design/material-components-web.min.css', array(), $this->wps_sfw_asset_version( 'package/lib/material-design/material-components-web.min.css' ), 'all' );
			wp_enqueue_style( 'wps-sfw-meterial-css2', SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'package/lib/material-design/material-components-v5.0-web.min.css', array(), $this->wps_sfw_asset_version( 'package/lib/material-design/material-components-v5.0-web.min.css' ), 'all' );
			wp_enqueue_style( 'wps-sfw-meterial-lite', SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'package/lib/material-design/material-lite.min.css', array(), $this->wps_sfw_asset_version( 'package/lib/material-design/material-lite.min.css' ), 'all' );

			wp_enqueue_style( 'wps-sfw-meterial-icons-css', SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'package/lib/material-design/icon.css', array(), $this->wps_sfw_asset_version( 'package/lib/material-design/icon.css' ), 'all' );

			wp_enqueue_style( $this->plugin_name . '-admin-global', SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'admin/css/subscriptions-for-woocommerce-admin-global.css', array( 'wps-sfw-meterial-icons-css' ), $this->wps_sfw_asset_version( 'admin/css/subscriptions-for-woocommerce-admin-global.css' ), 'all' );

			wp_enqueue_style( $this->plugin_name, SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'admin/css/subscriptions-for-woocommerce-admin.css', array(), $this->wps_sfw_asset_version( 'admin/css/subscriptions-for-woocommerce-admin.css' ), 'all' );
		}

		if ( ( isset( $pagescreen ) && 'plugins' === $pagescreen ) ) {

			wp_enqueue_style( $this->plugin_name, SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'admin/css/subscriptions-for-woocommerce-admin.css', array(), $this->wps_sfw_asset_version( 'admin/css/subscriptions-for-woocommerce-admin.css' ), 'all' );
		}

		if ( isset( $screen->id ) && ( 'product' == $screen->id || 'wp-swings_page_home' == $screen->id ) ) {
			wp_enqueue_style( 'subscription-for-woocommerce-product-edit', SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'admin/css/subscription-for-woocommerce-product-edit.css', array(), $this->wps_sfw_asset_version( 'admin/css/subscription-for-woocommerce-product-edit.css' ), 'all' );

		}
	}

	/**
	 * Register the JavaScript for the admin area.
	 *
	 * @since    1.0.0
	 * @param    string $hook      The plugin page slug.
	 */
	public function wps_sfw_admin_enqueue_scripts( $hook ) {

		$wps_sfw_screen_ids = wps_sfw_get_page_screen();
		$screen             = get_current_screen();

		$recurring_payment_icon = SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'admin/images/recurring-payment.svg';
		$is_pro                 = apply_filters( 'wsp_sfw_check_pro_plugin', false );

		if ( $this->wps_sfw_should_load_notice_script( $screen ) ) {
			$wps_sfw_branner_notice = array(
				'ajaxurl'          => admin_url( 'admin-ajax.php' ),
				'wps_sfw_nonce'    => wp_create_nonce( 'wps-sfw-verify-notice-nonce' ),
				'check_pro_active' => esc_html( $is_pro ),
			);
			wp_register_script( $this->plugin_name . 'admin-notice', SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'admin/js/wps-sfw-subscription-card-notices.js', array( 'jquery' ), $this->wps_sfw_asset_version( 'admin/js/wps-sfw-subscription-card-notices.js' ), true );
			if ( function_exists( 'wp_script_add_data' ) ) {
				wp_script_add_data( $this->plugin_name . 'admin-notice', 'strategy', 'defer' );
			}

			wp_localize_script( $this->plugin_name . 'admin-notice', 'wps_sfw_branner_notice', $wps_sfw_branner_notice );
			wp_enqueue_script( $this->plugin_name . 'admin-notice' );
		}

		if ( isset( $screen->id ) && ( in_array( $screen->id, $wps_sfw_screen_ids ) || 'wp-swings_page_home' == $screen->id || 'woocommerce_page_wc-settings' == $screen->id || 'wps_subscriptions' == $screen->id ) ) {

			if ( ! wps_sfw_check_multistep() ) {

				// Js for the multistep from.
				$script_asset_path = SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_PATH . 'build/index-asset.php';
				$script_asset      = file_exists( $script_asset_path )
				? require $script_asset_path
				: array(
					'dependencies' => array(
						'wp-hooks',
						'wp-element',
						'wp-i18n',
						'wc-components',
					),
					'version'      => 'c18eb6767e641a7522507a86d9c71475',
				);
				$script_url        = SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'build/index.js';
				wp_register_script(
					'wps-sfw-react-app-block',
					$script_url,
					$script_asset['dependencies'],
					$script_asset['version'],
					true
				);
				wp_enqueue_script( 'wps-sfw-react-app-block' );
				wp_localize_script(
					'wps-sfw-react-app-block',
					'frontend_ajax_object',
					array(
						'ajaxurl'                       => admin_url( 'admin-ajax.php' ),
						'wps_sfw_react_nonce'           => wp_create_nonce( 'ajax-nonce' ),
						'redirect_url'                  => admin_url( 'admin.php?page=subscriptions_for_woocommerce_menu' ),
						'disable_track_url'             => admin_url( 'admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=subscriptions-for-woocommerce-developer' ),
						'supported_gateway'             => wps_sfw_get_subscription_supported_payment_method(),
						'wps_build_in_paypal_setup_url' => admin_url( 'admin.php?page=wc-settings&tab=checkout&section=wps_paypal' ),
						'multistep_defaults'            => array(
							'EnablePlugin'            => wps_sfw_check_plugin_enable(),
							'AddToCartText'           => $this->wps_sfw_get_multistep_default_option( 'wps_sfw_add_to_cart_text', 'Add to cart subscription' ),
							'PlaceOrderText'          => $this->wps_sfw_get_multistep_default_option( 'wps_sfw_place_order_button_text', 'Place order subscription' ),
							'ProductName'             => $this->wps_sfw_get_multistep_product_defaults()['ProductName'],
							'ProductDescription'      => $this->wps_sfw_get_multistep_product_defaults()['ProductDescription'],
							'ProductShortDescription' => $this->wps_sfw_get_multistep_product_defaults()['ProductShortDescription'],
							'ProductPrice'            => $this->wps_sfw_get_multistep_product_defaults()['ProductPrice'],
							'SubscriptionNumber'      => $this->wps_sfw_get_multistep_product_defaults()['SubscriptionNumber'],
							'SubscriptionInterval'    => $this->wps_sfw_get_multistep_product_defaults()['SubscriptionInterval'],
							'consetCheck'             => 'yes',
							'EnableWpsPaypal'         => 'yes' === ( get_option( 'woocommerce_wps_paypal_settings', array() )['enabled'] ?? 'no' ),
							'EnableWpsPaypalTestmode' => 'yes' === ( get_option( 'woocommerce_wps_paypal_settings', array() )['testmode'] ?? 'no' ),
							'WpsPaypalClientId'       => get_option( 'woocommerce_wps_paypal_settings', array() )['client_id'] ?? '',
							'WpsPaypalClientSecret'   => get_option( 'woocommerce_wps_paypal_settings', array() )['client_secret'] ?? '',
						) + ( class_exists( 'WPS_SFW_Setup_Wizard' ) ? WPS_SFW_Setup_Wizard::defaults() : array() ),
						'key_settings_available'        => class_exists( 'WPS_SFW_Setup_Wizard' ) ? WPS_SFW_Setup_Wizard::available() : array(),
					)
				);
				return;
			}
			wp_enqueue_script( 'wps-sfw-select2', SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'package/lib/select-2/subscriptions-for-woocommerce-select2.js', array( 'jquery' ), $this->wps_sfw_asset_version( 'package/lib/select-2/subscriptions-for-woocommerce-select2.js' ), true );

			wp_enqueue_script( 'wps-sfw-metarial-js', SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'package/lib/material-design/material-components-web.min.js', array(), $this->wps_sfw_asset_version( 'package/lib/material-design/material-components-web.min.js' ), true );
			wp_enqueue_script( 'wps-sfw-metarial-js2', SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'package/lib/material-design/material-components-v5.0-web.min.js', array(), $this->wps_sfw_asset_version( 'package/lib/material-design/material-components-v5.0-web.min.js' ), true );
			wp_enqueue_script( 'wps-sfw-metarial-lite', SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'package/lib/material-design/material-lite.min.js', array(), $this->wps_sfw_asset_version( 'package/lib/material-design/material-lite.min.js' ), true );

			wp_register_script( $this->plugin_name . 'admin-js', SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'admin/js/subscriptions-for-woocommerce-admin.js', array( 'jquery', 'wps-sfw-select2', 'wps-sfw-metarial-js', 'wps-sfw-metarial-js2', 'wps-sfw-metarial-lite' ), $this->wps_sfw_asset_version( 'admin/js/subscriptions-for-woocommerce-admin.js' ), true );
			if ( function_exists( 'wp_script_add_data' ) ) {
				wp_script_add_data( $this->plugin_name . 'admin-js', 'strategy', 'defer' );
			}

			wp_localize_script(
				$this->plugin_name . 'admin-js',
				'sfw_admin_param',
				array(
					'ajaxurl'                      => admin_url( 'admin-ajax.php' ),
					'reloadurl'                    => admin_url( 'admin.php?page=subscriptions_for_woocommerce_menu' ),
					'sfw_gen_tab_enable'           => get_option( 'sfw_radio_switch_demo' ),
					'sfw_auth_nonce'               => wp_create_nonce( 'wps_sfw_admin_nonce' ),
					'talk_to_expert_action'        => Subscriptions_For_Woocommerce_Talk_To_Expert_Form::AJAX_ACTION,
					'talk_to_expert_nonce'         => wp_create_nonce( Subscriptions_For_Woocommerce_Talk_To_Expert_Form::NONCE_ACTION ),
					'talk_to_expert_success_delay' => 2600,
					'talk_to_expert_error'         => esc_html__( 'Unable to submit the request right now. Please try again.', 'subscriptions-for-woocommerce' ),
					'empty_fields'                 => esc_html__( 'Make Sure, You have filled the Client ID and Client secret keys', 'subscriptions-for-woocommerce' ),
					'recurring_payment_icon'       => $recurring_payment_icon,
					'Supported_recurring_payment'  => esc_html__( 'Supported Recurring Payment', 'subscriptions-for-woocommerce' ),
					'is_pro'                       => $is_pro,
				)
			);

			wp_enqueue_script( $this->plugin_name . 'admin-js' );
		}

		if ( ( isset( $screen->id ) && 'product' == $screen->id ) || 'wps_subscriptions' == $screen->id ) {
			wp_register_script( 'wps-sfw-admin-single-product-js', SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'admin/js/subscriptions-for-woocommerce-product-edit.js', array( 'jquery' ), $this->wps_sfw_asset_version( 'admin/js/subscriptions-for-woocommerce-product-edit.js' ), true );
			if ( function_exists( 'wp_script_add_data' ) ) {
				wp_script_add_data( 'wps-sfw-admin-single-product-js', 'strategy', 'defer' );
			}
			wp_enqueue_script( 'wps-sfw-admin-single-product-js' );

			$wps_sfw_data = array(
				'ajaxurl'                  => admin_url( 'admin-ajax.php' ),
				'reloadurl'                => admin_url( 'admin.php?page=subscriptions_for_woocommerce_menu' ),
				'day'                      => __( 'Days', 'subscriptions-for-woocommerce' ),
				'week'                     => __( 'Weeks', 'subscriptions-for-woocommerce' ),
				'month'                    => __( 'Months', 'subscriptions-for-woocommerce' ),
				'year'                     => __( 'Years', 'subscriptions-for-woocommerce' ),
				'expiry_notice'            => __( 'Expiry Interval must be greater than subscription interval', 'subscriptions-for-woocommerce' ),
				'expiry_days_notice'       => __( 'Expiry Interval must not be greater than 90 Days', 'subscriptions-for-woocommerce' ),
				'expiry_week_notice'       => __( 'Expiry Interval must not be greater than 52 Weeks', 'subscriptions-for-woocommerce' ),
				'expiry_month_notice'      => __( 'Expiry Interval must not be greater than 24 Months', 'subscriptions-for-woocommerce' ),
				'expiry_year_notice'       => __( 'Expiry Interval must not be greater than 5 Years', 'subscriptions-for-woocommerce' ),
				'trial_days_notice'        => __( 'Trial period must not be greater than 90 Days', 'subscriptions-for-woocommerce' ),
				'trial_week_notice'        => __( 'Trial period must not be greater than 52 Weeks', 'subscriptions-for-woocommerce' ),
				'trial_month_notice'       => __( 'Trial period must not be greater than 24 Months', 'subscriptions-for-woocommerce' ),
				'trial_year_notice'        => __( 'Trial period must not be greater than 5 Years', 'subscriptions-for-woocommerce' ),
				'is_pro_active'            => apply_filters( 'wsp_sfw_check_pro_plugin', false ),
				'fist_subscription_box_id' => get_option( 'wps_sfw_first_subscription_box_id', false ),
			);
			wp_localize_script(
				'wps-sfw-admin-single-product-js',
				'sfw_product_param',
				$wps_sfw_data
			);
			wp_enqueue_script( 'jquery-ui-datepicker' );

		}
	}
	/**
	 * Adding settings menu for Subscriptions For Woocommerce.
	 *
	 * @since    1.0.0
	 */
	public function wps_sfw_options_page() {
		global $submenu;
		$is_home = false;
		if ( empty( $GLOBALS['admin_page_hooks']['wps-plugins'] ) ) {

			add_menu_page( 'WP Swings', 'WP Swings', 'manage_woocommerce', 'wps-plugins', array( $this, 'wps_plugins_listing_page' ), SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'admin/images/wpswings_logo.png', 15 );
			// Add menus.
			if ( wps_sfw_check_multistep() ) {
				add_submenu_page( 'wps-plugins', 'Home', 'Home', 'manage_woocommerce', 'home', array( $this, 'wps_sfw_welcome_callback_function' ) );
			}
			$sfw_menus = apply_filters( 'wps_add_plugins_menus_array', array() );
			if ( is_array( $sfw_menus ) && ! empty( $sfw_menus ) ) {
				foreach ( $sfw_menus as $sfw_key => $sfw_value ) {
					add_submenu_page( 'wps-plugins', $sfw_value['name'], $sfw_value['name'], 'manage_woocommerce', $sfw_value['menu_link'], array( $sfw_value['instance'], $sfw_value['function'] ) );
				}
				$is_home = false;
			}
		} elseif ( ! empty( $submenu['wps-plugins'] ) ) {
			foreach ( $submenu['wps-plugins'] as $key => $value ) {
				if ( 'Home' === $value[0] ) {
					$is_home = true;
				}
			}
			if ( ! $is_home ) {
				if ( wps_sfw_check_multistep() ) {
					add_submenu_page( 'wps-plugins', 'Home', 'Home', 'manage_woocommerce', 'home', array( $this, 'wps_sfw_welcome_callback_function' ), 1 );
				}
			}
		}
		add_submenu_page( 'woocommerce', __( 'Wps Subscriptions', 'subscriptions-for-woocommerce' ), __( 'Wps Subscriptions', 'subscriptions-for-woocommerce' ), 'manage_woocommerce', 'subscriptions-for-woocommerce', array( $this, 'wps_sfw_addsubmenu_woocommerce' ) );
	}

	/**
	 * This function is used to add submenu of subscription inside woocommerce.
	 *
	 * @since 1.2.0
	 * @return void
	 */
	public function wps_sfw_addsubmenu_woocommerce() {
		$permalink = admin_url( 'admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=subscriptions-for-woocommerce-subscriptions-table' );
		wp_safe_redirect( $permalink );
		exit;
	}

	/**
	 *
	 * Adding the default menu into the WordPress menu
	 *
	 * @name wpswings_callback_function
	 * @since 1.0.0
	 */
	public function wps_sfw_welcome_callback_function() {
		include SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_PATH . 'admin/partials/subscriptions-for-woocommerce-welcome.php';
	}

	/**
	 * Removing default submenu of parent menu in backend dashboard
	 *
	 * @since   1.0.0
	 */
	public function wps_sfw_remove_default_submenu() {
		global $submenu;
		if ( is_array( $submenu ) && array_key_exists( 'wps-plugins', $submenu ) ) {
			if ( isset( $submenu['wps-plugins'][0] ) ) {
				unset( $submenu['wps-plugins'][0] );
			}
		}
	}


	/**
	 * Subscriptions For Woocommerce wps_sfw_admin_submenu_page.
	 *
	 * @since 1.0.0
	 * @param array $menus Marketplace menus.
	 */
	public function wps_sfw_admin_submenu_page( $menus = array() ) {
		$menus[] = array(
			'name'      => __( 'Subscriptions For WooCommerce', 'subscriptions-for-woocommerce' ),
			'slug'      => 'subscriptions_for_woocommerce_menu',
			'menu_link' => 'subscriptions_for_woocommerce_menu',
			'instance'  => $this,
			'function'  => 'wps_sfw_options_menu_html',
		);
		return $menus;
	}


	/**
	 * Subscriptions For Woocommerce wps_plugins_listing_page.
	 *
	 * @since 1.0.0
	 */
	public function wps_plugins_listing_page() {
		// Add menus.
		$active_marketplaces = apply_filters( 'wps_add_plugins_menus_array', array() );
		if ( is_array( $active_marketplaces ) && ! empty( $active_marketplaces ) ) {
			require SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_PATH . 'admin/partials/welcome.php';
		}
	}

	/**
	 * Subscriptions For Woocommerce admin menu page.
	 *
	 * @since    1.0.0
	 */
	public function wps_sfw_options_menu_html() {

		include_once SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_PATH . 'admin/partials/subscriptions-for-woocommerce-admin-dashboard.php';
	}


	/**
	 * Subscriptions For Woocommerce admin menu page.
	 *
	 * @since    1.0.0
	 * @param array $sfw_settings_general Settings fields.
	 */
	public function wps_sfw_admin_general_settings_page( $sfw_settings_general ) {

		$sfw_settings_general = array(
			array(
				'type'        => 'section',
				'id'          => 'wps_sfw_section_subscription_status',
				'eyebrow'     => __( 'Master Control', 'subscriptions-for-woocommerce' ),
				'title'       => __( 'Subscription Status', 'subscriptions-for-woocommerce' ),
				'description' => __( 'Turn the subscription engine on or off across your store.', 'subscriptions-for-woocommerce' ),
			),
			array(
				'title'                 => __( 'Enable/Disable Subscription', 'subscriptions-for-woocommerce' ),
				'type'                  => 'radio-switch',
				'description'           => __( 'Check this box to enable the subscription.', 'subscriptions-for-woocommerce' ),
				'subtitle'              => __( 'When enabled, customers can purchase subscription products and manage recurring orders.', 'subscriptions-for-woocommerce' ),
				'id'                    => 'wps_sfw_enable_plugin',
				'class'                 => 'sfw-checkbox-class',
				'value'                 => 'on',
				'checked'               => ( 'on' === get_option( 'wps_sfw_enable_plugin', '' ) ? 'on' : '' ),
				'toggle_label_active'   => __( 'Enabled', 'subscriptions-for-woocommerce' ),
				'toggle_label_inactive' => __( 'Disabled', 'subscriptions-for-woocommerce' ),
				'toggle_state_active'   => __( 'Subscription engine is active on your storefront.', 'subscriptions-for-woocommerce' ),
				'toggle_state_inactive' => __( 'All recurring orders are paused until you enable the plugin again.', 'subscriptions-for-woocommerce' ),
			),
			array(
				'type'        => 'section',
				'id'          => 'wps_sfw_section_storefront_labels',
				'eyebrow'     => __( 'Storefront Labels', 'subscriptions-for-woocommerce' ),
				'title'       => __( 'Button Text', 'subscriptions-for-woocommerce' ),
				'description' => __( 'Override the default WooCommerce copy shown on subscription product pages and checkout.', 'subscriptions-for-woocommerce' ),
			),
			array(
				'title'       => __( 'Add To Cart Text', 'subscriptions-for-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Use this option to change add to cart button text.', 'subscriptions-for-woocommerce' ),
				'subtitle'    => __( 'Shown on subscription product pages in place of the default WooCommerce button.', 'subscriptions-for-woocommerce' ),
				'id'          => 'wps_sfw_add_to_cart_text',
				'value'       => get_option( 'wps_sfw_add_to_cart_text', '' ),
				'class'       => 'sfw-text-class',
				'placeholder' => __( 'Add to cart button text', 'subscriptions-for-woocommerce' ),
			),
			array(
				'title'       => __( 'Place Order Text', 'subscriptions-for-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Use this option to change place order button text.', 'subscriptions-for-woocommerce' ),
				'subtitle'    => __( 'Shown on checkout when the cart contains a subscription item.', 'subscriptions-for-woocommerce' ),
				'id'          => 'wps_sfw_place_order_button_text',
				'value'       => get_option( 'wps_sfw_place_order_button_text', '' ),
				'class'       => 'sfw-text-class',
				'placeholder' => __( 'Place order button text', 'subscriptions-for-woocommerce' ),
			),
			array(
				'type'        => 'section',
				'id'          => 'wps_sfw_section_customer_controls',
				'eyebrow'     => __( 'Customer Controls', 'subscriptions-for-woocommerce' ),
				'title'       => __( 'Self-Service Permissions', 'subscriptions-for-woocommerce' ),
				'description' => __( 'Define what subscribers can do from My Account without contacting support.', 'subscriptions-for-woocommerce' ),
			),
			array(
				'title'         => __( 'Allow Customer To Cancel Subscription', 'subscriptions-for-woocommerce' ),
				'type'          => 'checkbox',
				'description'   => __( 'Enable this option to allow the customer to cancel the subscription.', 'subscriptions-for-woocommerce' ),
				'subtitle'      => __( 'When enabled, subscribers can cancel their own plan from My Account. Cancellation activity remains logged.', 'subscriptions-for-woocommerce' ),
				'control_label' => __( 'Enable this option to allow the customer to cancel the subscription.', 'subscriptions-for-woocommerce' ),
				'id'            => 'wps_sfw_cancel_subscription_for_customer',
				'checked'       => ( 'on' === get_option( 'wps_sfw_cancel_subscription_for_customer', '' ) ? 'on' : 'off' ),
				'value'         => 'on',
				'class'         => 'sfw-checkbox-class',
			),
			array(
				// Teaser only — this field is never read anywhere and is always
				// rendered disabled, regardless of Pro's active state. The real,
				// functional toggle lives in the Pro plugin's own Advance Settings
				// tab (option `wsp_enable_gift_subscription`). Including
				// `wps_pro_settings` in the class is what makes
				// wps_sfw_plug_generate_html() apply the "PRO" lock treatment and
				// the click-to-upgrade popup while Pro is inactive.
				'title'         => __( 'Enable Gifting Subscription', 'subscriptions-for-woocommerce' ),
				'type'          => 'checkbox',
				'description'   => __( 'Let a customer buy a subscription as a gift for another registered user.', 'subscriptions-for-woocommerce' ),
				'subtitle'      => __( 'Gift Subscription is a Pro feature: the recipient becomes the owner and can manage it themselves, while the gifter keeps visibility and pays renewals. Manage it from the Pro plugin\'s Advance Settings tab.', 'subscriptions-for-woocommerce' ),
				'control_label' => __( 'Let a customer buy a subscription as a gift for another registered user.', 'subscriptions-for-woocommerce' ),
				'id'            => 'wps_sfw_gift_subscription_teaser',
				'checked'       => 'off',
				'value'         => 'on',
				'attr'          => 'disabled',
				'class'         => 'sfw-checkbox-class wps_pro_settings',
			),
			array(
				'type'        => 'section',
				'id'          => 'wps_sfw_section_customer_dashboard',
				'eyebrow'     => __( 'Customer Dashboard', 'subscriptions-for-woocommerce' ),
				'title'       => __( 'Frontend Subscription Layout', 'subscriptions-for-woocommerce' ),
				'description' => __( 'Choose which customer-facing design should be used for the subscription list and subscription detail screens.', 'subscriptions-for-woocommerce' ),
			),
			array(
				'title'       => __( 'Subscription Dashboard Layout', 'subscriptions-for-woocommerce' ),
				'type'        => 'select',
				'description' => __( 'Select the customer-facing layout for the subscription dashboard.', 'subscriptions-for-woocommerce' ),
				'subtitle'    => __( 'Applies to both the `wps_subscriptions` list endpoint and the `show-subscription` detail endpoint in My Account.', 'subscriptions-for-woocommerce' ),
				'id'          => 'wps_sfw_frontend_subscription_layout',
				'value'       => get_option( 'wps_sfw_frontend_subscription_layout', 'default' ),
				'class'       => 'sfw-select-class',
				'options'     => array(
					'default' => __( 'Default Layout', 'subscriptions-for-woocommerce' ),
					'aurora'  => __( 'Aurora Cards Layout', 'subscriptions-for-woocommerce' ),
				),
			),
			array(
				'type'        => 'section',
				'id'          => 'wps_sfw_section_advanced',
				'eyebrow'     => __( 'Advanced', 'subscriptions-for-woocommerce' ),
				'title'       => __( 'Shortcode & Logging', 'subscriptions-for-woocommerce' ),
				'description' => __( 'Embed the subscriber dashboard on any page and record subscription events for debugging.', 'subscriptions-for-woocommerce' ),
			),
			array(
				'title'       => __( 'Subscription Shortcode', 'subscriptions-for-woocommerce' ),
				'type'        => 'text',
				'id'          => 'wps_sfw_shortcode',
				'value'       => '[wps-subscription-dashboard]',
				'attr'        => 'readonly',
				'class'       => 'sfw-text-class',
				'placeholder' => __( 'ShortCode For Subscription', 'subscriptions-for-woocommerce' ),
				'subtitle'    => __( 'Paste this shortcode into a page to render the customer-facing subscription dashboard.', 'subscriptions-for-woocommerce' ),
				'description' => __( 'Subscription ShortCode', 'subscriptions-for-woocommerce' ),
			),

			array(
				'title'         => __( 'Enable Log', 'subscriptions-for-woocommerce' ),
				'type'          => 'checkbox',
				'description'   => __( 'Enable Log.', 'subscriptions-for-woocommerce' ),
				'subtitle'      => __( 'Records subscription events to WooCommerce logs so recurring payment issues are easier to debug.', 'subscriptions-for-woocommerce' ),
				'control_label' => __( 'Enable log.', 'subscriptions-for-woocommerce' ),
				'id'            => 'wps_sfw_enable_subscription_log',
				'value'         => 'on',
				'checked'       => ( 'on' === get_option( 'wps_sfw_enable_subscription_log', '' ) ? 'on' : 'off' ),
				'class'         => 'sfw-checkbox-class',
			),

			array(
				'type'        => 'button',
				'id'          => 'wps_sfw_save_general_settings',
				'button_text' => __( 'Save Settings', 'subscriptions-for-woocommerce' ),
				'class'       => 'sfw-button-class',
			),
		);

		// Add general settings.
		return apply_filters( 'wps_sfw_add_general_settings_fields', $sfw_settings_general );
	}

	/**
	 * Api settings fields.
	 *
	 * @since    1.0.0
	 * @param array $wsp_api_settings Api fields.
	 */
	public function wps_sfw_admin_api_settings_fields( $wsp_api_settings ) {

		$wsp_api_secret_key = get_option( 'wsp_api_secret_key', '' );

		$wps_wsp_btn_txt = ! empty( $wsp_api_secret_key ) ? __( 'Save Settings', 'subscriptions-for-woocommerce' ) : __( 'Generate & Save', 'subscriptions-for-woocommerce' );

		$wsp_api_settings = array(
			array(
				'type'        => 'section',
				'id'          => 'wps_sfw_section_api_access',
				'eyebrow'     => __( 'API Access', 'subscriptions-for-woocommerce' ),
				'title'       => __( 'Authentication & Credentials', 'subscriptions-for-woocommerce' ),
				'description' => __( 'Configure secure API access used by external subscription integrations.', 'subscriptions-for-woocommerce' ),
			),
			array(
				'title'                 => __( 'Enable API Features', 'subscriptions-for-woocommerce' ),
				'type'                  => 'radio-switch',
				'description'           => __( 'Enable this to allow API functionality to view subscription.', 'subscriptions-for-woocommerce' ),
				'subtitle'              => __( 'Allow authenticated integrations to retrieve subscription records and recurring order data.', 'subscriptions-for-woocommerce' ),
				'id'                    => 'wsp_enable_api_features',
				'value'                 => get_option( 'wsp_enable_api_features' ),
				'class'                 => 'wsp-radio-switch-class',
				'toggle_label_active'   => __( 'Enabled', 'subscriptions-for-woocommerce' ),
				'toggle_label_inactive' => __( 'Disabled', 'subscriptions-for-woocommerce' ),
				'toggle_state_active'   => __( 'API requests can access subscription data with the configured secret key.', 'subscriptions-for-woocommerce' ),
				'toggle_state_inactive' => __( 'External API access is currently blocked until this option is enabled.', 'subscriptions-for-woocommerce' ),
			),
			array(
				'title'       => __( 'API Secret Key', 'subscriptions-for-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'API secret key.', 'subscriptions-for-woocommerce' ),
				'subtitle'    => __( 'Use this key when authenticating requests against the subscription API endpoints.', 'subscriptions-for-woocommerce' ),
				'id'          => 'wsp_api_secret_key',
				'value'       => get_option( 'wsp_api_secret_key', '' ),
				'class'       => 'wsp-text-class',
				'placeholder' => __( 'API secret key', 'subscriptions-for-woocommerce' ),
			),
		);

		$wsp_api_settings[] = array(
			'type'        => 'button',
			'id'          => 'wps_sfw_save_api_settings',
			'button_text' => $wps_wsp_btn_txt,
			'class'       => 'sfw-button-class',
		);
		$wsp_api_settings   = array_merge( $wsp_api_settings );

		return $wsp_api_settings;
	}


	/**
	 * Subscriptions For Woocommerce save tab settings.
	 *
	 * @name sfw_admin_save_tab_settings.
	 * @since 1.0.0
	 */
	public function sfw_admin_save_tab_settings() {
		global $sfw_wps_sfw_obj;
		global $wps_sfw_notices;
		if ( isset( $_POST['wps_sfw_save_general_settings'] ) && isset( $_POST['wps-sfw-general-nonce-field'] ) ) {
			$wps_sfw_geberal_nonce = sanitize_text_field( wp_unslash( $_POST['wps-sfw-general-nonce-field'] ) );
			if ( wp_verify_nonce( $wps_sfw_geberal_nonce, 'wps-sfw-general-nonce' ) ) {
				$wps_sfw_gen_flag = false;
				// General settings.
				$sfw_genaral_settings = apply_filters( 'wps_sfw_general_settings_array', array() );
				$sfw_button_index     = array_search( 'submit', array_column( $sfw_genaral_settings, 'type' ) );
				if ( isset( $sfw_button_index ) && ( null == $sfw_button_index || '' == $sfw_button_index ) ) {
					$sfw_button_index = array_search( 'button', array_column( $sfw_genaral_settings, 'type' ) );
				}
				if ( isset( $sfw_button_index ) && '' !== $sfw_button_index ) {

					unset( $sfw_genaral_settings[ $sfw_button_index ] );
					if ( is_array( $sfw_genaral_settings ) && ! empty( $sfw_genaral_settings ) ) {
						foreach ( $sfw_genaral_settings as $sfw_genaral_setting ) {
							if ( $this->wps_sfw_skip_non_input_setting( $sfw_genaral_setting ) ) {
								continue;
							}
							if ( isset( $sfw_genaral_setting['id'] ) && '' !== $sfw_genaral_setting['id'] ) {

								if ( isset( $_POST[ $sfw_genaral_setting['id'] ] ) && ! empty( $_POST[ $sfw_genaral_setting['id'] ] ) ) {

									// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized via wps_sfw_sanitize_admin_setting_value().
									$posted_value = $this->wps_sfw_sanitize_admin_setting_value( wp_unslash( $_POST[ $sfw_genaral_setting['id'] ] ) );
									update_option( $sfw_genaral_setting['id'], $posted_value );
								} else {
									update_option( $sfw_genaral_setting['id'], '' );
								}
							} else {
								$wps_sfw_gen_flag = true;
							}
						}
					}
					if ( $wps_sfw_gen_flag ) {
						$wps_sfw_error_text = esc_html__( 'Id of some field is missing', 'subscriptions-for-woocommerce' );
						$sfw_wps_sfw_obj->wps_sfw_plug_admin_notice( $wps_sfw_error_text, 'error' );
					} else {
						$wps_sfw_notices = true;
					}
				}
			}
		} elseif ( isset( $_POST['wps_sfw_save_api_settings'] ) && isset( $_POST['wps-sfw-api-nonce-field'] ) ) {
			if ( ! isset( $_POST['wps-sfw-api-nonce-field'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wps-sfw-api-nonce-field'] ) ), 'wps-sfw-api-nonce' ) ) {
				return;
			}
			$wps_sfw_gen_flag = false;
			$wsp_api_settings = apply_filters( 'wps_sfw_api_settings_array', array() );
			$wsp_button_index = array_search( 'submit', array_column( $wsp_api_settings, 'type' ) );
			if ( isset( $wsp_button_index ) && ( null == $wsp_button_index || '' == $wsp_button_index ) ) {
				$wsp_button_index = array_search( 'button', array_column( $wsp_api_settings, 'type' ) );
			}
			if ( isset( $wsp_button_index ) && '' !== $wsp_button_index ) {
				unset( $wsp_api_settings[ $wsp_button_index ] );
				if ( is_array( $wsp_api_settings ) && ! empty( $wsp_api_settings ) ) {
					foreach ( $wsp_api_settings as $wsp_api_setting ) {
						if ( $this->wps_sfw_skip_non_input_setting( $wsp_api_setting ) ) {
							continue;
						}
						if ( isset( $wsp_api_setting['id'] ) && '' !== $wsp_api_setting['id'] ) {
							if ( 'wsp_api_secret_key' == $wsp_api_setting['id'] && empty( $_POST[ $wsp_api_setting['id'] ] ) ) {
								$_POST[ $wsp_api_setting['id'] ] = 'wps_' . wc_rand_hash();
							}
							if ( isset( $_POST[ $wsp_api_setting['id'] ] ) ) {
								// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized via wps_sfw_sanitize_admin_setting_value().
								$posted_value = $this->wps_sfw_sanitize_admin_setting_value( wp_unslash( $_POST[ $wsp_api_setting['id'] ] ) );
								update_option( $wsp_api_setting['id'], $posted_value );
							} else {
								update_option( $wsp_api_setting['id'], '' );
							}
						} else {
							$wps_sfw_gen_flag = true;
						}
					}
				}
				if ( $wps_sfw_gen_flag ) {
					$wps_sfw_error_text = esc_html__( 'Id of some field is missing', 'subscriptions-for-woocommerce' );
					$sfw_wps_sfw_obj->wps_sfw_plug_admin_notice( $wps_sfw_error_text, 'error' );
				} else {
					$wps_sfw_notices = true;
				}
			}
		} elseif ( isset( $_POST['wps_sfw_save_subscription_box_settings'] ) && isset( $_POST['wps-sfw-subscription-box-nonce-field'] ) ) {
			$wps_sfw_subscription_box_nonce = sanitize_text_field( wp_unslash( $_POST['wps-sfw-subscription-box-nonce-field'] ) );
			if ( wp_verify_nonce( $wps_sfw_subscription_box_nonce, 'wps-sfw-subscription-box-nonce' ) ) {
				$wps_sfw_sub_box_flag = false;
				// General settings.
				$sfw_subscription_box_settings = apply_filters( 'wps_sfw_subscription_box_settings_array', array() );

				$sfw_button_index = array_search( 'submit', array_column( $sfw_subscription_box_settings, 'type' ) );
				if ( isset( $sfw_button_index ) && ( null == $sfw_button_index || '' == $sfw_button_index ) ) {
					$sfw_button_index = array_search( 'button', array_column( $sfw_subscription_box_settings, 'type' ) );
				}
				if ( isset( $sfw_button_index ) && '' !== $sfw_button_index ) {

					unset( $sfw_subscription_box_settings[ $sfw_button_index ] );
					if ( is_array( $sfw_subscription_box_settings ) && ! empty( $sfw_subscription_box_settings ) ) {
						foreach ( $sfw_subscription_box_settings as $sfw_subscription_box_setting ) {
							if ( $this->wps_sfw_skip_non_input_setting( $sfw_subscription_box_setting ) ) {
								continue;
							}
							if ( isset( $sfw_subscription_box_setting['id'] ) && '' !== $sfw_subscription_box_setting['id'] ) {

								if ( isset( $_POST[ $sfw_subscription_box_setting['id'] ] ) && ! empty( $_POST[ $sfw_subscription_box_setting['id'] ] ) ) {

										$raw_value    = isset( $_POST[ $sfw_subscription_box_setting['id'] ] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
											? wp_unslash( $_POST[ $sfw_subscription_box_setting['id'] ] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
											: '';
										$posted_value = $this->wps_sfw_sanitize_admin_setting_value( $raw_value );
									update_option( $sfw_subscription_box_setting['id'], $posted_value );
								} else {
									update_option( $sfw_subscription_box_setting['id'], '' );
								}
							} else {

								$wps_sfw_sub_box_flag = true;
							}
						}
					}

					if ( $wps_sfw_sub_box_flag ) {
						$wps_sfw_error_text = esc_html__( 'Id of some field is missing', 'subscriptions-for-woocommerce' );
						$sfw_wps_sfw_obj->wps_sfw_plug_admin_notice( $wps_sfw_error_text, 'error' );
					} else {
						$wps_sfw_notices = true;
					}
				}
			}
		}
		if ( isset( $_POST['sfw_track_button'] ) && isset( $_POST['wps-sfw-general-nonce-field'] ) ) {
			$wps_sfw_geberal_nonce = sanitize_text_field( wp_unslash( $_POST['wps-sfw-general-nonce-field'] ) );
			if ( wp_verify_nonce( $wps_sfw_geberal_nonce, 'wps-sfw-general-nonce' ) ) {

				if ( isset( $_POST['wps_sfw_enable_tracking'] ) && '' !== $_POST['wps_sfw_enable_tracking'] ) {
					$posted_value = sanitize_text_field( wp_unslash( $_POST['wps_sfw_enable_tracking'] ) );
					update_option( 'wps_sfw_enable_tracking', $posted_value );
				} else {
					update_option( 'wps_sfw_enable_tracking', '' );
				}
				$wps_sfw_notices = true;

			}
		}
	}

	/**
	 * Skip layout-only settings while saving tab data.
	 *
	 * @param array $setting Settings field config.
	 * @return bool
	 */
	public function wps_sfw_skip_non_input_setting( $setting ) {
		$non_input_types = array( 'button', 'submit', 'section', 'information' );

		if ( empty( $setting['type'] ) ) {
			return false;
		}

		return in_array( $setting['type'], $non_input_types, true );
	}

	/**
	 * Sanitize settings values before saving them in options.
	 *
	 * @param mixed $posted_value Raw posted value.
	 * @return mixed
	 */
	public function wps_sfw_sanitize_admin_setting_value( $posted_value ) {
		if ( is_array( $posted_value ) ) {
			return array_map( 'sanitize_text_field', $posted_value );
		}

		return sanitize_text_field( $posted_value );
	}

	/**
	 * This function is used Subscription type checkobox for simple products
	 *
	 * @name wps_sfw_create_subscription_product_type
	 * @since    1.0.0
	 * @param    Array $products_type Products type.
	 * @return   Array  $products_type.
	 */
	public function wps_sfw_create_subscription_product_type( $products_type ) {
		$products_type['wps_sfw_product'] = array(
			'id'            => '_wps_sfw_product',
			'wrapper_class' => 'show_if_simple show_if_mwb_booking',
			'label'         => __( 'Subscription', 'subscriptions-for-woocommerce' ),
			'description'   => __( 'This is the Subscriptions type product.', 'subscriptions-for-woocommerce' ),
			'default'       => 'no',
		);
		return $products_type;
	}


	/**
	 * This function is used to add subscription settings for product.
	 *
	 * @name wps_sfw_custom_product_tab_for_subscription
	 * @since    1.0.0
	 * @param    Array $tabs Products tabs array.
	 * @return   Array  $tabs
	 */
	public function wps_sfw_custom_product_tab_for_subscription( $tabs ) {
		$tabs['wps_sfw_product'] = array(
			'label'    => __( 'Subscription Settings', 'subscriptions-for-woocommerce' ),
			'target'   => 'wps_sfw_product_target_section',
			// Add class for product.
			'class'    => apply_filters( 'wps_swf_settings_tabs_class', array() ),
			'priority' => 80,
		);
		// Add tb for product.
		return apply_filters( 'wps_swf_settings_tabs', $tabs );
	}



	/**
	 * This function is used to add custom fileds for subscription products.
	 *
	 * @name wps_sfw_custom_product_fields_for_subscription
	 * @since    1.0.0
	 */
	public function wps_sfw_custom_product_fields_for_subscription() {
		global $post;
		$post_id = $post->ID;
		$product = wc_get_product( $post_id );

		$wps_sfw_subscription_number = wps_sfw_get_meta_data( $post_id, 'wps_sfw_subscription_number', true );
		if ( empty( $wps_sfw_subscription_number ) ) {
			$wps_sfw_subscription_number = 1;
		}
		$wps_sfw_subscription_interval = wps_sfw_get_meta_data( $post_id, 'wps_sfw_subscription_interval', true );
		if ( empty( $wps_sfw_subscription_interval ) ) {
			$wps_sfw_subscription_interval = 'day';
		}

		$wps_sfw_subscription_expiry_number        = wps_sfw_get_meta_data( $post_id, 'wps_sfw_subscription_expiry_number', true );
		$wps_sfw_subscription_expiry_interval      = wps_sfw_get_meta_data( $post_id, 'wps_sfw_subscription_expiry_interval', true );
		$wps_sfw_subscription_initial_signup_price = wps_sfw_get_meta_data( $post_id, 'wps_sfw_subscription_initial_signup_price', true );
		$wps_sfw_subscription_free_trial_number    = wps_sfw_get_meta_data( $post_id, 'wps_sfw_subscription_free_trial_number', true );
		$wps_sfw_subscription_free_trial_interval  = wps_sfw_get_meta_data( $post_id, 'wps_sfw_subscription_free_trial_interval', true );
		?>
		<div id="wps_sfw_product_target_section" class="panel woocommerce_options_panel hidden">

			<p class="form-field wps_sfw_subscription_number_field ">
				<label for="wps_sfw_subscription_number">
				<?php esc_html_e( 'Subscriptions Per Interval', 'subscriptions-for-woocommerce' ); ?>
				</label>
				<input type="number" class="short wc_input_number"  min="1" required name="wps_sfw_subscription_number" id="wps_sfw_subscription_number" value="<?php echo esc_attr( $wps_sfw_subscription_number ); ?>" placeholder="<?php esc_html_e( 'Enter subscription interval', 'subscriptions-for-woocommerce' ); ?>"> 
				<select id="wps_sfw_subscription_interval" name="wps_sfw_subscription_interval" class="wps_sfw_subscription_interval" >
					<?php foreach ( wps_sfw_subscription_period() as $value => $label ) { ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $wps_sfw_subscription_interval, true ); ?>><?php echo esc_html( $label ); ?></option>
					<?php } ?>
					</select>
			<?php
				$description_text = __( 'Choose the subscriptions time interval for the product "for example 10 days"', 'subscriptions-for-woocommerce' );
				echo wp_kses_post( wc_help_tip( $description_text ) ); // WPCS: XSS ok.
			?>
			</p>
			<p class="form-field wps_sfw_subscription_expiry_field ">
				<label for="wps_sfw_subscription_expiry_number">
				<?php esc_html_e( 'Subscriptions Expiry Interval', 'subscriptions-for-woocommerce' ); ?>
				</label>
				<input type="number" class="short wc_input_number"  min="1" name="wps_sfw_subscription_expiry_number" id="wps_sfw_subscription_expiry_number" value="<?php echo esc_attr( $wps_sfw_subscription_expiry_number ); ?>" placeholder="<?php esc_html_e( 'Enter subscription expiry', 'subscriptions-for-woocommerce' ); ?>"> 
				<select id="wps_sfw_subscription_expiry_interval" name="wps_sfw_subscription_expiry_interval" class="wps_sfw_subscription_expiry_interval" >
					<?php foreach ( wps_sfw_subscription_expiry_period( $wps_sfw_subscription_interval ) as $value => $label ) { ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $wps_sfw_subscription_expiry_interval, true ); ?>><?php echo esc_html( $label ); ?></option>
					<?php } ?>
					</select>
			<?php
				$description_text = __( 'Choose the subscriptions expiry time interval for the product "leave empty for unlimited"', 'subscriptions-for-woocommerce' );
				echo wp_kses_post( wc_help_tip( $description_text ) ); // WPCS: XSS ok.
			?>
			</p>
			<p class="form-field wps_sfw_subscription_initial_signup_field ">
				<label for="wps_sfw_subscription_initial_signup_price">
				<?php
				esc_html_e( 'Initial Signup fee', 'subscriptions-for-woocommerce' );
				echo esc_html( '(' . get_woocommerce_currency_symbol() . ')' );
				?>
				</label>
				<input type="number" class="short wc_input_price"  min="0" step="any" name="wps_sfw_subscription_initial_signup_price" id="wps_sfw_subscription_initial_signup_price" value="<?php echo esc_attr( $wps_sfw_subscription_initial_signup_price ); ?>" placeholder="<?php esc_html_e( 'Enter signup fee', 'subscriptions-for-woocommerce' ); ?>"> 
				
			<?php
				$description_text = __( 'Choose the subscriptions initial fee for the product "leave empty for no initial fee"', 'subscriptions-for-woocommerce' );
				echo wp_kses_post( wc_help_tip( $description_text ) ); // WPCS: XSS ok.
			?>
			</p>
			<p class="form-field wps_sfw_subscription_free_trial_field">
				<label for="wps_sfw_subscription_free_trial_number">
				<?php esc_html_e( 'Free trial interval', 'subscriptions-for-woocommerce' ); ?>
				</label>
				<input type="number" class="short wc_input_number"  min="1" name="wps_sfw_subscription_free_trial_number" id="wps_sfw_subscription_free_trial_number" value="<?php echo esc_attr( $wps_sfw_subscription_free_trial_number ); ?>" placeholder="<?php esc_html_e( 'Enter free trial interval', 'subscriptions-for-woocommerce' ); ?>"> 
				<select id="wps_sfw_subscription_free_trial_interval" name="wps_sfw_subscription_free_trial_interval" class="wps_sfw_subscription_free_trial_interval" >
					<?php foreach ( wps_sfw_subscription_period() as $value => $label ) { ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $wps_sfw_subscription_free_trial_interval, true ); ?>><?php echo esc_html( $label ); ?></option>
					<?php } ?>
					</select>
			<?php
				$description_text = __( 'Choose the trial period for subscription "leave empty for no trial period"', 'subscriptions-for-woocommerce' );
				echo wp_kses_post( wc_help_tip( $description_text ) ); // WPCS: XSS ok.
			?>
			</p>
			<?php
			wp_nonce_field( 'wps_sfw_edit_nonce', 'wps_sfw_edit_nonce_filed' );
			// Add filed on product edit page.
			do_action( 'wps_sfw_product_edit_field', $post_id );
			if ( function_exists( 'learn_press_get_all_courses' ) ) {
				$courses       = learn_press_get_all_courses();
				$saved_courses = get_post_meta( $post_id, 'wps_learnpress_course', true ) ? get_post_meta( $post_id, 'wps_learnpress_course', true ) : array();
				?>
				<p class="form-field wps_learnpress_course_field">
					<?php
					if ( ! empty( $courses ) && is_array( $courses ) ) {
						?>
						<label for="wps_learnpress_course">
							<?php esc_html_e( 'Attach LearnPress Courses', 'subscriptions-for-woocommerce' ); ?>
						</label>
						<select id="wps_learnpress_course" class="wps_learnpress_course" name="wps_learnpress_course[]" multiple>
						<?php
						foreach ( $courses as $course_id ) {
							$course = learn_press_get_course( $course_id );
							?>
							<option value="<?php echo esc_attr( $course_id ); ?>" <?php selected( true, in_array( $course_id, $saved_courses ) ); ?> ><?php echo esc_attr( $course->get_title() ); ?></option>
							<?php
						}
						?>
						</select>
						<?php
					}
					?>
				</p>
				<?php
			}
			?>
		</div>
		<?php
	}


	/**
	 * This function is used to save custom fields for subscription products.
	 *
	 * @name wps_sfw_save_custom_product_fields_data_for_subscription
	 * @since    1.0.0
	 * @param    int    $post_id Post ID.
	 * @param    object $post post.
	 */
	public function wps_sfw_save_custom_product_fields_data_for_subscription( $post_id, $post ) {

		if ( ! isset( $_POST['wps_sfw_edit_nonce_filed'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wps_sfw_edit_nonce_filed'] ) ), 'wps_sfw_edit_nonce' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			return;
		}
		$wps_sfw_product = isset( $_POST['_wps_sfw_product'] ) ? 'yes' : 'no';
		wps_sfw_update_meta_data( $post_id, '_wps_sfw_product', $wps_sfw_product );
		if ( isset( $_POST['_wps_sfw_product'] ) && ! empty( $_POST['_wps_sfw_product'] ) ) {

			$wps_sfw_subscription_number               = isset( $_POST['wps_sfw_subscription_number'] ) ? sanitize_text_field( wp_unslash( $_POST['wps_sfw_subscription_number'] ) ) : '';
			$wps_sfw_subscription_interval             = isset( $_POST['wps_sfw_subscription_interval'] ) ? sanitize_text_field( wp_unslash( $_POST['wps_sfw_subscription_interval'] ) ) : '';
			$wps_sfw_subscription_expiry_number        = isset( $_POST['wps_sfw_subscription_expiry_number'] ) ? sanitize_text_field( wp_unslash( $_POST['wps_sfw_subscription_expiry_number'] ) ) : '';
			$wps_sfw_subscription_expiry_interval      = isset( $_POST['wps_sfw_subscription_expiry_interval'] ) ? sanitize_text_field( wp_unslash( $_POST['wps_sfw_subscription_expiry_interval'] ) ) : '';
			$wps_sfw_subscription_initial_signup_price = isset( $_POST['wps_sfw_subscription_initial_signup_price'] ) ? sanitize_text_field( wp_unslash( $_POST['wps_sfw_subscription_initial_signup_price'] ) ) : '';
			$wps_sfw_subscription_free_trial_number    = isset( $_POST['wps_sfw_subscription_free_trial_number'] ) ? sanitize_text_field( wp_unslash( $_POST['wps_sfw_subscription_free_trial_number'] ) ) : '';
			$wps_sfw_subscription_free_trial_interval  = isset( $_POST['wps_sfw_subscription_free_trial_interval'] ) ? sanitize_text_field( wp_unslash( $_POST['wps_sfw_subscription_free_trial_interval'] ) ) : '';

			wps_sfw_update_meta_data( $post_id, 'wps_sfw_subscription_number', $wps_sfw_subscription_number );
			wps_sfw_update_meta_data( $post_id, 'wps_sfw_subscription_interval', $wps_sfw_subscription_interval );
			wps_sfw_update_meta_data( $post_id, 'wps_sfw_subscription_expiry_number', $wps_sfw_subscription_expiry_number );
			wps_sfw_update_meta_data( $post_id, 'wps_sfw_subscription_expiry_interval', $wps_sfw_subscription_expiry_interval );
			wps_sfw_update_meta_data( $post_id, 'wps_sfw_subscription_initial_signup_price', $wps_sfw_subscription_initial_signup_price );
			wps_sfw_update_meta_data( $post_id, 'wps_sfw_subscription_free_trial_number', $wps_sfw_subscription_free_trial_number );
			wps_sfw_update_meta_data( $post_id, 'wps_sfw_subscription_free_trial_interval', $wps_sfw_subscription_free_trial_interval );

			$learnpress_courses = isset( $_POST['wps_learnpress_course'] ) ? wp_unslash( $_POST['wps_learnpress_course'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if ( is_array( $learnpress_courses ) ) {
				$learnpress_courses = array_map( 'sanitize_text_field', $learnpress_courses );
			} else {
				$learnpress_courses = sanitize_text_field( $learnpress_courses );
			}
			$all_attached_courses             = get_option( 'wps_learnpress_course', array() );
			$all_attached_courses[ $post_id ] = $learnpress_courses;
			update_option( 'wps_learnpress_course', $all_attached_courses );
			wps_sfw_update_meta_data( $post_id, 'wps_learnpress_course', $learnpress_courses );

			do_action( 'wps_sfw_save_simple_subscription_field', $post_id, $_POST );
		}
	}

	/**
	 * This function is used to cancel susbcription.
	 *
	 * @name wps_sfw_admin_cancel_susbcription
	 * @since 1.0.0
	 */
	public function wps_sfw_admin_cancel_susbcription() {

		$wps_cancel_nonce = isset( $_GET['wps_sfw_cancel_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['wps_sfw_cancel_nonce'] ) ) : '';
		if ( isset( $_GET['wps_subscription_status_admin'] ) && isset( $_GET['wps_subscription_id'] ) && wp_verify_nonce( $wps_cancel_nonce, sanitize_text_field( wp_unslash( $_GET['wps_subscription_id'] ) ) . sanitize_text_field( wp_unslash( $_GET['wps_subscription_status_admin'] ) ) ) && current_user_can( 'manage_woocommerce' ) ) {

			$wps_status          = sanitize_text_field( wp_unslash( $_GET['wps_subscription_status_admin'] ) );
			$wps_subscription_id = sanitize_text_field( wp_unslash( $_GET['wps_subscription_id'] ) );
			if ( wps_sfw_check_valid_subscription( $wps_subscription_id ) ) {
				// Cancel subscription.
				$wps_wsp_payment_type = wps_sfw_get_meta_data( $wps_subscription_id, 'wps_wsp_payment_type', true );
				if ( 'wps_wsp_manual_method' == $wps_wsp_payment_type ) {
					wps_sfw_update_meta_data( $wps_subscription_id, 'wps_subscription_status', 'cancelled' );
				}
				do_action( 'wps_sfw_subscription_cancel', $wps_subscription_id, 'Cancel' );
				wps_sfw_update_meta_data( $wps_subscription_id, 'wps_subscription_cancelled_by', 'by_admin' );
				wps_sfw_update_meta_data( $wps_subscription_id, 'wps_subscription_cancelled_date', time() );
				$redirect_url = admin_url() . 'admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=subscriptions-for-woocommerce-subscriptions-table';
				wp_safe_redirect( $redirect_url );
				exit;
			}
		}
	}

	/**
	 * This function is used to custom field compatibility with WPML.
	 *
	 * @name wps_sfw_add_lock_custom_fields_ids.
	 * @since 1.0.3
	 * @param array $ids ids.
	 */
	public function wps_sfw_add_lock_custom_fields_ids( $ids ) {

		$ids[] = '_wps_sfw_product';
		$ids[] = 'wps_sfw_subscription_number';
		$ids[] = 'wps_sfw_subscription_interval';
		$ids[] = 'wps_sfw_subscription_expiry_number';
		$ids[] = 'wps_sfw_subscription_expiry_interval';
		$ids[] = 'wps_sfw_subscription_initial_signup_price';
		$ids[] = 'wps_sfw_subscription_free_trial_number';
		$ids[] = 'wps_sfw_subscription_free_trial_interval';

		return apply_filters( 'wps_sfw_add_lock_fields_ids_pro', $ids );
	}

	/**
	 * Update the option for settings from the multistep form.
	 *
	 * @name wps_sfw_save_settings_filter
	 * @since 1.0.0
	 */
	public function wps_sfw_save_settings_filter() {

		check_ajax_referer( 'ajax-nonce', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json( false );
		}

		$term_accpted = ! empty( $_POST['consetCheck'] ) ? sanitize_text_field( wp_unslash( $_POST['consetCheck'] ) ) : ' ';
		if ( ! empty( $term_accpted ) && 'yes' == $term_accpted ) {
			update_option( 'wps_sfw_enable_tracking', 'on' );
		}
		// settings fields.
		$enable_plugin    = ! empty( $_POST['EnablePlugin'] ) ? sanitize_text_field( wp_unslash( $_POST['EnablePlugin'] ) ) : '';
		$add_to_cart_text = ! empty( $_POST['AddToCartText'] ) ? sanitize_text_field( wp_unslash( $_POST['AddToCartText'] ) ) : '';
		$place_order_text = ! empty( $_POST['PlaceOrderText'] ) ? sanitize_text_field( wp_unslash( $_POST['PlaceOrderText'] ) ) : '';

		$product_name        = ! empty( $_POST['ProductName'] ) ? sanitize_text_field( wp_unslash( $_POST['ProductName'] ) ) : 'Subscription';
		$product_description = ! empty( $_POST['ProductDescription'] ) ? sanitize_text_field( wp_unslash( $_POST['ProductDescription'] ) ) : 'This is Subscription';
		$short_description   = ! empty( $_POST['ProductShortDescription'] ) ? sanitize_text_field( wp_unslash( $_POST['ProductShortDescription'] ) ) : 'This is Subscription Product';

		$product_price = ! empty( $_POST['ProductPrice'] ) ? sanitize_text_field( wp_unslash( $_POST['ProductPrice'] ) ) : '';

		$subscription_number = ! empty( $_POST['SubscriptionNumber'] ) ? sanitize_text_field( wp_unslash( $_POST['SubscriptionNumber'] ) ) : '';

		$subscription_interval = ! empty( $_POST['SubscriptionInterval'] ) ? sanitize_text_field( wp_unslash( $_POST['SubscriptionInterval'] ) ) : '';

		$is_plugin_enabled = filter_var( $enable_plugin, FILTER_VALIDATE_BOOLEAN );

		// Update settings.
		if ( $is_plugin_enabled ) {
			update_option( 'wps_sfw_enable_plugin', 'on' );
		} else {
			update_option( 'wps_sfw_enable_plugin', 'off' );
		}
		update_option( 'wps_sfw_add_to_cart_text', $add_to_cart_text );
		update_option( 'wps_sfw_place_order_button_text', $place_order_text );

		$allready_created     = get_option( 'wps_sfw_multistep_product_create_done', 'no' );
		$multistep_product_id = absint( get_option( 'wps_sfw_multistep_product_id', 0 ) );

		// Create products.
		if ( $is_plugin_enabled && 'yes' !== $allready_created ) {
			$post_id = wp_insert_post(
				array(
					'post_title'   => $product_name,
					'post_type'    => 'product',
					'post_content' => $product_description,
					'post_excerpt' => $short_description,
					'post_status'  => 'publish',
				)
			);

			wp_set_object_terms( $post_id, 'simple', 'product_type' );
			wps_sfw_update_meta_data( $post_id, '_visibility', 'visible' );
			wps_sfw_update_meta_data( $post_id, '_stock_status', 'instock' );

			wps_sfw_update_meta_data( $post_id, '_wps_sfw_product', 'yes' );
			wps_sfw_update_meta_data( $post_id, 'wps_sfw_subscription_number', $subscription_number );

			wps_sfw_update_meta_data( $post_id, '_regular_price', $product_price );
			wps_sfw_update_meta_data( $post_id, '_sale_price', '' );
			wps_sfw_update_meta_data( $post_id, 'wps_sfw_subscription_interval', $subscription_interval );
			wps_sfw_update_meta_data( $post_id, '_price', $product_price );
			$product = wc_get_product( $post_id );

			$product->save();
			update_option( 'wps_sfw_multistep_product_create_done', 'yes' );
			update_option( 'wps_sfw_multistep_product_id', $post_id );
		} elseif ( $is_plugin_enabled && $multistep_product_id && 'product' === get_post_type( $multistep_product_id ) ) {
			wp_update_post(
				array(
					'ID'           => $multistep_product_id,
					'post_title'   => $product_name,
					'post_content' => $product_description,
					'post_excerpt' => $short_description,
				)
			);

			wps_sfw_update_meta_data( $multistep_product_id, '_wps_sfw_product', 'yes' );
			wps_sfw_update_meta_data( $multistep_product_id, 'wps_sfw_subscription_number', $subscription_number );
			wps_sfw_update_meta_data( $multistep_product_id, 'wps_sfw_subscription_interval', $subscription_interval );
			wps_sfw_update_meta_data( $multistep_product_id, '_regular_price', $product_price );
			wps_sfw_update_meta_data( $multistep_product_id, '_sale_price', '' );
			wps_sfw_update_meta_data( $multistep_product_id, '_price', $product_price );

			$product = wc_get_product( $multistep_product_id );
			if ( $product ) {
				$product->save();
			}
		}

		if ( isset( $_POST['EnableWpsPaypal'] ) ) {
			$wps_paypal_settings             = get_option( 'woocommerce_wps_paypal_settings', array() );
			$wps_paypal_settings['enabled']  = ! empty( $_POST['EnableWpsPaypal'] ) ? 'yes' : 'no';
			$wps_paypal_settings['testmode'] = ! empty( $_POST['EnableWpsPaypalTestmode'] ) ? 'yes' : 'no';

			$wps_paypal_settings['client_id']     = ! empty( $_POST['WpsPaypalClientId'] ) ? sanitize_text_field( wp_unslash( $_POST['WpsPaypalClientId'] ) ) : '';
			$wps_paypal_settings['client_secret'] = ! empty( $_POST['WpsPaypalClientSecret'] ) ? sanitize_text_field( wp_unslash( $_POST['WpsPaypalClientSecret'] ) ) : '';

			update_option( 'woocommerce_wps_paypal_settings', $wps_paypal_settings );
		}
		// Key settings step (fields that were not posted are left alone).
		if ( class_exists( 'WPS_SFW_Setup_Wizard' ) ) {
			WPS_SFW_Setup_Wizard::save_key_settings( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is validated in save_key_settings().
		}

		update_option( 'wps_sfw_multistep_done', 'yes' );

		wp_send_json(
			array(
				'saved' => 'yes',
				'links' => class_exists( 'WPS_SFW_Setup_Wizard' ) ? WPS_SFW_Setup_Wizard::summary_links() : array(),
			)
		);
	}

	/**
	 * Update the option for settings from the multistep form.
	 *
	 * @name wps_sfw_save_settings_filter
	 * @since 1.0.0
	 */
	public function wps_sfw_install_plugin_configuration() {
		check_ajax_referer( 'ajax-nonce', 'nonce' );

		if ( ! current_user_can( 'install_plugins' ) || ! current_user_can( 'activate_plugins' ) ) {
			wp_send_json( false );
		}

		$wps_plugin_name = isset( $_POST['slug'] ) ? sanitize_text_field( wp_unslash( $_POST['slug'] ) ) : '';
		$response        = false;
		if ( ! empty( $wps_plugin_name ) ) {
			$wps_plugin_file_path = $wps_plugin_name . '/' . $wps_plugin_name . '.php';

			if ( file_exists( WP_PLUGIN_DIR . '/' . $wps_plugin_file_path ) && ! is_plugin_active( $wps_plugin_file_path ) ) {
				activate_plugin( $wps_plugin_file_path );
				$response = true;
			} else {

				include_once ABSPATH . 'wp-admin/includes/plugin-install.php';
				include_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

				$wps_plugin_api = plugins_api(
					'plugin_information',
					array(
						'slug'   => $wps_plugin_name,
						'fields' => array( 'sections' => false ),
					)
				);
				if ( isset( $wps_plugin_api->download_link ) ) {
					$wps_ajax_obj = new WP_Ajax_Upgrader_Skin();
					$wps_obj      = new Plugin_Upgrader( $wps_ajax_obj );
					$wps_install  = $wps_obj->install( $wps_plugin_api->download_link );
					activate_plugin( $wps_plugin_file_path );
					$response = true;
				}
			}
		}
		wp_send_json( $response );
	}

	/**
	 * Developer_admin_hooks_listing
	 *
	 * @name wps_developer_admin_hooks_listing
	 */
	public function wps_developer_admin_hooks_listing() {
		$admin_hooks = array();
		$val         = self::wps_developer_hooks_function( SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_PATH . 'admin/' );
		if ( ! empty( $val['hooks'] ) ) {
			$admin_hooks[] = $val['hooks'];
			unset( $val['hooks'] );
		}
		$data = array();
		foreach ( $val['files'] as $v ) {
			if ( 'css' !== $v && 'js' !== $v && 'images' !== $v ) {
				$helo = self::wps_developer_hooks_function( SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_PATH . 'admin/' . $v . '/' );
				if ( ! empty( $helo['hooks'] ) ) {
					$admin_hooks[] = $helo['hooks'];
					unset( $helo['hooks'] );
				}
				if ( ! empty( $helo ) ) {
					$data[] = $helo;
				}
			}
		}

		return $admin_hooks;
	}

	/**
	 * Developer_public_hooks_listing
	 */
	public function wps_developer_public_hooks_listing() {

		$public_hooks = array();
		$val          = self::wps_developer_hooks_function( SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_PATH . 'public/' );

		if ( ! empty( $val['hooks'] ) ) {
			$public_hooks[] = $val['hooks'];
			unset( $val['hooks'] );
		}
		$data = array();
		foreach ( $val['files'] as $v ) {
			if ( 'css' !== $v && 'js' !== $v && 'images' !== $v ) {
				$helo = self::wps_developer_hooks_function( SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_PATH . 'public/' . $v . '/' );
				if ( ! empty( $helo['hooks'] ) ) {
					$public_hooks[] = $helo['hooks'];
					unset( $helo['hooks'] );
				}
				if ( ! empty( $helo ) ) {
					$data[] = $helo;
				}
			}
		}
		return $public_hooks;
	}

	/**
	 * Developer_hooks_function.
	 *
	 * @name wps_developer_hooks_function.
	 * @param string $path Path of the file.
	 */
	public function wps_developer_hooks_function( $path ) {
		$all_hooks = array();
		$scan      = scandir( $path );
		$response  = array();
		foreach ( $scan as $file ) {
			if ( strpos( $file, '.php' ) ) {
				$myfile = file( $path . $file );
				foreach ( $myfile as $key => $lines ) {
					if ( preg_match( '/do_action/i', $lines ) && ! strpos( $lines, 'str_replace' ) && ! strpos( $lines, 'preg_match' ) ) {
						$all_hooks[ $key ]['action_hook'] = $lines;
						$all_hooks[ $key ]['desc']        = $myfile[ $key - 1 ];
					}
					if ( preg_match( '/apply_filters/i', $lines ) && ! strpos( $lines, 'str_replace' ) && ! strpos( $lines, 'preg_match' ) ) {
						$all_hooks[ $key ]['filter_hook'] = $lines;
						$all_hooks[ $key ]['desc']        = $myfile[ $key - 1 ];
					}
				}
			} elseif ( strpos( $file, '.' ) == '' && strpos( $file, '.' ) !== 0 ) {
				$response['files'][] = $file;
			}
		}
		if ( ! empty( $all_hooks ) ) {
			$response['hooks'] = $all_hooks;
		}
		return $response;
	}
	/**
	 * Get Count
	 *
	 * @param string  $status .
	 * @param string  $action .
	 * @param boolean $type .
	 * @return $result .
	 */
	public function wps_sfw_get_count( $status = 'all', $action = 'count', $type = false ) {
		return 0;
	}

	/**
	 * Wps_sfw_paypal_keys_validation_callack function
	 *
	 * @return void
	 */
	public function wps_sfw_paypal_keys_validation_callack() {
		check_ajax_referer( 'wps_sfw_admin_nonce', 'nonce' );

		$test_mode     = isset( $_POST['testMode'] ) ? sanitize_text_field( wp_unslash( $_POST['testMode'] ) ) : '';
		$client_id     = isset( $_POST['clientID'] ) ? sanitize_text_field( wp_unslash( $_POST['clientID'] ) ) : '';
		$client_secret = isset( $_POST['clientSecret'] ) ? sanitize_text_field( wp_unslash( $_POST['clientSecret'] ) ) : '';

		$endpoint = ( 'true' === $test_mode ) ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';

		$response = wp_remote_post(
			$endpoint . '/v1/oauth2/token',
			array(
				'method'      => 'POST',
				'timeout'     => 45,
				'redirection' => 5,
				'httpversion' => '1.0',
				'blocking'    => true,
				'headers'     => array(
					'Accept'          => 'application/json',
					'Accept-Language' => 'en_US',
					'Authorization'   => 'Basic ' . base64_encode( $client_id . ':' . $client_secret ),
				),
				'body'        => array(
					'grant_type' => 'client_credentials',
				),
			)
		);

		$response_code = wp_remote_retrieve_response_code( $response );
		$response_data = json_decode( wp_remote_retrieve_body( $response ) );

		if ( 200 == $response_code ) {
			$response = array(
				'msg'    => esc_html__( 'Verification Successful', 'subscriptions-for-woocommerce' ),
				'status' => 'success',
				'code'   => 200,
			);
		} else {
			$response = array(
				'msg'    => $response_data->error_description,
				'status' => 'error',
				'code'   => $response_code,
			);
		}
		echo json_encode( $response );
		wp_die();
	}

	/**
	 * Function To Remove Extra Dashboard From Subscription.
	 *
	 * @return void
	 */
	public function wps_sfw_remove_subscription_custom_menu() {
		remove_menu_page( 'edit.php?post_type=wps_subscriptions' );
	}

	/**
	 * Function to set Cron for branner image function.
	 *
	 * @return void
	 */
	public function wps_sfw_set_cron_for_plugin_notification() {
		$wps_sfw_offset = get_option( 'gmt_offset' );
		$wps_sfw_time   = time() + $wps_sfw_offset * 60 * 60;
		if ( ! wp_next_scheduled( 'wps_wgm_check_for_notification_update' ) ) {
			wp_schedule_event( $wps_sfw_time, 'daily', 'wps_wgm_check_for_notification_update' );
		}
	}

	/**
	 * Function to save response from server in terms of banner function.
	 *
	 * @return void
	 */
	public function wps_sfw_save_notice_message() {
		$wps_notification_data = $this->wps_sfw_get_update_notification_data();
		if ( is_array( $wps_notification_data ) && ! empty( $wps_notification_data ) ) {
			$banner_id    = array_key_exists( 'notification_id', $wps_notification_data[0] ) ? $wps_notification_data[0]['wps_banner_id'] : '';
			$banner_image = array_key_exists( 'notification_message', $wps_notification_data[0] ) ? $wps_notification_data[0]['wps_banner_image'] : '';
			$banner_url   = array_key_exists( 'notification_message', $wps_notification_data[0] ) ? $wps_notification_data[0]['wps_banner_url'] : '';
			$banner_type  = array_key_exists( 'notification_message', $wps_notification_data[0] ) ? $wps_notification_data[0]['wps_banner_type'] : '';
			update_option( 'wps_wgm_notify_new_banner_id', $banner_id );
			update_option( 'wps_wgm_notify_new_banner_image', $banner_image );
			update_option( 'wps_wgm_notify_new_banner_url', $banner_url );

			if ( 'regular' == $banner_type ) {
				update_option( 'wps_wgm_notify_hide_baneer_notification', 0 );
			}
		}
	}

	/**
	 * This function is used to get notification data from server.
	 *
	 * @since    2.0.0
	 * @author WP Swings <webmaster@wpswings.com>
	 * @link https://www.wpswings.com/
	 */
	public function wps_sfw_get_update_notification_data() {
		$wps_notification_data = array();
		$url                   = 'https://demo.wpswings.com/client-notification/woo-gift-cards-lite/wps-client-notify.php';
		$attr                  = array(
			'action'         => 'wps_notification_fetch',
			'plugin_version' => SUBSCRIPTIONS_FOR_WOOCOMMERCE_VERSION,
		);
		$query                 = esc_url_raw( add_query_arg( $attr, $url ) );
		$response              = wp_remote_get(
			$query,
			array(
				'timeout'   => 20,
				'sslverify' => false,
			)
		);

		if ( is_wp_error( $response ) ) {
			$error_message = $response->get_error_message();
			echo '<p><strong>Something went wrong: ' . esc_html( stripslashes( $error_message ) ) . '</strong></p>';
		} else {
			$wps_notification_data = json_decode( wp_remote_retrieve_body( $response ), true );
		}
		return $wps_notification_data;
	}

	/**
	 * Ajax callback to hide banner image.
	 *
	 * @return void
	 */
	public function wps_sfw_dismiss_notice_banner_callback() {
		if ( isset( $_REQUEST['wps_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['wps_nonce'] ) ), 'wps-sfw-verify-notice-nonce' ) ) {

			$banner_id = get_option( 'wps_wgm_notify_new_banner_id', false );

			if ( isset( $banner_id ) && '' != $banner_id ) {
				update_option( 'wps_wgm_notify_hide_baneer_notification', $banner_id );
			}
			wp_send_json_success();
		}
	}

	/**
	 * Show the dismissible membership feature banner on the plugin page.
	 *
	 * @since 2.0.0
	 */
	public function wps_sfw_membership_feature_notice() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown
			return;
		}

		if ( get_user_meta( get_current_user_id(), 'wps_sfw_membership_feature_notice_dismissed', true ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$wps_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$wps_tab  = isset( $_GET['sfw_tab'] ) ? sanitize_key( wp_unslash( $_GET['sfw_tab'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// Plugin page only, and not on the membership tab it links to.
		if ( 'subscriptions_for_woocommerce_menu' !== $wps_page || 'wps-membership-manage' === $wps_tab ) {
			return;
		}

		$wps_manage_url  = admin_url(
			'admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=wps-membership-manage&wps_mem_tab=plans'
		);
		$wps_dismiss_url = wp_nonce_url(
			add_query_arg( 'wps_sfw_dismiss_membership_notice', '1' ),
			'wps_sfw_dismiss_membership_notice'
		);
		?>
		<div class="notice wps-sfw-mem-banner">
			<span class="wps-sfw-mem-banner__badge">
				<?php esc_html_e( 'NEW', 'subscriptions-for-woocommerce' ); ?>
			</span>
			<div class="wps-sfw-mem-banner__body">
				<strong class="wps-sfw-mem-banner__title">
					<?php esc_html_e( 'Membership is now built into Subscriptions for WooCommerce', 'subscriptions-for-woocommerce' ); ?>
				</strong>
				<span class="wps-sfw-mem-banner__text">
					<?php esc_html_e( 'Create membership plans, manage members, and restrict content right from your subscriptions dashboard.', 'subscriptions-for-woocommerce' ); ?>
				</span>
			</div>
			<a class="wps-sfw-mem-banner__cta" href="<?php echo esc_url( $wps_manage_url ); ?>">
				<?php esc_html_e( 'Manage Membership', 'subscriptions-for-woocommerce' ); ?>
			</a>
			<a class="wps-sfw-mem-banner__dismiss" href="<?php echo esc_url( $wps_dismiss_url ); ?>">
				<?php esc_html_e( 'Dismiss', 'subscriptions-for-woocommerce' ); ?>
			</a>
		</div>
		<?php
	}

	/**
	 * Save dismissal of the membership feature banner.
	 *
	 * @since 2.0.0
	 */
	public function wps_sfw_dismiss_membership_feature_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['wps_sfw_dismiss_membership_notice'] ) ) {
			return;
		}

		$wps_nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $wps_nonce, 'wps_sfw_dismiss_membership_notice' ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown
			return;
		}

		update_user_meta( get_current_user_id(), 'wps_sfw_membership_feature_notice_dismissed', 1 );

		wp_safe_redirect( remove_query_arg( array( 'wps_sfw_dismiss_membership_notice', '_wpnonce' ) ) );
		exit;
	}

	/**
	 * Api settings fields.
	 *
	 * @since    1.0.0
	 * @param array $wsp_subscription_box_settings Api fields.
	 */
	public function wps_sfw_subscription_box_settings_fields( $wsp_subscription_box_settings ) {

		$is_pro        = false;
		$is_pro        = apply_filters( 'wsp_sfw_check_pro_plugin', $is_pro );
		$pro_group_tag = '';
		if ( ! $is_pro ) {
				$pro_group_tag = 'wps_pro_settings_tag';
		}
		$wsp_subscription_box_settings = array(
			array(
				'type'        => 'section',
				'id'          => 'wps_sfw_section_subscription_box_status',
				'eyebrow'     => __( 'Master Control', 'subscriptions-for-woocommerce' ),
				'title'       => __( 'Subscription Box Status', 'subscriptions-for-woocommerce' ),
				'description' => __( 'Enable bundled subscription-box products and control their storefront behavior.', 'subscriptions-for-woocommerce' ),
			),
			array(
				'title'                 => __( 'Enable Subscription Box Feature', 'subscriptions-for-woocommerce' ),
				'type'                  => 'radio-switch',
				'description'           => __( 'Enable this to Create and Sell Subscription Box', 'subscriptions-for-woocommerce' ),
				'subtitle'              => __( 'Turn this on to create subscription-box products and sell curated recurring bundles.', 'subscriptions-for-woocommerce' ),
				'id'                    => 'wsp_enable_subscription_box_features',
				'value'                 => get_option( 'wsp_enable_subscription_box_features' ),
				'class'                 => 'wsp-radio-switch-class',
				'toggle_label_active'   => __( 'Enabled', 'subscriptions-for-woocommerce' ),
				'toggle_label_inactive' => __( 'Disabled', 'subscriptions-for-woocommerce' ),
				'toggle_state_active'   => __( 'Subscription box products can now be configured and sold in your catalog.', 'subscriptions-for-woocommerce' ),
				'toggle_state_inactive' => __( 'Subscription box controls remain unavailable until this feature is enabled.', 'subscriptions-for-woocommerce' ),
			),
			array(
				'type'        => 'section',
				'id'          => 'wps_sfw_section_subscription_box_labels',
				'eyebrow'     => __( 'Storefront Labels', 'subscriptions-for-woocommerce' ),
				'title'       => __( 'Button Text', 'subscriptions-for-woocommerce' ),
				'description' => __( 'Control the copy customers see when purchasing subscription-box products.', 'subscriptions-for-woocommerce' ),
			),
			array(
				'title'       => __( 'Add To Cart Text For Subscription Box', 'subscriptions-for-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Use this option to change add to cart button text For Subscription Box Product.', 'subscriptions-for-woocommerce' ),
				'subtitle'    => __( 'Shown on subscription-box product pages in place of the default add to cart label.', 'subscriptions-for-woocommerce' ),
				'id'          => 'wps_sfw_subscription_box_add_to_cart_text',
				'value'       => get_option( 'wps_sfw_subscription_box_add_to_cart_text', '' ),
				'class'       => 'sfw-text-class',
				'placeholder' => __( 'Subscription Box Add to cart button text', 'subscriptions-for-woocommerce' ),
			),
			array(
				'title'       => __( 'Place Order Text For Subscription Box', 'subscriptions-for-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Use this option to change place order button text For Subscription Box Product.', 'subscriptions-for-woocommerce' ),
				'subtitle'    => __( 'Shown on checkout when the cart contains a subscription-box item.', 'subscriptions-for-woocommerce' ),
				'id'          => 'wps_sfw_subscription_box_place_order_button_text',
				'value'       => get_option( 'wps_sfw_subscription_box_place_order_button_text', '' ),
				'class'       => 'sfw-text-class',
				'placeholder' => __( 'Subscription Box Place order button text', 'subscriptions-for-woocommerce' ),
			),

			array(
				'name'  => __( 'To Create Multiple Subscription Box Feature Need Use Pro Version', 'subscriptions-for-woocommerce' ),
				'type'  => 'information',
				'id'    => 'wsp_enable_subscription_box_muti_features',
				'class' => 'wsp-sfw_information-class ' . $pro_group_tag,

			),

			array(
				'type'        => 'button',
				'id'          => 'wps_sfw_save_subscription_box_settings',
				'button_text' => esc_html__( 'Save Settings', 'subscriptions-for-woocommerce' ),
				'class'       => 'sfw-button-class',
			),
		);

		return $wsp_subscription_box_settings;
	}

	/**
	 * This function is used to add subscription box product type in inventory tab.
	 *
	 * @param array $tabs as tabs.
	 * @return $tabs .
	 */
	public function wps_sfw_subscription_box_product_data_tabs( $tabs ) {
		$tabs['inventory']['class'][] = 'show_if_subscription_box';
		return $tabs;
	}


	/**
	 * Register Subscription box product type in product dropdown.
	 *
	 * @param array $types as type.
	 * @return array
	 */
	public function wsp_register_subscription_box_product_type( $types ) {
		$enable_subscription_box = get_option( 'wsp_enable_subscription_box_features' );
		if ( 'on' == $enable_subscription_box ) {
			$types['subscription_box'] = esc_html__( 'Subscription Box', 'subscriptions-for-woocommerce' );
		}
		return $types;
	}




	/**
	 * This function is used to add subscription box settings for product.
	 *
	 * @name wps_sfw_custom_product_tab_for_subscription
	 * @since    1.0.0
	 * @param    Array $tabs Products tabs array.
	 * @return   Array  $tabs
	 */
	public function wps_sfw_custom_product_tab_for_subscription_box( $tabs ) {

		$tabs['wps_sfw_subscription_box_product'] = array(
			'label'    => __( 'Subscription Box Settings', 'subscriptions-for-woocommerce' ),
			'target'   => 'wps_subscription_box_product_target_section',
			'class'    => '',
			'priority' => 80,
		);

		return $tabs;
	}

	/**
	 * Function to show subscription box html.
	 *
	 * @return void
	 */
	public function wps_sfw_custom_product_fields_for_subscription_box() {
		global $post;
		$post_id = $post->ID;

		$wps_sfw_subscription_box_number = wps_sfw_get_meta_data( $post_id, 'wps_sfw_subscription_number', true );
		if ( empty( $wps_sfw_subscription_box_number ) ) {
			$wps_sfw_subscription_box_number = 1;
		}
		$wps_sfw_subscription_box_interval = wps_sfw_get_meta_data( $post_id, 'wps_sfw_subscription_interval', true );
		if ( empty( $wps_sfw_subscription_box_interval ) ) {
			$wps_sfw_subscription_box_interval = 'day';
		}

		$wps_sfw_subscription_box_expiry_number   = wps_sfw_get_meta_data( $post_id, 'wps_sfw_subscription_expiry_number', true );
		$wps_sfw_subscription_box_expiry_interval = wps_sfw_get_meta_data( $post_id, 'wps_sfw_subscription_expiry_interval', true );

		$wps_sfw_subscription_box_price = wps_sfw_get_meta_data( $post_id, 'wps_sfw_subscription_box_price', true );

		$wps_sfw_subscription_box_categories = wps_sfw_get_meta_data( $post_id, 'wps_sfw_subscription_box_categories', true );

		$wps_sfw_manage_subscription_box_price = wps_sfw_get_meta_data( $post_id, 'wps_sfw_manage_subscription_box_price', true );

		// Ensure it's an array.
		$wps_sfw_subscription_box_categories = is_array( $wps_sfw_subscription_box_categories ) ? $wps_sfw_subscription_box_categories : array();

		$selected_category_ids = array();

		// Convert slugs to term IDs.
		if ( ! empty( $wps_sfw_subscription_box_categories ) ) {
			foreach ( $wps_sfw_subscription_box_categories as $slug ) {
				$term = get_term_by( 'slug', $slug, 'product_cat' );
				if ( $term ) {
					$selected_category_ids[] = $term->name; // Store term IDs.
				}
			}
		}

		$is_pro = false;
		$is_pro = apply_filters( 'wsp_sfw_check_pro_plugin', $is_pro );
		if ( ! $is_pro ) {
				$pro_group_tag = 'wps_pro_settings';
		}
		?>
		<div id="wps_subscription_box_product_target_section" class="panel woocommerce_options_panel hidden">

			<p class="wps_sfw_setup-box-ttile"><strong><?php esc_html_e( 'Subscriptions Setting For Box', 'subscriptions-for-woocommerce' ); ?></strong></p>
			<div class="wps_sfw_subscription_box_wrap">
				<div class="wps_sfw_step_card">
					<p class="form-field wps_sfw_subscription_box_price_field ">
							<label for="wps_sfw_subscription_box_price">
							<?php esc_html_e( 'Subscriptions Box Price', 'subscriptions-for-woocommerce' ); ?>
							</label>
							<input type="number" class="short wc_input_number"  min="1" step="any" name="wps_sfw_subscription_box_price" id="wps_sfw_subscription_box_price" value="<?php echo esc_attr( $wps_sfw_subscription_box_price ); ?>" placeholder="<?php esc_html_e( 'Enter subscription Box price', 'subscriptions-for-woocommerce' ); ?>"> 
						
					</p>
					<p class="form-field wps_sfw_manage_subscription_box_price_field wps_sfw_subscription_box_price_field_pro <?php echo esc_attr( $pro_group_tag ); ?>">
						<label for="wps_sfw_manage_subscription_box_price"><?php esc_html_e( 'Manage subscription box Price through all selected products', 'subscriptions-for-woocommerce' ); ?></label>
						<input type="checkbox" id="wps_sfw_manage_subscription_box_price" name="wps_sfw_manage_subscription_box_price" value="on"  <?php echo esc_attr( ( 'on' === $wps_sfw_manage_subscription_box_price ) ? 'checked' : null ); ?> />
					</p>
					<p class="form-field wps_sfw_subscription_box_number_field ">
						<label for="wps_sfw_subscription_box_number">
						<?php esc_html_e( 'Subscriptions Per Interval', 'subscriptions-for-woocommerce' ); ?>
						</label>
						<input type="number" class="short wc_input_number"  min="1" required name="wps_sfw_subscription_box_number" id="wps_sfw_subscription_box_number" value="<?php echo esc_attr( $wps_sfw_subscription_box_number ); ?>" placeholder="<?php esc_html_e( 'Enter subscription interval', 'subscriptions-for-woocommerce' ); ?>"> 
						<select id="wps_sfw_subscription_box_interval" name="wps_sfw_subscription_box_interval" class="wps_sfw_subscription_box_interval" >
							<?php foreach ( wps_sfw_subscription_period() as $value => $label ) { ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $wps_sfw_subscription_box_interval, true ); ?>><?php echo esc_html( $label ); ?></option>
							<?php } ?>
							</select>
					<?php
						$description_text = __( 'Choose the subscriptions time interval for the product "for example 10 days"', 'subscriptions-for-woocommerce' );
						echo wp_kses_post( wc_help_tip( $description_text ) ); // WPCS: XSS ok.
					?>
					</p>
					<p class="form-field wps_sfw_subscription_box_expiry_field ">
						<label for="wps_sfw_subscription_box_expiry_number">
						<?php esc_html_e( 'Subscriptions Expiry Interval', 'subscriptions-for-woocommerce' ); ?>
						</label>
						<input type="number" class="short wc_input_number"  min="1" name="wps_sfw_subscription_box_expiry_number" id="wps_sfw_subscription_box_expiry_number" value="<?php echo esc_attr( $wps_sfw_subscription_box_expiry_number ); ?>" placeholder="<?php esc_html_e( 'Enter subscription expiry', 'subscriptions-for-woocommerce' ); ?>"> 
						<select id="wps_sfw_subscription_box_expiry_interval" name="wps_sfw_subscription_box_expiry_interval" class="wps_sfw_subscription_box_expiry_interval" >
							<?php foreach ( wps_sfw_subscription_expiry_period( $wps_sfw_subscription_box_interval ) as $value => $label ) { ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $wps_sfw_subscription_box_expiry_interval, true ); ?>><?php echo esc_html( $label ); ?></option>
							<?php } ?>
							</select>
					<?php
						$description_text = __( 'Choose the subscriptions expiry time interval for the product "leave empty for unlimited"', 'subscriptions-for-woocommerce' );
						echo wp_kses_post( wc_help_tip( $description_text ) ); // WPCS: XSS ok.
					?>
					</p>
				</div>
			</div>

			<p class="wps_sfw_setup-box-ttile"><strong><?php esc_html_e( 'Setup For Subscription Box', 'subscriptions-for-woocommerce' ); ?></strong></p>
			
			<!-- subscription box setup modification -->
			<?php
				$step_settings = get_post_meta( $post->ID, 'wps_sfw_step_settings', true );
				$step_settings = is_array( $step_settings ) ? $step_settings : array();

				// Fallback/migration: if you still have old single fields, turn them into step1 once.
			if ( empty( $step_settings ) ) {
				$old_type       = get_post_meta( $post->ID, 'wps_sfw_subscription_box_setup', true );
				$old_label      = get_post_meta( $post->ID, 'wps_sfw_subscription_box_step_label', true );
				$old_products   = (array) get_post_meta( $post->ID, 'wps_sfw_subscription_box_products', true );
				$old_categories = (array) get_post_meta( $post->ID, 'wps_sfw_subscription_box_categories', true );

				if ( $old_type || $old_label || $old_products || $old_categories ) {
					$step_settings = array(
						'step1' => array(
							'type'         => $old_type ? $old_type : 'specific_products',
							'product_ids'  => array_map( 'absint', $old_products ),
							'category_ids' => array_map( 'absint', $old_categories ),
							'label'        => $old_label ? $old_label : '',

						),
					);
				}
			}

				// If still empty, start with one blank step1.
			if ( empty( $step_settings ) ) {
				$step_settings = array(
					'step1' => array(
						'type'         => 'specific_products',
						'product_ids'  => array(),
						'category_ids' => array(),
						'label'        => '',
						'min_num'      => 1,
						'max_num'      => 1,
					),
				);
			}
			?>
				<div class="wps_sfw_steps_wrap" id="wps_sfw_steps_wrap">
					<?php

					foreach ( $step_settings as $step_key => $step ) :
						$type                                = isset( $step['type'] ) ? $step['type'] : 'specific_products';
						$product_ids                         = isset( $step['product_ids'] ) ? (array) $step['product_ids'] : array();
						$category_ids                        = isset( $step['category_ids'] ) ? (array) $step['category_ids'] : array();
						$label                               = isset( $step['label'] ) ? $step['label'] : 'step1';
						$wps_sfw_subscription_box_min_number = isset( $step['min_num'] ) ? $step['min_num'] : '';

						$wps_sfw_subscription_box_max_number = isset( $step['max_num'] ) ? $step['max_num'] : '';

						if ( ! empty( $category_ids ) ) {
							foreach ( $category_ids as $slug ) {
								$term = get_term_by( 'id', $slug, 'product_cat' );
								if ( $term ) {
									$category_ids[] = $term->id; // Store term IDs.
								}
							}
						}

						if ( ! $is_pro && 'step1' !== $step_key ) {
							continue;
						}

						?>
					<div class="wps_sfw_step_card" data-step="<?php echo esc_attr( $step_key ); ?>" >
					<div class="wps_sfw_step_header">
						<strong><?php echo esc_attr( $label ); ?></strong>
						<?php
						if ( 'step1' !== $step_key ) {
							?>
						<button type="button" class="button button-link-delete wps_sfw_remove_step">Remove</button>
							<?php
						}
						?>
					</div>

						<p class="form-field">
							<label><strong><?php esc_html_e( 'Box Step Label', 'subscriptions-for-woocommerce' ); ?></strong></label>
							<input type="text"
								name="wps_sfw_steps[<?php echo esc_attr( $step_key ); ?>][label]"
								value="<?php echo esc_attr( $label ); ?>"
								class="short"
								placeholder="<?php esc_attr_e( 'Enter step label', 'subscriptions-for-woocommerce' ); ?>">
						</p>

						<p class="form-field">
							<label for="wps_sfw_type_<?php echo esc_attr( $step_key ); ?>">
								<?php esc_html_e( 'Apply Subscription Box To', 'subscriptions-for-woocommerce' ); ?>
							</label>
							<select id="wps_sfw_type_<?php echo esc_attr( $step_key ); ?>"
									class="wps_sfw_step_type"
									name="wps_sfw_steps[<?php echo esc_attr( $step_key ); ?>][type]">
								<option value="specific_products" <?php selected( $type, 'specific_products' ); ?>>
									<?php esc_html_e( 'Specific Products', 'subscriptions-for-woocommerce' ); ?>
								</option>
								<option value="specific_categories" <?php selected( $type, 'specific_categories' ); ?>>
									<?php esc_html_e( 'Specific Categories', 'subscriptions-for-woocommerce' ); ?>
								</option>
							</select>
						</p>

						<p class="form-field wps_sfw_products_field" style="<?php echo 'specific_products' === $type ? '' : 'display:none;'; ?>">
							<label for="wps_sfw_products_<?php echo esc_attr( $step_key ); ?>">
								<?php esc_html_e( 'Select Products', 'subscriptions-for-woocommerce' ); ?>
							</label>
							<select id="wps_sfw_products_<?php echo esc_attr( $step_key ); ?>"
									name="wps_sfw_steps[<?php echo esc_attr( $step_key ); ?>][product_ids][]"
									class="wc-product-search"
									multiple="multiple"
									style="width:100%;"
									data-placeholder="<?php esc_attr_e( 'Search for a product…', 'subscriptions-for-woocommerce' ); ?>"
									data-action="woocommerce_json_search_products_and_variations">
								<?php $this->wps_sfw_admin_render_product_options( $product_ids ); ?>
							</select>
						</p>

						<p class="form-field wps_sfw_categories_field" style="<?php echo 'specific_categories' === $type ? '' : 'display:none;'; ?>">
							<label for="wps_sfw_categories_<?php echo esc_attr( $step_key ); ?>">
								<?php esc_html_e( 'Select Categories', 'subscriptions-for-woocommerce' ); ?>
							</label>
							<select id="wps_sfw_categories_<?php echo esc_attr( $step_key ); ?>"
									name="wps_sfw_steps[<?php echo esc_attr( $step_key ); ?>][category_ids][]"
									class="wc-category-search"
									multiple="multiple"
									style="width:100%;"
									data-placeholder="<?php esc_attr_e( 'Search for categories…', 'subscriptions-for-woocommerce' ); ?>"
									data-action="woocommerce_json_search_categories">
								<?php $this->wps_sfw_admin_render_cat_options( $category_ids ); ?>
							</select>
						</p>

						<p class="form-field wps_sfw_subscription_box_min_number_field <?php echo esc_attr( $pro_group_tag ); ?>">
							<label for="wps_sfw_subscription_box_min_number_<?php echo esc_attr( $step_key ); ?>">
								<?php esc_html_e( 'Minimum Number of Product Allow in this step', 'subscriptions-for-woocommerce' ); ?>
							</label>
								<input type="number" class="short wc_input_number"  min="1" name="wps_sfw_steps[<?php echo esc_attr( $step_key ); ?>][min_num]" id="wps_sfw_subscription_box_min_number_<?php echo esc_attr( $step_key ); ?>" value="<?php echo esc_attr( $wps_sfw_subscription_box_min_number ); ?>" placeholder="<?php esc_html_e( 'Enter minimum number', 'subscriptions-for-woocommerce' ); ?>">	 
						</p>
						<p class="form-field wps_sfw_subscription_box_max_number_field <?php echo esc_attr( $pro_group_tag ); ?>">
							<label for="wps_sfw_subscription_box_max_number_<?php echo esc_attr( $step_key ); ?>">
								<?php esc_html_e( 'Maximum Number of Product Allow in this step', 'subscriptions-for-woocommerce' ); ?>
							</label>
								<input type="number" class="short wc_input_number"  min="1" name="wps_sfw_steps[<?php echo esc_attr( $step_key ); ?>][max_num]" id="wps_sfw_subscription_box_max_number_<?php echo esc_attr( $step_key ); ?>" value="<?php echo esc_attr( $wps_sfw_subscription_box_max_number ); ?>" placeholder="<?php esc_html_e( 'Enter maximum number', 'subscriptions-for-woocommerce' ); ?>">

						</p>
					</div>
						<?php
					endforeach;

					?>
				</div>

				<div class="form-field wps_sfw_subscription_box_add_step_field_pro <?php echo esc_attr( $pro_group_tag ); ?>">
					<button type="button" class="button button-secondary" id="wps_sfw_add_step">
						+ <?php esc_html_e( 'Add Step', 'subscriptions-for-woocommerce' ); ?>
					</button>
				</div>

				<?php do_action( 'wps_sfw_after_subscription_box_steps' ); ?>
			
			<!-- subscription box setup modification -->
				<!-- pro popup -->
					<div class="wps_sfw_lite_go_pro_popup_wrap ">
							<!-- Go pro popup main start. -->
							<div class="wps_wsfw_popup_shadow"></div>
							<div class="wps_sfw_lite_go_pro_popup">
								<!-- Main heading. -->
								<div class="wps_sfw_lite_go_pro_popup_head">
									<h2><?php esc_html_e( 'Upgrade To Subscription For WooCommerce Pro', 'subscriptions-for-woocommerce' ); ?></h2>
									<!-- Close button. -->
									<a href="javascript:void(0)" class="wps_sfw_lite_go_pro_popup_close">
										<span>×</span>
									</a>
								</div>  

								<!-- Notice icon. -->
								<div class="wps_sfw_lite_go_pro_popup_head"><img class="wps_go_pro_images" src="<?php echo esc_attr( SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'admin/images/go-pro.png' ); ?>">
								</div>
								
									
								<!-- Notice. -->
								<div class="wps_sfw_lite_go_pro_popup_content">
									<p class="wps_sfw_lite_go_pro_popup_text">
									<?php
									esc_html_e(
										'Subscriptions for WooCommerce Pro plugin add a recurring business model to your online store, allowing you to provide subscription-based products & services with simple and variable options',
										'subscriptions-for-woocommerce'
									)
									?>
												</p>
										
									</div>

								<!-- Go pro button. -->
								<div class="wps_sfw_lite_go_pro_popup_button">
									<a class="button wps_ubo_lite_overview_go_pro_button" target="_blank" href="https://wpswings.com/product/subscriptions-for-woocommerce-pro?utm_source=wpswings-subs-pro&utm_medium=subs-org-backend&utm_campaign=go-pro">	<?php esc_html_e( 'Upgrade', 'subscriptions-for-woocommerce' ); ?> 
								<span class="dashicons dashicons-arrow-right-alt"></span></a>
								</div>
							</div>
					</div>
				<!-- Go pro popup main end. -->
				
			</p>
			<?php
			wp_nonce_field( 'wps_sfw_edit_nonce', 'wps_sfw_edit_nonce_filed' );
			// Add filed on product edit page.
			do_action( 'wps_sfw_subscription_box_product_edit_field', $post_id );

			?>
		</div>
		<?php
	}

	/**
	 * Helper for printing product options preselected (product).
	 *
	 * @param array $ids as product ids.
	 * @return void
	 */
	public function wps_sfw_admin_render_product_options( $ids ) {
		if ( empty( $ids ) ) {
			return;
		}
		foreach ( $ids as $pid ) {
			$product = wc_get_product( $pid );
			if ( $product ) {
				echo '<option value="' . esc_attr( $pid ) . '" selected>' . esc_html( $product->get_formatted_name() ) . '</option>';
			}
		}
	}

	/**
	 * Helper for printing category options preselected (product_cat).
	 *
	 * @param array $term_ids as term ids.
	 * @return void
	 */
	public function wps_sfw_admin_render_cat_options( $term_ids ) {
		if ( empty( $term_ids ) ) {
			return;
		}

		foreach ( $term_ids as $t ) {
			echo '<option value="' . esc_attr( $t ) . '" selected>' . esc_html( $t ) . '</option>';
		}
	}


	/**
	 * Function to save subscription box settings.
	 *
	 * @param int    $post_id as post id.
	 * @param object $post as post.
	 * @return void
	 */
	public function wps_sfw_save_subscription_box_data_for_subscription( $post_id, $post ) {
		if ( ! isset( $_POST['wps_sfw_edit_nonce_filed'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wps_sfw_edit_nonce_filed'] ) ), 'wps_sfw_edit_nonce' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			return;
		}
		$product      = wc_get_product( $post_id );
		$product_type = isset( $_POST['product-type'] ) ? sanitize_text_field( wp_unslash( $_POST['product-type'] ) ) : '';

		if ( 'subscription_box' == $product_type ) {

			$wps_sfw_subscription_box_price = isset( $_POST['wps_sfw_subscription_box_price'] ) ? sanitize_text_field( wp_unslash( $_POST['wps_sfw_subscription_box_price'] ) ) : '';

			$wps_sfw_subscription_box_number = isset( $_POST['wps_sfw_subscription_box_number'] ) ? sanitize_text_field( wp_unslash( $_POST['wps_sfw_subscription_box_number'] ) ) : '';

			$wps_sfw_subscription_box_interval = isset( $_POST['wps_sfw_subscription_box_interval'] ) ? sanitize_text_field( wp_unslash( $_POST['wps_sfw_subscription_box_interval'] ) ) : '';

			$wps_sfw_subscription_box_expiry_number = isset( $_POST['wps_sfw_subscription_box_expiry_number'] ) ? sanitize_text_field( wp_unslash( $_POST['wps_sfw_subscription_box_expiry_number'] ) ) : '';

			$wps_sfw_subscription_box_expiry_interval = isset( $_POST['wps_sfw_subscription_box_expiry_interval'] ) ? sanitize_text_field( wp_unslash( $_POST['wps_sfw_subscription_box_expiry_interval'] ) ) : '';

			$wps_sfw_manage_subscription_box_price = isset( $_POST['wps_sfw_manage_subscription_box_price'] ) ? sanitize_text_field( wp_unslash( $_POST['wps_sfw_manage_subscription_box_price'] ) ) : '';

			wps_sfw_update_meta_data( $post_id, 'wps_sfw_subscription_box_price', $wps_sfw_subscription_box_price );
			wps_sfw_update_meta_data( $post_id, '_price', $wps_sfw_subscription_box_price );

			wps_sfw_update_meta_data( $post_id, 'wps_sfw_subscription_number', $wps_sfw_subscription_box_number );
			wps_sfw_update_meta_data( $post_id, 'wps_sfw_subscription_interval', $wps_sfw_subscription_box_interval );
			wps_sfw_update_meta_data( $post_id, 'wps_sfw_subscription_expiry_number', $wps_sfw_subscription_box_expiry_number );
			wps_sfw_update_meta_data( $post_id, 'wps_sfw_subscription_expiry_interval', $wps_sfw_subscription_box_expiry_interval );

			// modification.

				$clean_steps = array();
			if ( ! empty( $_POST['wps_sfw_steps'] ) && is_array( $_POST['wps_sfw_steps'] ) ) {

				$raw = wp_unslash( $_POST['wps_sfw_steps'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each element is sanitized individually below (sanitize_text_field/absint per field).

				// Keep DOM order (step1, step2, ...), even if keys come jumbled.
				uksort(
					$raw,
					function ( $a, $b ) {
						$ia = (int) preg_replace( '/\D+/', '', (string) $a );
						$ib = (int) preg_replace( '/\D+/', '', (string) $b );
						return $ia <=> $ib;
					}
				);

				$i = 1;
				foreach ( $raw as $step ) {

					$type = isset( $step['type'] ) ? sanitize_text_field( $step['type'] ) : 'specific_products';
					if ( ! in_array( $type, array( 'specific_products', 'specific_categories' ), true ) ) {
						$type = 'specific_products';
					}

					$label   = isset( $step['label'] ) ? sanitize_text_field( $step['label'] ) : '';
					$min_val = isset( $step['min_num'] ) ? $step['min_num'] : '';
					$max_val = isset( $step['max_num'] ) ? $step['max_num'] : '';

					$product_ids  = array();
					$category_ids = array();

					if ( ! empty( $step['product_ids'] ) ) {
						$product_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $step['product_ids'] ) ) ) );
					}
					if ( ! empty( $step['category_ids'] ) ) {
						$category_ids = $step['category_ids'];
					}

					// Only persist meaningful steps.
					if ( '' === $label && empty( $product_ids ) && empty( $category_ids ) ) {
						continue;
					}

					// Keep only the relevant IDs for the chosen type.
					if ( 'specific_products' === $type ) {
						$category_ids = array();
					} else {
						$product_ids = array();
					}

					$clean_steps[ 'step' . ( $i++ ) ] = array(
						'type'         => $type,
						'product_ids'  => $product_ids,
						'category_ids' => $category_ids,
						'label'        => $label,
						'min_num'      => $min_val,
						'max_num'      => $max_val,

					);
				}
			}

				wps_sfw_update_meta_data( $post_id, 'wps_sfw_step_settings', $clean_steps );

			// modification.

			if ( 'on' == $wps_sfw_manage_subscription_box_price ) {
				wps_sfw_update_meta_data( $post_id, 'wps_sfw_manage_subscription_box_price', $wps_sfw_manage_subscription_box_price );
			} else {
				wps_sfw_update_meta_data( $post_id, 'wps_sfw_manage_subscription_box_price', '' );
			}

			if ( ! get_option( 'wps_sfw_first_subscription_box_id', false ) ) {
				update_option( 'wps_sfw_first_subscription_box_id', $post_id );
			}
		}
	}

	/**
	 * This function is used to cancel susbcription.
	 *
	 * @name wps_sfw_admin_reactivate_onhold_susbcription
	 * @since 1.0.0
	 */
	public function wps_sfw_admin_reactivate_onhold_susbcription() {

		$wps_pause_nonce = isset( $_GET['wps_sfw_pause_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['wps_sfw_pause_nonce'] ) ) : '';
		if ( isset( $_GET['wps_subscription_status_admin_reactivate'] ) && isset( $_GET['wps_subscription_id'] ) && wp_verify_nonce( $wps_pause_nonce, sanitize_text_field( wp_unslash( $_GET['wps_subscription_id'] ) ) . sanitize_text_field( wp_unslash( $_GET['wps_subscription_status_admin_reactivate'] ) ) ) && current_user_can( 'manage_woocommerce' ) ) {
			$wps_status          = sanitize_text_field( wp_unslash( $_GET['wps_subscription_status_admin_reactivate'] ) );
			$wps_subscription_id = sanitize_text_field( wp_unslash( $_GET['wps_subscription_id'] ) );
			if ( wps_sfw_check_valid_subscription( $wps_subscription_id ) ) {
				// reactivate subscription.

				if ( 'on-hold' == $wps_status ) {
					wps_sfw_update_meta_data( $wps_subscription_id, 'wps_subscription_status', 'active' );
					wps_sfw_send_email_for_active_susbcription( $wps_subscription_id );
				}
				$redirect_url = admin_url() . 'admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=subscriptions-for-woocommerce-subscriptions-table';
				wp_safe_redirect( $redirect_url );
				exit;
			}
		}
	}

	/**
	 * Add 'Subscription Support' column on payment gateways page.
	 *
	 * @param mixed $default_columns default_columns.
	 * @since 3.5.0
	 */
	public function wps_sfw_subscription_support_in_payment_gateway( $default_columns ) {
		$new_column['wps_sub_renewal'] = esc_html__( 'Subscription And Renewal Supported', 'subscriptions-for-woocommerce' );
		// Place at second last position.
		$position        = count( $default_columns ) - 1;
		$default_columns = array_slice( $default_columns, 0, $position, true ) + $new_column + array_slice( $default_columns, $position, count( $default_columns ) - $position, true );
		return $default_columns;
	}

	/**
	 * 'Subscription Support' content on payment gateways page.
	 *
	 * @param mixed $gateway gateway.
	 * @since 3.5.0
	 */
	public function wps_sfw_subscription_content_in_payment_gateway( $gateway ) {

		$is_pro = false;
		$is_pro = apply_filters( 'wsp_sfw_check_pro_plugin', $is_pro );

		echo '<td class="wps_subs_renewal_supported">';

		if ( $is_pro ) {
			if ( 'stripe' === $gateway->id || 'wps_paypal' === $gateway->id || 'payfast' === $gateway->id || 'amazon_payments_advanced' === $gateway->id || 'woocommerce_payments' === $gateway->id || 'ppcp-gateway' === $gateway->id || 'authnet' === $gateway->id || 'braintree_credit_card' === $gateway->id || 'eway' === $gateway->id || 'mollie_wc_gateway_' === $gateway->id || 'mollie_stand_in' === $gateway->id || 'multisafepay_' === $gateway->id || 'payhere' === $gateway->id || 'stripe_' === $gateway->id || 'wps_paypal_subscription' === $gateway->id ) {
				echo '<span class="status-enabled">' . esc_html__( 'Yes', 'subscriptions-for-woocommerce' ) . '</span>';
			} else {
				echo '<span class="status-disabled">' . esc_html__( 'No', 'subscriptions-for-woocommerce' ) . '</span>';
			}
		} elseif ( 'stripe' === $gateway->id || 'wps_paypal' === $gateway->id || 'payfast' === $gateway->id || 'amazon_payments_advanced' === $gateway->id ) {
				echo '<span class="status-enabled">' . esc_html__( 'Yes', 'subscriptions-for-woocommerce' ) . '</span>';
		} else {
			echo '<span class="status-disabled">' . esc_html__( 'No', 'subscriptions-for-woocommerce' ) . '</span>';
		}
		echo '</td>';
	}

	/**
	 * Add 'Contains Subscription' column on orders page.
	 *
	 * @param mixed $columns columns.
	 * @since 3.5.0
	 */
	public function wps_sfw_add_contains_subscription_column( $columns ) {

		$new_columns = array();

		foreach ( $columns as $key => $label ) {

			$new_columns[ $key ] = $label;

			// Add column AFTER order status.
			if ( 'order_status' === $key ) {
				$new_columns['wps_sfw_contains_subscription'] =
					'<span class="dashicons dashicons-controls-repeat tips" data-tip="' .
					esc_attr__( 'Subscription Relationship', 'subscriptions-for-woocommerce' ) .
					'"></span>';
			}
		}

		return $new_columns;
	}

	/**
	 * Add "Retry Renewal Payment" to the WooCommerce order actions dropdown
	 * for failed renewal orders.
	 *
	 * @param array    $actions Existing order actions.
	 * @param WC_Order $order   The current order.
	 * @return array
	 */
	public function wps_sfw_add_retry_payment_order_action( $actions, $order ) {
		$order_id        = $order->get_id();
		$is_renewal      = wps_sfw_get_meta_data( $order_id, 'wps_sfw_renewal_order', true );
		$subscription_id = wps_sfw_get_meta_data( $order_id, 'wps_sfw_subscription', true );
		if ( 'yes' === $is_renewal && $subscription_id && $order->has_status( 'failed' ) ) {
			$actions['wps_sfw_retry_renewal_payment'] = __( 'Retry Renewal Payment', 'subscriptions-for-woocommerce' );
		}
		return $actions;
	}

	/**
	 * Process the "Retry Renewal Payment" order action.
	 *
	 * Resets the order to pending and fires the renewal payment hook so the
	 * gateway can attempt to charge the customer again.
	 *
	 * @param WC_Order $order The order being processed.
	 */
	public function wps_sfw_process_retry_renewal_payment( $order ) {
		$order_id        = $order->get_id();
		$subscription_id = wps_sfw_get_meta_data( $order_id, 'wps_sfw_subscription', true );
		if ( ! $subscription_id ) {
			$order->add_order_note( __( 'Retry failed: no linked subscription found.', 'subscriptions-for-woocommerce' ) );
			return;
		}
		$payment_method = $order->get_payment_method();
		$order->update_status( 'pending', __( 'Retry renewal payment triggered by admin.', 'subscriptions-for-woocommerce' ) );
		do_action( 'wps_sfw_other_payment_gateway_renewal', $order, $subscription_id, $payment_method );
	}

	/**
	 * Add content for 'Contains Subscription' column on orders page.
	 *
	 * @param mixed $column  Column name.
	 * @param mixed $post_id Post ID.
	 * @since 3.5.0
	 */
	public function wps_sfw_add_contains_subscription_column_content( $column, $post_id ) {
		if ( 'wps_sfw_contains_subscription' === $column ) {
			$wps_subscription_id            = wps_sfw_get_meta_data( $post_id, 'wps_subscription_id', true );
			$wps_sfw_order_has_subscription = wps_sfw_get_meta_data( $post_id, 'wps_sfw_order_has_subscription', true );
			$wps_sfw_renewal_order          = wps_sfw_get_meta_data( $post_id, 'wps_sfw_renewal_order', true );
			$wps_sfw_subscription           = wps_sfw_get_meta_data( $post_id, 'wps_sfw_subscription', true );
			if ( $wps_subscription_id && 'yes' == $wps_sfw_order_has_subscription ) {
				echo '<span class="dashicons dashicons-controls-repeat tips" data-tip="' . esc_attr__( 'Parent Order', 'subscriptions-for-woocommerce' ) . '"></span>';

			} elseif ( 'yes' == $wps_sfw_renewal_order && $wps_sfw_subscription ) {
				// Removed: esc_html__( 'Renewal', 'subscriptions-for-woocommerce' ).
				echo '<span class="dashicons dashicons-backup tips" data-tip="' . esc_attr__( 'Renewal Order', 'subscriptions-for-woocommerce' ) . '"></span>';
			} else {
				echo '-';
			}
		}
	}
}
