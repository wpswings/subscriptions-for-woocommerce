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

	const MILESTONES_OPTION  = 'wps_sfw_subscriber_milestones_done';
	const ACTIVE_COUNT_CACHE = 'wps_sfw_active_subscriber_count';
	const MILESTONE_NONCE    = 'wps_sfw_dismiss_milestone';

	const GATEWAYS_DISMISSED = 'wps_sfw_pro_gateway_prompts_dismissed';
	const GATEWAY_NONCE      = 'wps_sfw_dismiss_pro_gateway';

	const RETRIES_EXHAUSTED  = 'wps_sfw_retries_exhausted_at';
	const RETRIES_DISMISSED  = 'wps_sfw_retries_notice_dismissed';
	const FAILED_COUNT_CACHE = 'wps_sfw_failed_renewals_this_month';
	const RETRIES_NONCE      = 'wps_sfw_dismiss_retries_notice';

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

		// Active subscriber milestones.
		add_action( 'admin_init', array( $this, 'maybe_dismiss_milestone' ) );
		add_action( 'admin_notices', array( $this, 'render_milestone_notice' ) );

		// Pro-only payment gateways.
		add_action( 'updated_option', array( $this, 'watch_gateway_enabled' ), 10, 3 );
		add_action( 'admin_init', array( $this, 'maybe_dismiss_gateway_prompt' ) );
		add_action( 'admin_notices', array( $this, 'render_gateway_prompts' ) );

		// Retries used up.
		add_action( 'wps_sfw_payment_retries_exhausted', array( $this, 'record_retries_exhausted' ) );
		add_action( 'admin_init', array( $this, 'maybe_dismiss_retries_notice' ) );
		add_action( 'admin_notices', array( $this, 'render_retries_notice' ) );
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

	/**
	 * Active subscriber milestones (lowest first).
	 *
	 * @return int[]
	 */
	public static function milestones() {
		/**
		 * Filter the active subscriber milestones that show a one-time notice.
		 *
		 * @since 3.0.0
		 * @param int[] $milestones Milestones.
		 */
		$milestones = array_map( 'absint', (array) apply_filters( 'wps_sfw_subscriber_milestones', array( 25, 100 ) ) );
		sort( $milestones );

		return array_values( array_filter( $milestones ) );
	}

	/**
	 * Number of active subscriptions (cached for an hour).
	 *
	 * @return int
	 */
	public static function active_subscription_count() {
		$cached = get_transient( self::ACTIVE_COUNT_CACHE );
		if ( false !== $cached ) {
			return (int) $cached;
		}

		$ids   = wc_get_orders(
			array(
				'type'       => 'wps_subscriptions',
				'limit'      => -1,
				'return'     => 'ids',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => 'wps_subscription_status',
						'value' => 'active',
					),
				),
			)
		);
		$count = count( (array) $ids );
		set_transient( self::ACTIVE_COUNT_CACHE, $count, HOUR_IN_SECONDS );

		return $count;
	}

	/**
	 * The milestone to show now, or 0.
	 *
	 * @return int
	 */
	public static function due_milestone() {
		$done   = array_map( 'absint', (array) get_option( self::MILESTONES_OPTION, array() ) );
		$active = self::active_subscription_count();
		$due    = 0;

		foreach ( self::milestones() as $milestone ) {
			if ( $active >= $milestone && ! in_array( $milestone, $done, true ) ) {
				$due = $milestone; // Highest reached milestone wins.
			}
		}

		return $due;
	}

	/**
	 * Mark a milestone, and every lower one, as shown.
	 *
	 * @param int $milestone Milestone.
	 * @return void
	 */
	public static function mark_milestone_done( $milestone ) {
		$done = array_map( 'absint', (array) get_option( self::MILESTONES_OPTION, array() ) );
		foreach ( self::milestones() as $value ) {
			if ( $value <= $milestone ) {
				$done[] = $value;
			}
		}
		update_option( self::MILESTONES_OPTION, array_values( array_unique( $done ) ), false );
	}

	/**
	 * Handle the "Dismiss" link on the milestone notice.
	 *
	 * @return void
	 */
	public function maybe_dismiss_milestone() {
		if ( ! isset( $_GET['wps_sfw_dismiss_milestone'], $_GET['_wpnonce'] ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), self::MILESTONE_NONCE ) ) {
			return;
		}

		self::mark_milestone_done( absint( $_GET['wps_sfw_dismiss_milestone'] ) );

		wp_safe_redirect( remove_query_arg( array( 'wps_sfw_dismiss_milestone', '_wpnonce' ) ) );
		exit;
	}

	/**
	 * Whether the current admin screen may show the milestone notice.
	 *
	 * @return bool
	 */
	private function is_milestone_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}

		$screens = array( 'dashboard' );
		if ( function_exists( 'wps_sfw_get_page_screen' ) ) {
			$screens = array_merge( $screens, (array) wps_sfw_get_page_screen() );
		}

		return in_array( $screen->id, $screens, true );
	}

	/**
	 * Show the one-time milestone notice.
	 *
	 * @return void
	 */
	public function render_milestone_notice() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! $this->is_milestone_screen() ) {
			return;
		}

		$milestone = self::due_milestone();
		if ( ! $milestone ) {
			return;
		}

		$summary = class_exists( 'WPS_AI_Health_Widget' ) ? ( new WPS_AI_Health_Widget() )->get_mrr_summary() : array(
			'active_mrr' => 0,
			'currency'   => get_woocommerce_currency(),
		);
		$mrr     = wp_strip_all_tags( wc_price( $summary['active_mrr'], array( 'currency' => $summary['currency'] ) ) );
		$dismiss = wp_nonce_url( add_query_arg( 'wps_sfw_dismiss_milestone', $milestone ), self::MILESTONE_NONCE );
		?>
		<div class="notice notice-success wps-sfw-milestone-notice" data-milestone="<?php echo esc_attr( $milestone ); ?>">
			<p class="wps-sfw-milestone-notice__title"><strong>
				<?php
				/* translators: 1: number of active subscribers, 2: monthly recurring revenue */
				echo esc_html( sprintf( __( 'You now have %1$d active subscribers, about %2$s in monthly recurring revenue.', 'subscriptions-for-woocommerce' ), $milestone, $mrr ) );
				?>
			</strong></p>
			<p><?php esc_html_e( 'Subscriptions for WooCommerce Pro helps you keep and grow that revenue:', 'subscriptions-for-woocommerce' ); ?></p>
			<ul class="wps-sfw-milestone-notice__features">
				<li><?php esc_html_e( 'Smart dunning to recover failed renewals', 'subscriptions-for-woocommerce' ); ?></li>
				<li><?php esc_html_e( 'Variable subscriptions and plan upgrades / downgrades', 'subscriptions-for-woocommerce' ); ?></li>
				<li><?php esc_html_e( 'Customer self-service: pause, reactivate and change payment method', 'subscriptions-for-woocommerce' ); ?></li>
				<li><?php esc_html_e( 'Revenue, churn and renewal reports', 'subscriptions-for-woocommerce' ); ?></li>
			</ul>
			<p class="wps-sfw-milestone-notice__refund"><?php echo esc_html( self::refund_line() ); ?></p>
			<p>
				<a class="button button-primary wps-sfw-milestone-notice__cta" href="<?php echo esc_url( self::upgrade_url( 'milestone-' . $milestone ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade to Pro', 'subscriptions-for-woocommerce' ); ?></a>
				<a class="wps-sfw-milestone-notice__dismiss" href="<?php echo esc_url( $dismiss ); ?>"><?php esc_html_e( 'Dismiss', 'subscriptions-for-woocommerce' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Whether a payment gateway only takes subscription payments with Pro.
	 *
	 * @param string $gateway_id Gateway ID.
	 * @return bool
	 */
	public static function is_pro_only_gateway( $gateway_id ) {
		$gateway_id = (string) $gateway_id;

		// Anything the free plugin already supports is never Pro-only.
		$supported = (array) apply_filters( 'wps_sfw_supported_payment_gateway_for_woocommerce', array( 'stripe', 'stripe_sepa', 'stripe_sepa_debit' ), $gateway_id );
		if ( in_array( $gateway_id, $supported, true ) ) {
			return false;
		}

		$exact    = array( 'authnet', 'braintree_credit_card', 'braintree_paypal', 'eway', 'payhere', 'woocommerce_payments' );
		$prefixes = array( 'mollie_wc_gateway_', 'multisafepay_', 'ppcp', 'woocommerce_payments_', 'stripe_' );

		$pro_only = in_array( $gateway_id, $exact, true );
		foreach ( $prefixes as $prefix ) {
			if ( 0 === strpos( $gateway_id, $prefix ) ) {
				$pro_only = true;
			}
		}

		/**
		 * Filter whether a gateway needs Pro for subscription payments.
		 *
		 * @since 3.0.0
		 * @param bool   $pro_only   Pro-only.
		 * @param string $gateway_id Gateway ID.
		 */
		return (bool) apply_filters( 'wps_sfw_is_pro_only_gateway', $pro_only, $gateway_id );
	}

	/**
	 * When a Pro-only gateway gets enabled, show its prompt again even if it was dismissed.
	 *
	 * @param string $option    Option name.
	 * @param mixed  $old_value Old value.
	 * @param mixed  $value     New value.
	 * @return void
	 */
	public function watch_gateway_enabled( $option, $old_value, $value ) {
		if ( ! preg_match( '/^woocommerce_(.+)_settings$/', $option, $match ) || ! self::is_pro_only_gateway( $match[1] ) ) {
			return;
		}

		$was_enabled = is_array( $old_value ) && isset( $old_value['enabled'] ) && 'yes' === $old_value['enabled'];
		$is_enabled  = is_array( $value ) && isset( $value['enabled'] ) && 'yes' === $value['enabled'];

		if ( $is_enabled && ! $was_enabled ) {
			$dismissed = (array) get_option( self::GATEWAYS_DISMISSED, array() );
			update_option( self::GATEWAYS_DISMISSED, array_values( array_diff( $dismissed, array( $match[1] ) ) ), false );
		}
	}

	/**
	 * Handle "Dismiss" on a gateway prompt.
	 *
	 * @return void
	 */
	public function maybe_dismiss_gateway_prompt() {
		if ( ! isset( $_GET['wps_sfw_dismiss_pro_gateway'], $_GET['_wpnonce'] ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), self::GATEWAY_NONCE ) ) {
			return;
		}

		$dismissed   = (array) get_option( self::GATEWAYS_DISMISSED, array() );
		$dismissed[] = sanitize_key( wp_unslash( $_GET['wps_sfw_dismiss_pro_gateway'] ) );
		update_option( self::GATEWAYS_DISMISSED, array_values( array_unique( $dismissed ) ), false );

		wp_safe_redirect( remove_query_arg( array( 'wps_sfw_dismiss_pro_gateway', '_wpnonce' ) ) );
		exit;
	}

	/**
	 * Gateways to prompt for on the current screen: the gateway's own settings
	 * screen, or (for enabled gateways) the dashboard and the plugin's screens.
	 * WooCommerce hides third-party notices on its React Payments list, so the
	 * prompt is not shown there.
	 *
	 * @return WC_Payment_Gateway[]
	 */
	private function gateways_to_prompt() {
		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return array();
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only screen detection.
		$page    = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$tab     = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$on_gateway_screen = 'wc-settings' === $page && 'checkout' === $tab && '' !== $section;
		if ( ! $on_gateway_screen && ! $this->is_milestone_screen() ) {
			return array();
		}

		$dismissed = (array) get_option( self::GATEWAYS_DISMISSED, array() );
		$prompt    = array();

		foreach ( WC()->payment_gateways()->payment_gateways() as $gateway ) {
			if ( ! self::is_pro_only_gateway( $gateway->id ) || in_array( $gateway->id, $dismissed, true ) ) {
				continue;
			}

			if ( $on_gateway_screen ? sanitize_key( $gateway->id ) === $section : 'yes' === $gateway->enabled ) {
				$prompt[] = $gateway;
			}
		}

		return $prompt;
	}

	/**
	 * Print the Pro-only gateway prompts.
	 *
	 * @return void
	 */
	public function render_gateway_prompts() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		foreach ( $this->gateways_to_prompt() as $gateway ) {
			$title   = wp_strip_all_tags( $gateway->get_method_title() ? $gateway->get_method_title() : $gateway->get_title() );
			$dismiss = wp_nonce_url( add_query_arg( 'wps_sfw_dismiss_pro_gateway', $gateway->id ), self::GATEWAY_NONCE );
			?>
			<div class="notice notice-info wps-sfw-pro-gateway-notice" data-gateway="<?php echo esc_attr( $gateway->id ); ?>">
				<p><strong>
					<?php
					/* translators: %s: payment gateway name */
					echo esc_html( sprintf( __( '%s needs Subscriptions for WooCommerce Pro for subscriptions', 'subscriptions-for-woocommerce' ), $title ) );
					?>
				</strong></p>
				<p>
					<?php
					/* translators: %s: payment gateway name */
					echo esc_html( sprintf( __( 'In the free version, customers buying a subscription will not see %s at checkout. Pro adds automatic renewals for it.', 'subscriptions-for-woocommerce' ), $title ) );
					?>
				</p>
				<p class="wps-sfw-pro-gateway-notice__refund"><?php echo esc_html( self::refund_line() ); ?></p>
				<p>
					<a class="button button-primary wps-sfw-pro-gateway-notice__cta" href="<?php echo esc_url( self::upgrade_url( 'pro-gateway-' . sanitize_key( $gateway->id ) ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade to Pro', 'subscriptions-for-woocommerce' ); ?></a>
					<a class="wps-sfw-pro-gateway-notice__dismiss" href="<?php echo esc_url( $dismiss ); ?>"><?php esc_html_e( 'Dismiss', 'subscriptions-for-woocommerce' ); ?></a>
				</p>
			</div>
			<?php
		}
	}

	/**
	 * Remember that a renewal ran out of automatic retries.
	 *
	 * @return void
	 */
	public function record_retries_exhausted() {
		update_option( self::RETRIES_EXHAUSTED, time(), false );
		delete_transient( self::FAILED_COUNT_CACHE );
	}

	/**
	 * Renewal payments that failed this month (cached for an hour).
	 *
	 * Counts renewal orders created this month that are failed now or had a
	 * failure recorded, so a renewal recovered later still counts as a failure.
	 *
	 * @return int
	 */
	public static function failed_renewals_this_month() {
		$cached = get_transient( self::FAILED_COUNT_CACHE );
		if ( false !== $cached ) {
			return (int) $cached;
		}

		$base = array(
			'type'         => 'shop_order',
			'limit'        => -1,
			'return'       => 'ids',
			'date_created' => '>=' . strtotime( gmdate( 'Y-m-01 00:00:00', current_time( 'timestamp' ) ) ),
		);
		$failed   = wc_get_orders(
			array_merge(
				$base,
				array(
					'status'     => array( 'wc-failed' ),
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'   => 'wps_sfw_renewal_order',
							'value' => 'yes',
						),
					),
				)
			)
		);
		$recorded = wc_get_orders(
			array_merge(
				$base,
				array(
					'status'     => array_keys( wc_get_order_statuses() ),
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'   => 'wps_sfw_renewal_order',
							'value' => 'yes',
						),
						array(
							'key'     => 'wps_wsp_last_failure_type',
							'compare' => 'EXISTS',
						),
					),
				)
			)
		);
		$count = count( array_unique( array_merge( (array) $failed, (array) $recorded ) ) );

		set_transient( self::FAILED_COUNT_CACHE, $count, HOUR_IN_SECONDS );
		return $count;
	}

	/**
	 * Whether the "retries used up" notice is due.
	 *
	 * Shown after retries run out; once dismissed it only comes back for retries
	 * used up in a later month.
	 *
	 * @return bool
	 */
	public static function retries_notice_due() {
		$exhausted = absint( get_option( self::RETRIES_EXHAUSTED, 0 ) );
		if ( ! $exhausted ) {
			return false;
		}
		return gmdate( 'Y-m', $exhausted ) !== (string) get_option( self::RETRIES_DISMISSED, '' );
	}

	/**
	 * Handle the "Dismiss" link on the retries notice.
	 *
	 * @return void
	 */
	public function maybe_dismiss_retries_notice() {
		if ( ! isset( $_GET['wps_sfw_dismiss_retries_notice'], $_GET['_wpnonce'] ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), self::RETRIES_NONCE ) ) {
			return;
		}

		update_option( self::RETRIES_DISMISSED, gmdate( 'Y-m', absint( get_option( self::RETRIES_EXHAUSTED, time() ) ) ), false );

		wp_safe_redirect( remove_query_arg( array( 'wps_sfw_dismiss_retries_notice', '_wpnonce' ) ) );
		exit;
	}

	/**
	 * Show "Pro dunning recovers more renewals" after retries are used up.
	 *
	 * @return void
	 */
	public function render_retries_notice() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! $this->is_milestone_screen() || ! self::retries_notice_due() ) {
			return;
		}

		$count   = self::failed_renewals_this_month();
		$dismiss = wp_nonce_url( add_query_arg( 'wps_sfw_dismiss_retries_notice', 1 ), self::RETRIES_NONCE );
		$orders  = admin_url( 'admin.php?page=wc-orders&status=wc-failed' );
		?>
		<div class="notice notice-warning wps-sfw-retries-notice" data-failed="<?php echo esc_attr( $count ); ?>">
			<p class="wps-sfw-retries-notice__title"><strong><?php esc_html_e( 'Pro dunning recovers more renewals', 'subscriptions-for-woocommerce' ); ?></strong></p>
			<p class="wps-sfw-retries-notice__count">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: number of failed renewal payments this month */
						_n( 'A renewal payment still failed after all 3 automatic retries. %d renewal payment has failed this month.', 'A renewal payment still failed after all 3 automatic retries. %d renewal payments have failed this month.', $count, 'subscriptions-for-woocommerce' ),
						$count
					)
				);
				?>
				<a href="<?php echo esc_url( $orders ); ?>"><?php esc_html_e( 'View failed orders', 'subscriptions-for-woocommerce' ); ?></a>
			</p>
			<p><?php esc_html_e( 'Subscriptions for WooCommerce Pro adds:', 'subscriptions-for-woocommerce' ); ?></p>
			<ul class="wps-sfw-retries-notice__features">
				<li><?php esc_html_e( 'Your own retry schedule and number of attempts', 'subscriptions-for-woocommerce' ); ?></li>
				<li><?php esc_html_e( 'A grace period that keeps customers active while payment is retried', 'subscriptions-for-woocommerce' ); ?></li>
				<li><?php esc_html_e( 'Win-back emails with a come-back offer after cancellation', 'subscriptions-for-woocommerce' ); ?></li>
			</ul>
			<p class="wps-sfw-retries-notice__refund"><?php echo esc_html( self::refund_line() ); ?></p>
			<p>
				<a class="button button-primary wps-sfw-retries-notice__cta" href="<?php echo esc_url( self::upgrade_url( 'retries-used-up' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade to Pro', 'subscriptions-for-woocommerce' ); ?></a>
				<a class="wps-sfw-retries-notice__dismiss" href="<?php echo esc_url( $dismiss ); ?>"><?php esc_html_e( 'Dismiss', 'subscriptions-for-woocommerce' ); ?></a>
			</p>
		</div>
		<?php
	}
}
