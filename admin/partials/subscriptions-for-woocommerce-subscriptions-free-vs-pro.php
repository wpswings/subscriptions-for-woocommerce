<?php
/**
 * ORG vs Pro tab: feature lists per area and the full comparison table.
 *
 * @since      1.0.0
 * @package    Subscriptions_For_Woocommerce
 * @subpackage Subscriptions_For_Woocommerce/admin/partials
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

$wps_sfw_groups      = WPS_SFW_Org_Vs_Pro::grouped();
$wps_sfw_upgrade_url = class_exists( 'WPS_SFW_Upgrade_Triggers' ) ? WPS_SFW_Upgrade_Triggers::upgrade_url( 'org-vs-pro' ) : 'https://wpswings.com/product/subscriptions-for-woocommerce-pro';
$wps_sfw_refund_line = class_exists( 'WPS_SFW_Upgrade_Triggers' ) ? WPS_SFW_Upgrade_Triggers::refund_line() : '';
$wps_sfw_counts      = array(
	'both' => 0,
	'pro'  => 0,
);
foreach ( $wps_sfw_groups as $wps_sfw_group ) {
	foreach ( $wps_sfw_group['features'] as $wps_sfw_feature ) {
		$wps_sfw_avail = WPS_SFW_Org_Vs_Pro::availability( $wps_sfw_feature );
		if ( isset( $wps_sfw_counts[ $wps_sfw_avail ] ) ) {
			++$wps_sfw_counts[ $wps_sfw_avail ];
		}
	}
}

/**
 * Render one comparison cell.
 *
 * @param bool|string $value true, false or a short text.
 * @param string      $plan  ORG or Pro (for screen readers).
 * @return void
 */
