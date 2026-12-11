<?php
/**
 * WooCommerce Subscriptions migration tab.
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

$wps_sfw_counts   = WPS_SFW_WCS_Migrator::count_source_by_status();
$wps_sfw_pending  = count( WPS_SFW_WCS_Migrator::get_pending_ids() );
$wps_sfw_migrated = count( WPS_SFW_WCS_Migrator::get_migrated_map() );
$wps_sfw_products = count( WPS_SFW_WCS_Migrator::get_source_product_ids() );
$wps_sfw_labels   = array(
	'wc-active'         => __( 'Active', 'subscriptions-for-woocommerce' ),
	'wc-pending-cancel' => __( 'Pending cancellation', 'subscriptions-for-woocommerce' ),
	'wc-on-hold'        => __( 'On hold', 'subscriptions-for-woocommerce' ),
	'wc-pending'        => __( 'Pending', 'subscriptions-for-woocommerce' ),
	'wc-cancelled'      => __( 'Cancelled', 'subscriptions-for-woocommerce' ),
	'wc-expired'        => __( 'Expired', 'subscriptions-for-woocommerce' ),
	'wc-switched'       => __( 'Switched (not imported)', 'subscriptions-for-woocommerce' ),
);
?>
<div class="wps-sfw-wcs-migration">
	<?php if ( WPS_SFW_WCS_Migrator::is_wcs_active() ) : ?>
		<div class="notice notice-warning inline wps-sfw-wcs-migration__wcs-active">
			<p><?php esc_html_e( 'WooCommerce Subscriptions is still active. After the migration, deactivate it so both plugins do not renew the same subscriptions.', 'subscriptions-for-woocommerce' ); ?></p>
		</div>
	<?php endif; ?>

	<p><?php esc_html_e( 'Copy your WooCommerce Subscriptions subscriptions and products into Subscriptions for WooCommerce. Your original WooCommerce Subscriptions subscriptions are not changed, and running the migration again skips anything already imported.', 'subscriptions-for-woocommerce' ); ?></p>

	<table class="widefat striped wps-sfw-wcs-migration__counts">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'WooCommerce Subscriptions status', 'subscriptions-for-woocommerce' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Subscriptions', 'subscriptions-for-woocommerce' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $wps_sfw_counts as $wps_sfw_status => $wps_sfw_count ) : ?>
				<tr data-status="<?php echo esc_attr( $wps_sfw_status ); ?>">
					<td><?php echo esc_html( isset( $wps_sfw_labels[ $wps_sfw_status ] ) ? $wps_sfw_labels[ $wps_sfw_status ] : $wps_sfw_status ); ?></td>
					<td><?php echo esc_html( number_format_i18n( $wps_sfw_count ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<ul class="wps-sfw-wcs-migration__summary">
		<li><?php esc_html_e( 'Waiting to import:', 'subscriptions-for-woocommerce' ); ?> <strong class="wps-sfw-wcs-migration__pending"><?php echo esc_html( number_format_i18n( $wps_sfw_pending ) ); ?></strong></li>
		<li><?php esc_html_e( 'Already imported:', 'subscriptions-for-woocommerce' ); ?> <strong class="wps-sfw-wcs-migration__migrated"><?php echo esc_html( number_format_i18n( $wps_sfw_migrated ) ); ?></strong></li>
		<li><?php esc_html_e( 'Subscription products to convert:', 'subscriptions-for-woocommerce' ); ?> <strong class="wps-sfw-wcs-migration__products"><?php echo esc_html( number_format_i18n( $wps_sfw_products ) ); ?></strong></li>
	</ul>

	<p>
		<label>
			<input type="checkbox" id="wps-sfw-wcs-convert-products" checked>
			<?php esc_html_e( 'Also convert WooCommerce Subscriptions products into Subscriptions for WooCommerce products', 'subscriptions-for-woocommerce' ); ?>
		</label>
	</p>

	<p>
		<button type="button" class="button button-primary" id="wps-sfw-wcs-migrate" <?php disabled( 0 === $wps_sfw_pending && 0 === $wps_sfw_products ); ?>>
			<?php esc_html_e( 'Start migration', 'subscriptions-for-woocommerce' ); ?>
		</button>
	</p>

	<p class="wps-sfw-wcs-migration__status" role="status" aria-live="polite"></p>
	<ul class="wps-sfw-wcs-migration__failed"></ul>
</div>
