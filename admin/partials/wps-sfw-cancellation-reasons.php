<?php
/**
 * Cancellation reasons report tab.
 *
 * @link       https://wpswings.com/
 * @since      3.0.0
 *
 * @package    Subscriptions_For_Woocommerce
 * @subpackage Subscriptions_For_Woocommerce/admin/partials
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only report filter.
$wps_sfw_today    = current_time( 'Y-m-d' );
$wps_sfw_from_raw = isset( $_GET['wps_sfw_from'] ) ? sanitize_text_field( wp_unslash( $_GET['wps_sfw_from'] ) ) : '';
$wps_sfw_to_raw   = isset( $_GET['wps_sfw_to'] ) ? sanitize_text_field( wp_unslash( $_GET['wps_sfw_to'] ) ) : '';
// phpcs:enable WordPress.Security.NonceVerification.Recommended

$wps_sfw_valid_date = function ( $date ) {
	$parsed = DateTime::createFromFormat( 'Y-m-d', $date );
	return $parsed && $parsed->format( 'Y-m-d' ) === $date;
};

$wps_sfw_from = $wps_sfw_valid_date( $wps_sfw_from_raw ) ? $wps_sfw_from_raw : gmdate( 'Y-m-d', strtotime( $wps_sfw_today . ' -29 days' ) );
$wps_sfw_to   = $wps_sfw_valid_date( $wps_sfw_to_raw ) ? $wps_sfw_to_raw : $wps_sfw_today;

if ( $wps_sfw_from > $wps_sfw_to ) {
	list( $wps_sfw_from, $wps_sfw_to ) = array( $wps_sfw_to, $wps_sfw_from );
}

$wps_sfw_timezone = wp_timezone();
$wps_sfw_from_ts  = ( new DateTimeImmutable( $wps_sfw_from . ' 00:00:00', $wps_sfw_timezone ) )->getTimestamp();
$wps_sfw_to_ts    = ( new DateTimeImmutable( $wps_sfw_to . ' 23:59:59', $wps_sfw_timezone ) )->getTimestamp();
$wps_sfw_report   = WPS_SFW_Cancellation_Survey::get_report( $wps_sfw_from_ts, $wps_sfw_to_ts );
?>
<div class="wps-sfw-cancel-reasons-report">
	<form method="get" class="wps-sfw-cancel-reasons-report__filter">
		<input type="hidden" name="page" value="subscriptions_for_woocommerce_menu">
		<input type="hidden" name="sfw_tab" value="<?php echo esc_attr( WPS_SFW_Cancellation_Survey::TAB_KEY ); ?>">
		<label>
			<?php esc_html_e( 'From', 'subscriptions-for-woocommerce' ); ?>
			<input type="date" name="wps_sfw_from" id="wps_sfw_from" value="<?php echo esc_attr( $wps_sfw_from ); ?>">
		</label>
		<label>
			<?php esc_html_e( 'To', 'subscriptions-for-woocommerce' ); ?>
			<input type="date" name="wps_sfw_to" id="wps_sfw_to" value="<?php echo esc_attr( $wps_sfw_to ); ?>">
		</label>
		<button type="submit" class="button"><?php esc_html_e( 'Filter', 'subscriptions-for-woocommerce' ); ?></button>
	</form>

	<table class="widefat striped wps-sfw-cancel-reasons-report__table">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Reason', 'subscriptions-for-woocommerce' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Count', 'subscriptions-for-woocommerce' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Share', 'subscriptions-for-woocommerce' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $wps_sfw_report['rows'] ) ) : ?>
				<tr class="wps-sfw-cancel-reasons-report__empty">
					<td colspan="3"><?php esc_html_e( 'No cancellation reasons recorded in this date range.', 'subscriptions-for-woocommerce' ); ?></td>
				</tr>
			<?php else : ?>
				<?php foreach ( $wps_sfw_report['rows'] as $wps_sfw_row ) : ?>
					<tr data-reason="<?php echo esc_attr( $wps_sfw_row['slug'] ); ?>">
						<td><?php echo esc_html( $wps_sfw_row['label'] ); ?></td>
						<td class="wps-sfw-cancel-reasons-report__count"><?php echo esc_html( number_format_i18n( $wps_sfw_row['count'] ) ); ?></td>
						<td class="wps-sfw-cancel-reasons-report__share"><?php echo esc_html( number_format_i18n( $wps_sfw_row['share'], 1 ) ); ?>%</td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
		</tbody>
		<?php if ( ! empty( $wps_sfw_report['rows'] ) ) : ?>
			<tfoot>
				<tr>
					<th scope="row"><?php esc_html_e( 'Total', 'subscriptions-for-woocommerce' ); ?></th>
					<th class="wps-sfw-cancel-reasons-report__total"><?php echo esc_html( number_format_i18n( $wps_sfw_report['total'] ) ); ?></th>
					<th>100%</th>
				</tr>
			</tfoot>
		<?php endif; ?>
	</table>
</div>
