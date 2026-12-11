<?php
/**
 * Cancellation survey.
 *
 * Asks customers why they cancel from My Account, stores the answer on the
 * subscription and shows store owners the top reasons. The survey never
 * blocks or changes the existing cancel flow: the popup only posts to the
 * same nonce-protected cancel URL, and the answer is saved after the cancel
 * has succeeded.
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
 * Cancellation survey feature.
 */
class WPS_SFW_Cancellation_Survey {

	const OPT_ENABLED  = 'wps_sfw_cancel_survey_enable';
	const OPT_TITLE    = 'wps_sfw_cancel_survey_title';
	const OPT_REASONS  = 'wps_sfw_cancel_survey_reasons';
	const OPT_OTHER    = 'wps_sfw_cancel_survey_show_other';
	const OPT_REQUIRED = 'wps_sfw_cancel_survey_require_reason';

	const META_SLUG    = 'wps_sfw_cancel_reason';
	const META_LABEL   = 'wps_sfw_cancel_reason_label';
	const META_COMMENT = 'wps_sfw_cancel_reason_comment';
	const META_DATE    = 'wps_sfw_cancel_reason_date';

	const NONCE_ACTION = 'wps_sfw_cancel_survey';
	const NONCE_FIELD  = 'wps_sfw_cancel_survey_nonce';
	const OTHER_SLUG   = 'other';
	const TAB_KEY      = 'wps-sfw-cancellation-reasons';
	const FIELD_TYPE   = 'wps-sfw-reason-list';

	/**
	 * Whether the current page rendered a cancel button and needs the popup.
	 *
	 * @var bool
	 */
	private $render_popup = false;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init() {
		// Settings.
		add_filter( 'wps_sfw_general_settings_array', array( $this, 'add_settings_fields' ), 99 );
		add_filter( 'wps_sfw_render_custom_field_control', array( $this, 'render_reason_list_control' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

		// Customer popup.
		add_action( 'wps_sfw_order_details_html_before_cancel', array( $this, 'flag_popup' ) );
		add_action( 'wp_footer', array( $this, 'render_popup' ) );

		// Save the answer once the cancel flow has succeeded.
		add_action( 'wps_sfw_after_customer_cancel_subscription', array( $this, 'save_answer' ), 10, 2 );

		// Admin display.
		add_filter( 'wps_sfw_column_subscription_table', array( $this, 'add_list_column' ) );
		add_filter( 'wps_sfw_add_case_column', array( $this, 'render_list_column' ), 10, 3 );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ), 30 );

		// Report.
		add_filter( 'wps_sfw_sfw_plugin_standard_admin_settings_tabs', array( $this, 'add_report_tab' ), 15 );
	}

