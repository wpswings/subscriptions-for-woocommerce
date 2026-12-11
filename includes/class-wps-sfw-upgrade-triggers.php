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
}
