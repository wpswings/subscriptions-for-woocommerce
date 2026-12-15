<?php
/**
 * Basic setup wizard: key settings step, summary and "Run setup again".
 *
 * The multi-step setup form (React, `src/`) opens on the plugin's main menu
 * until it is completed. This class adds the server side for its "Key
 * settings" step, builds the summary shown at the end, and lets admins open
 * the wizard again from the settings.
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
 * Setup wizard helpers.
 */
class WPS_SFW_Setup_Wizard {

	const RESTART_ARG   = 'wps_sfw_run_setup';
	const RESTART_NONCE = 'wps_sfw_run_setup';
	const REMINDER_MAIL = 'woocommerce_wps_wsp_recurring_reminder_settings';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_init', array( $this, 'maybe_restart' ) );
		add_action( 'wps_sfw_before_general_settings_form', array( $this, 'render_restart_link' ) );
	}

	/**
	 * Which key settings the wizard may change (Pro handles some of them itself).
	 *
	 * @return array
	 */
	public static function available() {
		return array(
			'CancelByCustomer' => true,
			'RetryFailed'      => ! ( class_exists( 'WPS_SFW_Payment_Retry' ) && WPS_SFW_Payment_Retry::pro_handles() ),
			'MultipleQuantity' => ! ( class_exists( 'WPS_SFW_Multiple_Quantity' ) && WPS_SFW_Multiple_Quantity::older_pro_handles() ),
			'ReminderEmail'    => ! ( class_exists( 'WPS_SFW_Renewal_Reminder' ) && WPS_SFW_Renewal_Reminder::older_pro_handles() ),
		);
	}

	/**
	 * Current values for the key settings step.
	 *
	 * @return array
	 */
	public static function defaults() {
		$mail = (array) get_option( self::REMINDER_MAIL, array() );
		// A setting that was never saved starts from the recommended choice.
		$value = function ( $option, $recommended ) {
			$saved = get_option( $option, null );
			return null === $saved ? $recommended : 'on' === $saved;
		};
		return array(
			'CancelByCustomer' => $value( 'wps_sfw_cancel_subscription_for_customer', true ),
			'RetryFailed'      => $value( 'wsp_enable_automatic_retry_failed_attempts', true ),
			'MultipleQuantity' => $value( 'wsp_allow_multiple_quantity_subscription', false ),
			'ReminderEmail'    => isset( $mail['enabled'] ) && 'yes' === $mail['enabled'],
			'ReminderDays'     => (string) ( function_exists( 'wps_sfw_renewal_reminder_days' ) ? wps_sfw_renewal_reminder_days() : 7 ),
		);
	}

	/**
	 * Save the key settings posted by the wizard. Fields that were not posted
	 * (older wizard, or a setting Pro handles) are left alone.
	 *
	 * @param array $posted Unslashed request data.
	 * @return void
	 */
	public static function save_key_settings( $posted ) {
		$on        = function ( $key ) use ( $posted ) {
			return filter_var( $posted[ $key ], FILTER_VALIDATE_BOOLEAN );
		};
		$available = self::available();

		if ( isset( $posted['CancelByCustomer'] ) ) {
			update_option( 'wps_sfw_cancel_subscription_for_customer', $on( 'CancelByCustomer' ) ? 'on' : '' );
		}
		if ( isset( $posted['RetryFailed'] ) && $available['RetryFailed'] ) {
			update_option( 'wsp_enable_automatic_retry_failed_attempts', $on( 'RetryFailed' ) ? 'on' : '' );
		}
		if ( isset( $posted['MultipleQuantity'] ) && $available['MultipleQuantity'] ) {
			update_option( 'wsp_allow_multiple_quantity_subscription', $on( 'MultipleQuantity' ) ? 'on' : '' );
		}
		if ( isset( $posted['ReminderEmail'] ) && $available['ReminderEmail'] ) {
			$mail            = (array) get_option( self::REMINDER_MAIL, array() );
			$mail['enabled'] = $on( 'ReminderEmail' ) ? 'yes' : 'no';
			update_option( self::REMINDER_MAIL, $mail );
		}
		if ( isset( $posted['ReminderDays'] ) && $available['ReminderEmail'] ) {
			$days = absint( $posted['ReminderDays'] );
			if ( $days > 0 ) {
				update_option( 'wsp_send_before_recurring_reminder', min( 60, $days ) );
			}
		}
	}

	/**
	 * Links shown on the "You're all set" screen.
	 *
	 * @return array
	 */
	public static function summary_links() {
		$product_id = absint( get_option( 'wps_sfw_multistep_product_id', 0 ) );
		$links      = array();
		if ( $product_id && 'product' === get_post_type( $product_id ) ) {
			$links['product_edit'] = get_edit_post_link( $product_id, 'raw' );
			$links['product_view'] = get_permalink( $product_id );
		}
		$links['settings']      = admin_url( 'admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=subscriptions-for-woocommerce-general' );
		$links['subscriptions'] = admin_url( 'admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=subscriptions-for-woocommerce-subscriptions-table' );
		$links['payments']      = admin_url( 'admin.php?page=wc-settings&tab=checkout' );
		return $links;
	}

	/**
	 * Signed link that opens the setup wizard again.
	 *
	 * @return string
	 */
	public static function restart_url() {
		return wp_nonce_url( admin_url( 'admin.php?page=subscriptions_for_woocommerce_menu&' . self::RESTART_ARG . '=1' ), self::RESTART_NONCE );
	}

	/**
	 * "Run setup again": clear the done flag and open the wizard.
	 *
	 * @return void
	 */
	public function maybe_restart() {
		if ( ! isset( $_GET[ self::RESTART_ARG ], $_GET['_wpnonce'] ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), self::RESTART_NONCE ) ) {
			return;
		}
		delete_option( 'wps_sfw_multistep_done' );
		wp_safe_redirect( admin_url( 'admin.php?page=subscriptions_for_woocommerce_menu' ) );
		exit;
	}

	/**
	 * Link to the wizard on the General settings tab.
	 *
	 * @return void
	 */
	public function render_restart_link() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$tab = isset( $_GET['sfw_tab'] ) ? sanitize_key( wp_unslash( $_GET['sfw_tab'] ) ) : 'subscriptions-for-woocommerce-general';
		if ( 'subscriptions-for-woocommerce-general' !== $tab || ! function_exists( 'wps_sfw_check_multistep' ) || ! wps_sfw_check_multistep() ) {
			return;
		}
		?>
		<p class="wps-sfw-run-setup">
			<span class="dashicons dashicons-welcome-learn-more" aria-hidden="true"></span>
			<?php esc_html_e( 'New to the plugin or want to change the basics?', 'subscriptions-for-woocommerce' ); ?>
			<a class="wps-sfw-run-setup__link" href="<?php echo esc_url( self::restart_url() ); ?>"><?php esc_html_e( 'Run setup wizard again', 'subscriptions-for-woocommerce' ); ?></a>
		</p>
		<?php
	}
}