	/**
	 * Whether the survey is switched on. Needs customer cancellation to be on too.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$enabled = 'on' === get_option( self::OPT_ENABLED, '' ) && 'on' === get_option( 'wps_sfw_cancel_subscription_for_customer', '' );

		/**
		 * Filter whether the cancellation survey is enabled.
		 *
		 * @since 3.0.0
		 * @param bool $enabled Enabled state.
		 */
		return (bool) apply_filters( 'wps_sfw_cancellation_survey_enabled', $enabled );
	}

	/**
	 * Default reasons shown before the admin saves their own list.
	 *
	 * @return array
	 */
	public static function default_reasons() {
		return array(
			__( 'It is too expensive', 'subscriptions-for-woocommerce' ),
			__( 'I no longer need it', 'subscriptions-for-woocommerce' ),
			__( 'I found a better alternative', 'subscriptions-for-woocommerce' ),
			__( 'I am not using it enough', 'subscriptions-for-woocommerce' ),
			__( 'Quality was not as expected', 'subscriptions-for-woocommerce' ),
			__( 'Delivery or service problems', 'subscriptions-for-woocommerce' ),
		);
	}

	/**
	 * Saved reason labels (falls back to the defaults when none are saved).
	 *
	 * @return array
	 */
	public static function get_reason_labels() {
		$labels = get_option( self::OPT_REASONS, false );
		$labels = is_array( $labels ) ? array_values( array_filter( array_map( 'trim', $labels ), 'strlen' ) ) : array();

		return empty( $labels ) ? self::default_reasons() : $labels;
	}

	/**
	 * Reasons as slug => label.
	 *
	 * @return array
	 */
	public static function get_reasons() {
		$reasons = array();

		foreach ( self::get_reason_labels() as $label ) {
			$slug = sanitize_title( $label );
			if ( '' === $slug ) {
				continue;
			}

			$base = $slug;
			$i    = 2;
			while ( isset( $reasons[ $slug ] ) || self::OTHER_SLUG === $slug ) {
				$slug = $base . '-' . $i;
				++$i;
			}

			$reasons[ $slug ] = $label;
		}

		/**
		 * Filter the cancellation survey reasons.
		 *
		 * @since 3.0.0
		 * @param array $reasons Reasons as slug => label.
		 */
		return (array) apply_filters( 'wps_sfw_cancellation_survey_reasons', $reasons );
	}

	/**
	 * Whether the "Other" option with a comment box is shown.
	 *
	 * @return bool
	 */
	public static function show_other() {
		return 'on' === get_option( self::OPT_OTHER, 'on' );
	}

	/**
	 * Whether a reason must be picked before cancelling.
	 *
	 * @return bool
	 */
	public static function is_reason_required() {
		return 'on' === get_option( self::OPT_REQUIRED, '' );
	}

	/**
	 * Survey title shown in the popup.
	 *
	 * @return string
	 */
	public static function get_title() {
		$title = trim( (string) get_option( self::OPT_TITLE, '' ) );

		return '' !== $title ? $title : __( 'Before you go, why are you cancelling?', 'subscriptions-for-woocommerce' );
	}

	/**
	 * Add the survey fields under "Allow Customer To Cancel Subscription".
	 *
	 * @param array $settings General settings.
	 * @return array
	 */
	public function add_settings_fields( $settings ) {
		$fields = array(
			array(
				'title'         => __( 'Enable Cancellation Survey', 'subscriptions-for-woocommerce' ),
				'type'          => 'checkbox',
				'description'   => __( 'Ask customers why they cancel from My Account.', 'subscriptions-for-woocommerce' ),
				'subtitle'      => __( 'Shows a short popup with reasons when a customer clicks Cancel. The cancellation itself is never blocked.', 'subscriptions-for-woocommerce' ),
				'id'            => self::OPT_ENABLED,
				'checked'       => ( 'on' === get_option( self::OPT_ENABLED, '' ) ? 'on' : 'off' ),
				'value'         => 'on',
				'class'         => 'sfw-checkbox-class wps-sfw-cancel-survey-setting',
			),
			array(
				'title'       => __( 'Survey Title', 'subscriptions-for-woocommerce' ),
				'type'        => 'text',
				'subtitle'    => __( 'Question shown at the top of the cancellation popup.', 'subscriptions-for-woocommerce' ),
				'id'          => self::OPT_TITLE,
				'value'       => get_option( self::OPT_TITLE, '' ),
				'class'       => 'sfw-text-class wps-sfw-cancel-survey-setting',
				'placeholder' => __( 'Before you go, why are you cancelling?', 'subscriptions-for-woocommerce' ),
			),
			array(
				'title'    => __( 'Cancellation Reasons', 'subscriptions-for-woocommerce' ),
				'type'     => self::FIELD_TYPE,
				'subtitle' => __( 'Add, edit, remove or reorder the reasons customers can pick. If the list is left empty, the default reasons are used.', 'subscriptions-for-woocommerce' ),
				'id'       => self::OPT_REASONS,
				'value'    => self::get_reason_labels(),
				'class'    => 'wps-sfw-cancel-survey-setting',
			),
			array(
				'title'       => __( 'Show "Other" Option', 'subscriptions-for-woocommerce' ),
				'type'        => 'checkbox',
				'description' => __( 'Add an "Other" option with a comment box.', 'subscriptions-for-woocommerce' ),
				'id'          => self::OPT_OTHER,
				'checked'     => self::show_other() ? 'on' : 'off',
				'value'       => 'on',
				'class'       => 'sfw-checkbox-class wps-sfw-cancel-survey-setting',
			),
			array(
				'title'       => __( 'Require A Reason To Cancel', 'subscriptions-for-woocommerce' ),
				'type'        => 'checkbox',
				'description' => __( 'Customers must pick a reason before the Cancel subscription button is enabled.', 'subscriptions-for-woocommerce' ),
				'id'          => self::OPT_REQUIRED,
				'checked'     => self::is_reason_required() ? 'on' : 'off',
				'value'       => 'on',
				'class'       => 'sfw-checkbox-class wps-sfw-cancel-survey-setting',
			),
		);

		$insert_after = array_search( 'wps_sfw_cancel_subscription_for_customer', array_column( $settings, 'id' ), true );

		if ( false === $insert_after ) {
			// Keep the button row last when the anchor field is missing.
			$button_index = array_search( 'button', array_column( $settings, 'type' ), true );
			if ( false === $button_index ) {
				return array_merge( $settings, $fields );
			}
			array_splice( $settings, $button_index, 0, $fields );
			return $settings;
		}

		array_splice( $settings, $insert_after + 1, 0, $fields );

		return $settings;
	}

	/**
	 * Render the reasons list control (add / edit / remove / reorder).
	 *
	 * @param string $markup        Existing markup.
	 * @param array  $sfw_component Field config.
	 * @return string
	 */
	public function render_reason_list_control( $markup, $sfw_component ) {
		if ( empty( $sfw_component['type'] ) || self::FIELD_TYPE !== $sfw_component['type'] ) {
			return $markup;
		}

		$name   = $sfw_component['id'] . '[]';
		$labels = isset( $sfw_component['value'] ) && is_array( $sfw_component['value'] ) ? $sfw_component['value'] : array();

		$markup  = '<div class="wps-sfw-reason-list" id="' . esc_attr( $sfw_component['id'] ) . '" data-name="' . esc_attr( $name ) . '">';
		$markup .= '<ul class="wps-sfw-reason-list__items">';
		foreach ( $labels as $label ) {
			$markup .= self::reason_row_markup( $name, $label );
		}
		$markup .= '</ul>';
		$markup .= '<button type="button" class="button wps-sfw-reason-list__add">' . esc_html__( 'Add reason', 'subscriptions-for-woocommerce' ) . '</button>';
		// Hidden, disabled row the admin script clones for "Add reason"; disabled inputs are not submitted.
		$markup .= '<ul class="wps-sfw-reason-list__template" style="display:none">' . self::reason_row_markup( $name, '', true ) . '</ul>';
		$markup .= '</div>';

		return $markup;
	}

	/**
	 * Markup for one editable reason row.
	 *
	 * @param string $name     Input name.
	 * @param string $label    Reason label.
	 * @param bool   $disabled Whether the input is disabled (template row).
	 * @return string
	 */
	private static function reason_row_markup( $name, $label, $disabled = false ) {
		$row  = '<li class="wps-sfw-reason-list__item">';
		$row .= '<input type="text" class="wps-sfw-input wps-sfw-reason-list__input" name="' . esc_attr( $name ) . '" value="' . esc_attr( $label ) . '" aria-label="' . esc_attr__( 'Reason', 'subscriptions-for-woocommerce' ) . '"' . ( $disabled ? ' disabled' : '' ) . '>';
		$row .= '<button type="button" class="button wps-sfw-reason-list__up" aria-label="' . esc_attr__( 'Move up', 'subscriptions-for-woocommerce' ) . '">&uarr;</button>';
		$row .= '<button type="button" class="button wps-sfw-reason-list__down" aria-label="' . esc_attr__( 'Move down', 'subscriptions-for-woocommerce' ) . '">&darr;</button>';
		$row .= '<button type="button" class="button wps-sfw-reason-list__remove" aria-label="' . esc_attr__( 'Remove reason', 'subscriptions-for-woocommerce' ) . '">&times;</button>';
		$row .= '</li>';

		return $row;
	}

	/**
	 * Enqueue the settings-page script and styles.
	 *
	 * @return void
	 */
	public function enqueue_admin_assets() {
		$screen    = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$screen_id = ( $screen && isset( $screen->id ) ) ? $screen->id : '';

		if ( ! function_exists( 'wps_sfw_get_page_screen' ) || ! in_array( $screen_id, wps_sfw_get_page_screen(), true ) ) {
			return;
		}

		wp_enqueue_style( 'wps-sfw-cancellation-survey-admin', SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'admin/css/wps-sfw-cancellation-survey-admin.css', array(), SUBSCRIPTIONS_FOR_WOOCOMMERCE_VERSION );
		wp_enqueue_script( 'wps-sfw-cancellation-survey-admin', SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'admin/js/wps-sfw-cancellation-survey-admin.js', array( 'jquery' ), SUBSCRIPTIONS_FOR_WOOCOMMERCE_VERSION, true );
	}

	/**
	 * Mark that the current page shows a cancel button, so the popup is printed.
	 *
	 * @return void
	 */
	public function flag_popup() {
		if ( ! self::is_enabled() || $this->render_popup ) {
			return;
		}

		$this->render_popup = true;

		wp_enqueue_style( 'wps-sfw-cancellation-survey', SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'public/css/wps-sfw-cancellation-survey.css', array(), SUBSCRIPTIONS_FOR_WOOCOMMERCE_VERSION );
		wp_enqueue_script( 'wps-sfw-cancellation-survey', SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_URL . 'public/js/wps-sfw-cancellation-survey.js', array( 'jquery' ), SUBSCRIPTIONS_FOR_WOOCOMMERCE_VERSION, true );
		wp_localize_script(
			'wps-sfw-cancellation-survey',
			'wpsSfwCancelSurvey',
			array(
				'required' => self::is_reason_required(),
			)
		);
	}

	/**
	 * Print the survey popup in the footer.
	 *
	 * @return void
	 */
	public function render_popup() {
		if ( ! $this->render_popup ) {
			return;
		}

		$reasons  = self::get_reasons();
		$required = self::is_reason_required();
		?>
		<div id="wps-sfw-cancel-survey" class="wps-sfw-cancel-survey" hidden>
			<div class="wps-sfw-cancel-survey__backdrop" data-wps-sfw-survey-close></div>
			<div class="wps-sfw-cancel-survey__dialog" role="dialog" aria-modal="true" aria-labelledby="wps-sfw-cancel-survey-title">
				<form method="post" action="" class="wps-sfw-cancel-survey__form">
					<h3 id="wps-sfw-cancel-survey-title" class="wps-sfw-cancel-survey__title"><?php echo esc_html( self::get_title() ); ?></h3>
					<fieldset class="wps-sfw-cancel-survey__reasons">
						<legend class="screen-reader-text"><?php esc_html_e( 'Cancellation reason', 'subscriptions-for-woocommerce' ); ?></legend>
						<?php foreach ( $reasons as $slug => $label ) : ?>
							<label class="wps-sfw-cancel-survey__reason">
								<input type="radio" name="wps_sfw_cancel_reason" value="<?php echo esc_attr( $slug ); ?>">
								<span><?php echo esc_html( $label ); ?></span>
							</label>
						<?php endforeach; ?>
						<?php if ( self::show_other() ) : ?>
							<label class="wps-sfw-cancel-survey__reason">
								<input type="radio" name="wps_sfw_cancel_reason" value="<?php echo esc_attr( self::OTHER_SLUG ); ?>">
								<span><?php esc_html_e( 'Other', 'subscriptions-for-woocommerce' ); ?></span>
							</label>
							<textarea name="wps_sfw_cancel_reason_comment" class="wps-sfw-cancel-survey__comment" rows="3" maxlength="1000" placeholder="<?php esc_attr_e( 'Tell us more (optional)', 'subscriptions-for-woocommerce' ); ?>" aria-label="<?php esc_attr_e( 'Comment', 'subscriptions-for-woocommerce' ); ?>" hidden></textarea>
						<?php endif; ?>
					</fieldset>
					<?php
					/**
					 * Fires inside the cancellation survey popup, after the reasons.
					 *
					 * @since 3.0.0
					 */
					do_action( 'wps_sfw_cancellation_survey_popup_fields' );

					wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD, false );
					?>
					<input type="hidden" name="wps_sfw_cancel_survey_subscription" value="">
					<div class="wps-sfw-cancel-survey__actions">
						<button type="button" class="button wps-sfw-cancel-survey__keep" data-wps-sfw-survey-close><?php esc_html_e( 'Keep my subscription', 'subscriptions-for-woocommerce' ); ?></button>
						<button type="submit" class="button alt wps-sfw-cancel-survey__submit" <?php disabled( $required ); ?>><?php esc_html_e( 'Cancel subscription', 'subscriptions-for-woocommerce' ); ?></button>
					</div>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Save the survey answer after the customer cancel has succeeded.
	 *
	 * @param int $subscription_id Subscription ID.
	 * @param int $user_id         Customer ID.
	 * @return void
	 */
	public function save_answer( $subscription_id, $user_id ) {
		if ( ! self::is_enabled() ) {
			return;
		}

		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE_ACTION ) ) {
			return;
		}

		$posted_id = isset( $_POST['wps_sfw_cancel_survey_subscription'] ) ? absint( $_POST['wps_sfw_cancel_survey_subscription'] ) : 0;
		if ( $posted_id !== absint( $subscription_id ) ) {
			return;
		}

		$slug = isset( $_POST['wps_sfw_cancel_reason'] ) ? sanitize_title( wp_unslash( $_POST['wps_sfw_cancel_reason'] ) ) : '';
		if ( '' === $slug ) {
			return;
		}

		$reasons = self::get_reasons();
		$comment = '';

		if ( self::OTHER_SLUG === $slug && self::show_other() ) {
			$label   = __( 'Other', 'subscriptions-for-woocommerce' );
			$comment = isset( $_POST['wps_sfw_cancel_reason_comment'] ) ? sanitize_textarea_field( wp_unslash( $_POST['wps_sfw_cancel_reason_comment'] ) ) : '';
			$comment = function_exists( 'mb_substr' ) ? mb_substr( $comment, 0, 1000 ) : substr( $comment, 0, 1000 );
		} elseif ( isset( $reasons[ $slug ] ) ) {
			$label = $reasons[ $slug ];
		} else {
			return;
		}

		$data = array(
			'slug'    => $slug,
			'label'   => $label,
			'comment' => $comment,
			'date'    => time(),
		);

		wps_sfw_update_meta_data( $subscription_id, self::META_SLUG, $data['slug'] );
		wps_sfw_update_meta_data( $subscription_id, self::META_LABEL, $data['label'] );
		wps_sfw_update_meta_data( $subscription_id, self::META_COMMENT, $data['comment'] );
		wps_sfw_update_meta_data( $subscription_id, self::META_DATE, $data['date'] );

		$subscription = wc_get_order( $subscription_id );
		if ( $subscription ) {
			$note = sprintf(
				/* translators: %s: cancellation reason */
				__( 'Cancellation reason: %s', 'subscriptions-for-woocommerce' ),
				$label
			);
			if ( '' !== $comment ) {
				$note .= ' — ' . $comment;
			}
			$subscription->add_order_note( $note );
		}

		/**
		 * Fires after a cancellation survey answer is saved.
		 *
		 * @since 3.0.0
		 * @param int   $subscription_id Subscription ID.
		 * @param array $data            Saved answer (slug, label, comment, date).
		 * @param int   $user_id         Customer ID.
		 */
		do_action( 'wps_sfw_cancellation_survey_saved', $subscription_id, $data, $user_id );
	}

	/**
	 * Saved answer for a subscription, or null when there is none.
	 *
	 * @param int $subscription_id Subscription ID.
	 * @return array|null
	 */
	public static function get_answer( $subscription_id ) {
		$slug = wps_sfw_get_meta_data( $subscription_id, self::META_SLUG, true );
		if ( empty( $slug ) ) {
			return null;
		}

		return array(
			'slug'    => $slug,
			'label'   => (string) wps_sfw_get_meta_data( $subscription_id, self::META_LABEL, true ),
			'comment' => (string) wps_sfw_get_meta_data( $subscription_id, self::META_COMMENT, true ),
			'date'    => (int) wps_sfw_get_meta_data( $subscription_id, self::META_DATE, true ),
		);
	}

	/**
	 * Add the "Cancellation reason" column to the subscriptions list.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public function add_list_column( $columns ) {
		$columns['cancel_reason'] = __( 'Cancellation Reason', 'subscriptions-for-woocommerce' );

		return $columns;
	}

	/**
	 * Render the "Cancellation reason" column.
	 *
	 * @param mixed  $output      Existing output.
	 * @param string $column_name Column key.
	 * @param array  $item        Row data.
	 * @return mixed
	 */
	public function render_list_column( $output, $column_name, $item ) {
		if ( 'cancel_reason' !== $column_name ) {
			return $output;
		}

		$answer = isset( $item['subscription_id'] ) ? self::get_answer( $item['subscription_id'] ) : null;
		if ( ! $answer ) {
			return '&ndash;';
		}

		$title = '' !== $answer['comment'] ? ' title="' . esc_attr( $answer['comment'] ) . '"' : '';

		return '<span class="wps-sfw-cancel-reason"' . $title . '>' . esc_html( $answer['label'] ) . '</span>';
	}

	/**
	 * Add the reason meta box on the subscription edit screen.
	 *
	 * @return void
	 */
	public function add_meta_box() {
		$screens = array( 'wps_subscriptions' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'wps_subscriptions' );
		}

		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box( 'wps-sfw-cancel-reason', __( 'Cancellation Reason', 'subscriptions-for-woocommerce' ), array( $this, 'render_meta_box' ), $screen, 'side', 'default' );
		}
	}

	/**
	 * Render the reason meta box.
	 *
	 * @param WP_Post|WC_Order $post_or_order Post (legacy) or order (HPOS).
	 * @return void
	 */
	public function render_meta_box( $post_or_order ) {
		$subscription_id = $post_or_order instanceof WP_Post ? $post_or_order->ID : ( is_object( $post_or_order ) && method_exists( $post_or_order, 'get_id' ) ? $post_or_order->get_id() : 0 );
		$answer          = $subscription_id ? self::get_answer( $subscription_id ) : null;

		if ( ! $answer ) {
			echo '<p>' . esc_html__( 'No cancellation reason recorded.', 'subscriptions-for-woocommerce' ) . '</p>';
			return;
		}

		echo '<p class="wps-sfw-cancel-reason"><strong>' . esc_html( $answer['label'] ) . '</strong></p>';
		if ( '' !== $answer['comment'] ) {
			echo '<p class="wps-sfw-cancel-reason-comment">' . esc_html( $answer['comment'] ) . '</p>';
		}
		if ( $answer['date'] ) {
			echo '<p class="description">' . esc_html( date_i18n( wc_date_format() . ' ' . wc_time_format(), $answer['date'] ) ) . '</p>';
		}
	}

	/**
	 * Add the "Cancellation Reasons" report tab.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public function add_report_tab( $tabs ) {
		if ( ! self::is_enabled() ) {
			return $tabs;
		}

		$tabs[ self::TAB_KEY ] = array(
			'title'     => esc_html__( 'Cancellation Reasons', 'subscriptions-for-woocommerce' ),
			'name'      => self::TAB_KEY,
			'file_path' => SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_PATH,
		);

		return $tabs;
	}

	/**
	 * Count answers per reason for a date range.
	 *
	 * @param int $from Start timestamp (inclusive).
	 * @param int $to   End timestamp (inclusive).
	 * @return array { rows: array of { slug, label, count, share }, total: int }
	 */
	public static function get_report( $from, $to ) {
		$ids = wc_get_orders(
			array(
				'type'       => 'wps_subscriptions',
				'limit'      => -1,
				'return'     => 'ids',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => self::META_SLUG,
						'compare' => 'EXISTS',
					),
				),
			)
		);

		$counts = array();
		$total  = 0;

		foreach ( (array) $ids as $id ) {
			$answer = self::get_answer( $id );
			if ( ! $answer || $answer['date'] < $from || $answer['date'] > $to ) {
				continue;
			}

			if ( ! isset( $counts[ $answer['slug'] ] ) ) {
				$counts[ $answer['slug'] ] = array(
					'slug'  => $answer['slug'],
					'label' => $answer['label'],
					'count' => 0,
				);
			}
			++$counts[ $answer['slug'] ]['count'];
			++$total;
		}

		foreach ( $counts as $slug => $row ) {
			$counts[ $slug ]['share'] = $total ? round( ( $row['count'] / $total ) * 100, 1 ) : 0;
		}

		usort(
			$counts,
			function ( $a, $b ) {
				return $b['count'] - $a['count'];
			}
		);

		return array(
			'rows'  => array_values( $counts ),
			'total' => $total,
		);
	}
}