$wps_sfw_cell = function ( $value, $plan ) {
	if ( is_string( $value ) && '' !== $value ) {
		echo '<span class="wps-sfw-ovp__yes dashicons dashicons-yes" aria-hidden="true"></span><span class="wps-sfw-ovp__note">' . esc_html( $value ) . '</span>';
	} elseif ( $value ) {
		/* translators: %s: plan name */
		echo '<span class="wps-sfw-ovp__yes dashicons dashicons-yes" role="img" aria-label="' . esc_attr( sprintf( __( 'Included in %s', 'subscriptions-for-woocommerce' ), $plan ) ) . '"></span>';
	} else {
		/* translators: %s: plan name */
		echo '<span class="wps-sfw-ovp__no dashicons dashicons-minus" role="img" aria-label="' . esc_attr( sprintf( __( 'Not in %s', 'subscriptions-for-woocommerce' ), $plan ) ) . '"></span>';
	}
};
?>
<style>
.wps-sfw-ovp{display:flex;flex-direction:column;gap:20px;margin-top:8px}
.wps-sfw-ovp__intro{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:16px}
.wps-sfw-ovp__intro p{margin:4px 0 0;max-width:720px}
.wps-sfw-ovp__stats{display:flex;gap:12px;flex-wrap:wrap}
.wps-sfw-ovp__stat{border:1px solid #e3e6ee;border-radius:10px;padding:10px 14px;min-width:150px;background:#fff}
.wps-sfw-ovp__stat b{display:block;font-size:22px;line-height:1.2}
.wps-sfw-ovp__groups{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:16px 24px;padding:16px 20px 8px}
.wps-sfw-ovp__group h4{margin:0 0 6px;font-size:13px;font-weight:600;text-transform:uppercase;letter-spacing:.03em;color:#5d6475}
.wps-sfw-ovp__list{margin:0;padding:0;list-style:none}
.wps-sfw-ovp__list li{display:flex;gap:10px;align-items:flex-start;padding:8px 0;border-top:1px solid #eef0f5}
.wps-sfw-ovp__list li:first-child{border-top:0}
.wps-sfw-ovp__list strong{display:block}
.wps-sfw-ovp__list small{color:#5d6475}
.wps-sfw-ovp__badge{flex:none;min-width:30px;text-align:center;font-size:11px;font-weight:600;line-height:1;padding:4px 7px;border-radius:999px;white-space:nowrap}
.wps-sfw-ovp__badge--both{background:#e6f6f4;color:#0f766e}
.wps-sfw-ovp__badge--pro{background:#f1eafe;color:#6d28d9}
.wps-sfw-ovp__badge--new{background:#fff4e5;color:#b45309;margin-left:6px}
.wps-sfw-ovp__table{width:100%;border-collapse:collapse}
.wps-sfw-ovp__table th,.wps-sfw-ovp__table td{padding:10px 12px;border-bottom:1px solid #eef0f5;text-align:center;vertical-align:middle}
.wps-sfw-ovp__table th:first-child,.wps-sfw-ovp__table td:first-child{text-align:left}
.wps-sfw-ovp__table .wps-sfw-ovp__group-row td{background:#f6f7fb;font-weight:600;text-align:left}
.wps-sfw-ovp__yes{color:#0f766e}
.wps-sfw-ovp__no{color:#a3a9ba}
.wps-sfw-ovp__note{display:block;font-size:12px;color:#5d6475}
.wps-sfw-ovp__cta{display:flex;flex-wrap:wrap;align-items:center;gap:12px;padding:14px 20px}
@media (max-width:600px){.wps-sfw-ovp__table th,.wps-sfw-ovp__table td{padding:8px 6px}}
</style>

<div class="wps-sfw-ovp" id="wps-sfw-org-vs-pro">
	<div class="wps-sfw-data-card">
		<div class="wps-sfw-data-card__head wps-sfw-ovp__intro">
			<div>
				<div class="wps-sfw-data-card__eyebrow"><?php esc_html_e( 'Compare', 'subscriptions-for-woocommerce' ); ?></div>
				<h3><?php esc_html_e( 'ORG vs Pro', 'subscriptions-for-woocommerce' ); ?></h3>
				<p><?php esc_html_e( 'Everything the free plugin (ORG) includes, and what Subscriptions for WooCommerce Pro adds on top.', 'subscriptions-for-woocommerce' ); ?></p>
			</div>
			<div class="wps-sfw-ovp__stats">
				<div class="wps-sfw-ovp__stat"><b class="wps-sfw-ovp__count-both"><?php echo esc_html( $wps_sfw_counts['both'] ); ?></b><?php esc_html_e( 'Included in ORG', 'subscriptions-for-woocommerce' ); ?></div>
				<div class="wps-sfw-ovp__stat"><b class="wps-sfw-ovp__count-pro"><?php echo esc_html( $wps_sfw_counts['pro'] ); ?></b><?php esc_html_e( 'Added by Pro', 'subscriptions-for-woocommerce' ); ?></div>
			</div>
		</div>
	</div>

	<div class="wps-sfw-data-card">
		<div class="wps-sfw-data-card__head">
			<div class="wps-sfw-data-card__eyebrow"><?php esc_html_e( 'Features', 'subscriptions-for-woocommerce' ); ?></div>
			<h3><?php esc_html_e( 'All features', 'subscriptions-for-woocommerce' ); ?></h3>
		</div>
		<div class="wps-sfw-ovp__groups">
			<?php foreach ( $wps_sfw_groups as $wps_sfw_slug => $wps_sfw_group ) : ?>
				<div class="wps-sfw-ovp__group" data-group="<?php echo esc_attr( $wps_sfw_slug ); ?>">
					<h4><?php echo esc_html( $wps_sfw_group['label'] ); ?></h4>
					<ul class="wps-sfw-ovp__list">
						<?php foreach ( $wps_sfw_group['features'] as $wps_sfw_feature ) : ?>
							<?php $wps_sfw_avail = WPS_SFW_Org_Vs_Pro::availability( $wps_sfw_feature ); ?>
							<li class="wps-sfw-ovp__item" data-availability="<?php echo esc_attr( $wps_sfw_avail ); ?>">
								<span class="wps-sfw-ovp__badge wps-sfw-ovp__badge--<?php echo esc_attr( 'pro' === $wps_sfw_avail ? 'pro' : 'both' ); ?>"><?php echo 'pro' === $wps_sfw_avail ? esc_html__( 'Pro', 'subscriptions-for-woocommerce' ) : esc_html__( 'ORG', 'subscriptions-for-woocommerce' ); ?></span>
								<span>
									<strong>
										<?php echo esc_html( $wps_sfw_feature['title'] ); ?>
										<?php if ( $wps_sfw_feature['new'] ) : ?>
											<span class="wps-sfw-ovp__badge wps-sfw-ovp__badge--new"><?php esc_html_e( 'New in ORG', 'subscriptions-for-woocommerce' ); ?></span>
										<?php endif; ?>
									</strong>
									<small><?php echo esc_html( $wps_sfw_feature['description'] ); ?></small>
								</span>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endforeach; ?>
		</div>
	</div>

	<div class="wps-sfw-data-card">
		<div class="wps-sfw-data-card__head">
			<div class="wps-sfw-data-card__eyebrow"><?php esc_html_e( 'Comparison', 'subscriptions-for-woocommerce' ); ?></div>
			<h3><?php esc_html_e( 'ORG and Pro side by side', 'subscriptions-for-woocommerce' ); ?></h3>
		</div>
		<div class="table-responsive">
			<table class="wps-sfw-ovp__table" id="wps-sfw-org-vs-pro-table">
				<thead>
					<tr>
						<th scope="col" style="width:55%"><?php esc_html_e( 'Feature', 'subscriptions-for-woocommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'ORG (free)', 'subscriptions-for-woocommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Pro', 'subscriptions-for-woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $wps_sfw_groups as $wps_sfw_slug => $wps_sfw_group ) : ?>
						<tr class="wps-sfw-ovp__group-row"><td colspan="3"><?php echo esc_html( $wps_sfw_group['label'] ); ?></td></tr>
						<?php foreach ( $wps_sfw_group['features'] as $wps_sfw_feature ) : ?>
							<tr class="wps-sfw-ovp__row" data-availability="<?php echo esc_attr( WPS_SFW_Org_Vs_Pro::availability( $wps_sfw_feature ) ); ?>">
								<td><?php echo esc_html( $wps_sfw_feature['title'] ); ?></td>
								<td class="wps-sfw-ovp__org"><?php $wps_sfw_cell( $wps_sfw_feature['org'], 'ORG' ); ?></td>
								<td class="wps-sfw-ovp__pro"><?php $wps_sfw_cell( $wps_sfw_feature['pro'], 'Pro' ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>

	<div class="wps-sfw-data-card wps-sfw-ovp__cta">
		<a class="button button-primary wps-sfw-ovp__upgrade" href="<?php echo esc_url( $wps_sfw_upgrade_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade to Pro', 'subscriptions-for-woocommerce' ); ?></a>
		<?php if ( $wps_sfw_refund_line ) : ?>
			<span><?php echo esc_html( $wps_sfw_refund_line ); ?></span>
		<?php endif; ?>
	</div>
</div>
