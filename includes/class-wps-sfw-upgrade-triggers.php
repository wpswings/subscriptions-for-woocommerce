<?php
/**
 * In-context upgrade prompts for Pro-only features.
 *
 * Shown only while WooCommerce Subscriptions Pro is not active.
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
 * Upgrade triggers.
 */
class WPS_SFW_Upgrade_Triggers {

	const UPGRADE_URL = 'https://wpswings.com/product/subscriptions-for-woocommerce-pro';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init() {
		if ( self::is_pro_active() ) {
			return;
		}

		// Variable product trigger.
		add_filter( 'product_type_options', array( $this, 'show_subscription_option_on_variable' ), 20 );
		add_action( 'woocommerce_product_options_general_product_data', array( $this, 'render_variable_product_card' ) );
		add_action( 'woocommerce_process_product_meta', array( $this, 'block_variable_subscription_save' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_product_assets' ) );
	}

	/**
	 * Whether WooCommerce Subscriptions Pro is active.
	 *
	 * @return bool
	 */
	public static function is_pro_active() {
		$active = in_array( 'woocommerce-subscriptions-pro/woocommerce-subscriptions-pro.php', (array) apply_filters( 'active_plugins', get_option( 'active_plugins', array() ) ), true );

		/**
		 * Filter whether Pro counts as active for upgrade prompts.
		 *
		 * @since 3.0.0
		 * @param bool $active Pro active.
		 */
		return (bool) apply_filters( 'wps_sfw_upgrade_triggers_pro_active', $active );
	}

	/**
	 * Pro upgrade URL with campaign tracking.
	 *
	 * @param string $campaign Campaign name.
	 * @return string
	 */
	public static function upgrade_url( $campaign ) {
		return add_query_arg(
			array(
				'utm_source'   => 'wpswings-subs-pro',
				'utm_medium'   => 'subs-org-backend',
				'utm_campaign' => $campaign,
			),
			self::UPGRADE_URL
		);
	}

	/**
	 * Shared "30-day refund" line.
	 *
	 * @return string
	 */
	public static function refund_line() {
		return __( 'Try Pro risk-free: 30-day money-back guarantee, full refund if it is not right for you.', 'subscriptions-for-woocommerce' );
	}

	/**
	 * Show the "Subscription" product option on variable products too, so the
	 * upgrade card can be offered when it is ticked.
	 *
	 * @param array $options Product type options.
	 * @return array
	 */
	public function show_subscription_option_on_variable( $options ) {
		if ( isset( $options['wps_sfw_product']['wrapper_class'] ) && false === strpos( $options['wps_sfw_product']['wrapper_class'], 'show_if_variable' ) ) {
			$options['wps_sfw_product']['wrapper_class'] .= ' show_if_variable';
		}

		return $options;
	}

	/**
	 * Print the (hidden) "Variable subscriptions are Pro" card.
	 *
	 * @return void
	 */
	public function render_variable_product_card() {
		?>
		<div class="wps-sfw-upgrade-card wps-sfw-upgrade-card--variable" id="wps-sfw-variable-upgrade-card" hidden>
			<p class="wps-sfw-upgrade-card__title"><strong><?php esc_html_e( 'Variable subscriptions are Pro', 'subscriptions-for-woocommerce' ); ?></strong></p>
			<p><?php esc_html_e( 'Sell each variation on its own billing schedule, like monthly and yearly plans of the same product, with Subscriptions for WooCommerce Pro.', 'subscriptions-for-woocommerce' ); ?></p>
			<p class="wps-sfw-upgrade-card__refund"><?php echo esc_html( self::refund_line() ); ?></p>
			<p class="wps-sfw-upgrade-card__actions">
				<a class="button button-primary wps-sfw-upgrade-card__cta" href="<?php echo esc_url( self::upgrade_url( 'variable-product' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade to Pro', 'subscriptions-for-woocommerce' ); ?></a>
				<button type="button" class="button-link wps-sfw-upgrade-card__dismiss"><?php esc_html_e( 'Not now', 'subscriptions-for-woocommerce' ); ?></button>
			</p>
		</div>
		<?php
	}

	/**
	 * Never save a variable parent product as a subscription in the free plugin.
	 *
	 * @param int $post_id Product ID.
	 * @return void
	 */
	public function block_variable_subscription_save( $post_id ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the product save nonce.
		$type = isset( $_POST['product-type'] ) ? sanitize_title( wp_unslash( $_POST['product-type'] ) ) : '';
		if ( 'variable' === $type ) {
			wps_sfw_update_meta_data( $post_id, '_wps_sfw_product', 'no' );
		}
	}

	/**
	 * Enqueue the product-screen script and styles.
	 *
	 * @return void
	 */
	public function enqueue_product_assets() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'product' !== $screen->id ) {
			return;
		}

		wp_enqueue_style( 'wps-sfw-upgrade-triggers', SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'admin/css/wps-sfw-upgrade-triggers.css', array(), SUBSCRIPTIONS_FOR_WOOCOMMERCE_VERSION );
		wp_enqueue_script( 'wps-sfw-upgrade-triggers-product', SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'admin/js/wps-sfw-upgrade-triggers-product.js', array( 'jquery' ), SUBSCRIPTIONS_FOR_WOOCOMMERCE_VERSION, true );
	}
}
