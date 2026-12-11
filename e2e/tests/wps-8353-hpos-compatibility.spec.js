// @ts-check
/**
 * WPS-8353 – HPOS fixes and compatibility matrix.
 *
 * Seeds its own subscription (wps-8345 fixture) and restores everything after.
 */
const { test, expect } = require( '@playwright/test' );
const { wp, wpFixture, getOption, setOption, loginAsUser } = require( './helpers/wp-cli' );

const OPTIONS = [ 'wps_sfw_onboarding_data_skipped', 'wps_sfw_multistep_done' ];
const STATUS  = '/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=subscriptions-for-woocommerce-system-status';

/** @type {Record<string, any>} */
const saved = {};
/** @type {any} */
let seed;
let parentId = 0;

const hposOn = () => 'yes' === wp( [ 'eval', 'echo Automattic\\WooCommerce\\Utilities\\OrderUtil::custom_orders_table_usage_is_enabled() ? "yes" : "no";' ] );

test.describe.configure( { mode: 'serial' } );

test.describe( 'WPS-8353 HPOS and compatibility matrix', () => {
	test.beforeAll( () => {
		for ( const name of OPTIONS ) {
			saved[ name ] = getOption( name );
		}
		setOption( 'wps_sfw_onboarding_data_skipped', Math.floor( Date.now() / 1000 ) );
		setOption( 'wps_sfw_multistep_done', 'yes' );
		seed = wpFixture( 'wps-8345-seed.php', [ 'seed', '1' ] );

		// Give the subscription a real parent order.
		parentId = Number( wp( [ 'eval', `$o = wc_create_order( array( 'customer_id' => ${ seed.customer_id } ) ); $o->add_product( wc_get_product( ${ seed.product_id } ), 1 ); $o->calculate_totals(); $o->set_status( 'completed' ); $o->save(); wps_sfw_update_meta_data( ${ seed.subscription_ids[ 0 ] }, 'wps_parent_order', $o->get_id() ); echo $o->get_id();` ] ) );
	} );

	test.afterAll( () => {
		if ( parentId ) {
			wp( [ 'eval', `$o = wc_get_order( ${ parentId } ); if ( $o ) { $o->delete( true ); }` ] );
		}
		if ( seed ) {
			wpFixture( 'wps-8345-seed.php', [ 'cleanup', JSON.stringify( seed ) ] );
		}
		for ( const name of OPTIONS ) {
			setOption( name, saved[ name ] );
		}
	} );

	test( 'System Status shows the compatibility matrix', async ( { page, context, baseURL } ) => {
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( STATUS );

		const table = page.locator( '#wps-sfw-compatibility' );
		for ( const check of [ 'wordpress', 'woocommerce', 'php', 'hpos', 'checkout', 'features' ] ) {
			await expect( table.locator( `tr[data-check="${ check }"]` ) ).toHaveCount( 1 );
		}
		const features = table.locator( 'tr[data-check="features"]' );
		await expect( features ).toHaveAttribute( 'data-status', 'ok' );
		await expect( features ).toContainText( 'custom_order_tables' );
		await expect( features ).toContainText( 'cart_checkout_blocks' );
		await expect( table.locator( 'tr[data-check="hpos"]' ) ).toContainText( hposOn() ? 'High-performance order storage' : 'WordPress posts storage' );
	} );

	test( 'version status: below minimum, newer than tested, patch of tested', () => {
		const out = wp( [ 'eval', 'echo wp_json_encode( array( WPS_SFW_Compatibility::version_status( "6.5", "6.7", "7.2" ), WPS_SFW_Compatibility::version_status( "7.3", "6.7", "7.2" ), WPS_SFW_Compatibility::version_status( "7.2.4", "6.7", "7.2" ), WPS_SFW_Compatibility::version_status( "8.4.1", "7.4" ) ) );' ] );
		expect( out ).toBe( '["error","warning","ok","ok"]' );
	} );

	test( 'a trashed parent order is not valid (HPOS)', () => {
		test.skip( ! hposOn(), 'HPOS is not enabled on this site' );
		expect( wp( [ 'eval', `echo wp_json_encode( wps_sfw_check_valid_order( ${ parentId } ) );` ] ) ).toBe( 'true' );
		wp( [ 'eval', `wc_get_order( ${ parentId } )->delete( false );` ] );
		try {
			expect( wp( [ 'eval', `echo wp_json_encode( wps_sfw_check_valid_order( ${ parentId } ) );` ] ) ).toBe( 'false' );
		} finally {
			wp( [ 'eval', `$o = wc_get_order( ${ parentId } ); $o->set_status( 'completed' ); $o->save();` ] );
		}
	} );

	test( 'subscriptions of a trashed parent order leave the admin list (HPOS)', async ( { page, context, baseURL } ) => {
		test.skip( ! hposOn(), 'HPOS is not enabled on this site' );
		await loginAsUser( context, seed.admin_id, baseURL );
		const id  = seed.subscription_ids[ 0 ];
		const url = `/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=subscriptions-for-woocommerce-subscriptions-table&s=${ id }`;

		await page.goto( url );
		await expect( page.locator( 'tbody .column-subscription_id', { hasText: String( id ) } ) ).toHaveCount( 1 );

		wp( [ 'eval', `wc_get_order( ${ parentId } )->delete( false );` ] );
		try {
			await page.goto( url );
			await expect( page.locator( 'tbody .column-subscription_id', { hasText: String( id ) } ) ).toHaveCount( 0 );
		} finally {
			wp( [ 'eval', `$o = wc_get_order( ${ parentId } ); $o->set_status( 'completed' ); $o->save();` ] );
		}
	} );
} );
