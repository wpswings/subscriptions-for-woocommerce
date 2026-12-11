// @ts-check
/**
 * WPS-8350 – Prompt when a Pro-only payment gateway is selected.
 *
 * Installs a temporary must-use plugin with a fake `eway` gateway, runs with
 * Pro switched off (taken out of `active_plugins` without running its hooks)
 * and removes / restores everything afterwards.
 */
const fs   = require( 'fs' );
const path = require( 'path' );
const { test, expect } = require( '@playwright/test' );
const { wp, getOption, setOption, loginAsUser } = require( './helpers/wp-cli' );

const PRO     = 'woocommerce-subscriptions-pro/woocommerce-subscriptions-pro.php';
const OPTIONS = [ 'active_plugins', 'wps_sfw_pro_gateway_prompts_dismissed', 'woocommerce_eway_settings', 'wps_sfw_onboarding_data_skipped', 'wps_sfw_multistep_done' ];
const SECTION = '/wp-admin/admin.php?page=wc-settings&tab=checkout&section=eway';
const LIST    = '/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=subscriptions-for-woocommerce-general';
const DASH    = '/wp-admin/';

/** @type {Record<string, any>} */
const saved = {};
let adminId = 0;
let muFile  = '';

function setPro( active ) {
	const plugins = ( saved.active_plugins || [] ).filter( ( p ) => p !== PRO );
	if ( active && ( saved.active_plugins || [] ).includes( PRO ) ) {
		plugins.push( PRO );
	}
	setOption( 'active_plugins', plugins );
}

test.describe.configure( { mode: 'serial' } );

test.describe( 'WPS-8350 Pro-only gateway prompt', () => {
	test.beforeAll( () => {
		for ( const name of OPTIONS ) {
			saved[ name ] = getOption( name );
		}
		setOption( 'wps_sfw_onboarding_data_skipped', Math.floor( Date.now() / 1000 ) );
		setOption( 'wps_sfw_multistep_done', 'yes' );
		setOption( 'wps_sfw_pro_gateway_prompts_dismissed', null );
		setOption( 'woocommerce_eway_settings', null );
		setPro( false );

		const muDir = wp( [ 'eval', 'echo WPMU_PLUGIN_DIR;' ] );
		fs.mkdirSync( muDir, { recursive: true } );
		muFile = path.join( muDir, 'wps-e2e-fake-eway-gateway.php' );
		fs.copyFileSync( path.join( __dirname, 'fixtures', 'wps-8350-fake-gateway.php' ), muFile );

		adminId = Number( wp( [ 'eval', `$s = wp_generate_password( 6, false ); echo wp_insert_user( array( 'user_login' => 'wps8350_admin_' . $s, 'user_email' => 'wps8350_' . $s . '@example.invalid', 'user_pass' => wp_generate_password( 32 ), 'role' => 'administrator' ) );` ] ) );
	} );

	test.afterAll( () => {
		if ( muFile && fs.existsSync( muFile ) ) {
			fs.unlinkSync( muFile );
		}
		for ( const name of OPTIONS ) {
			setOption( name, saved[ name ] );
		}
		if ( adminId ) {
			wp( [ 'eval', `require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( ${ adminId } );` ] );
		}
	} );

	test.beforeEach( async ( { context, baseURL } ) => {
		await loginAsUser( context, adminId, baseURL );
	} );

	test( 'opening a Pro-only gateway shows the prompt', async ( { page } ) => {
		await page.goto( SECTION );
		const notice = page.locator( '.wps-sfw-pro-gateway-notice[data-gateway="eway"]' );
		await expect( notice ).toBeVisible();
		await expect( notice ).toContainText( 'eWAY (e2e) needs Subscriptions for WooCommerce Pro for subscriptions' );
		await expect( notice ).toContainText( 'will not see eWAY (e2e) at checkout' );
		await expect( notice.locator( '.wps-sfw-pro-gateway-notice__refund' ) ).toContainText( '30-day' );
		await expect( notice.locator( '.wps-sfw-pro-gateway-notice__cta' ) ).toHaveAttribute( 'href', /utm_campaign=pro-gateway-eway/ );
	} );

	test( 'gateways the free plugin can use get no prompt', async ( { page } ) => {
		await page.goto( '/wp-admin/admin.php?page=wc-settings&tab=checkout&section=bacs' );
		await expect( page.locator( '.wps-sfw-pro-gateway-notice' ) ).toHaveCount( 0 );
		expect( wp( [ 'eval', 'echo wp_json_encode( array( WPS_SFW_Upgrade_Triggers::is_pro_only_gateway( "stripe" ), WPS_SFW_Upgrade_Triggers::is_pro_only_gateway( "stripe_sepa" ), WPS_SFW_Upgrade_Triggers::is_pro_only_gateway( "bacs" ), WPS_SFW_Upgrade_Triggers::is_pro_only_gateway( "woocommerce_payments" ), WPS_SFW_Upgrade_Triggers::is_pro_only_gateway( "ppcp-gateway" ) ) );' ] ) ).toBe( '[false,false,false,true,true]' );
	} );

	test( 'plugin screens and dashboard prompt only once the gateway is enabled', async ( { page } ) => {
		await page.goto( LIST );
		await expect( page.locator( '.wps-sfw-pro-gateway-notice[data-gateway="eway"]' ) ).toHaveCount( 0 );

		await page.goto( SECTION );
		await page.locator( '#woocommerce_eway_enabled' ).check();
		await page.locator( 'button[name="save"]' ).click();
		await page.waitForLoadState( 'domcontentloaded' );
		expect( getOption( 'woocommerce_eway_settings' ).enabled ).toBe( 'yes' );

		await page.goto( LIST );
		await expect( page.locator( '.wps-sfw-pro-gateway-notice[data-gateway="eway"]' ) ).toBeVisible();
		await page.goto( DASH );
		await expect( page.locator( '.wps-sfw-pro-gateway-notice[data-gateway="eway"]' ) ).toBeVisible();
	} );

	test( 'dismiss hides it until the gateway is enabled again', async ( { page } ) => {
		await page.goto( SECTION );
		await page.locator( '.wps-sfw-pro-gateway-notice[data-gateway="eway"] .wps-sfw-pro-gateway-notice__dismiss' ).click();
		await page.waitForLoadState( 'domcontentloaded' );
		expect( page.url() ).not.toContain( 'wps_sfw_dismiss_pro_gateway' );
		await expect( page.locator( '.wps-sfw-pro-gateway-notice[data-gateway="eway"]' ) ).toHaveCount( 0 );
		await page.goto( LIST );
		await expect( page.locator( '.wps-sfw-pro-gateway-notice[data-gateway="eway"]' ) ).toHaveCount( 0 );

		// Disable, then enable again: the prompt comes back.
		await page.goto( SECTION );
		await page.locator( '#woocommerce_eway_enabled' ).uncheck();
		await page.locator( 'button[name="save"]' ).click();
		await page.waitForLoadState( 'domcontentloaded' );
		await page.locator( '#woocommerce_eway_enabled' ).check();
		await page.locator( 'button[name="save"]' ).click();
		await page.waitForLoadState( 'domcontentloaded' );

		await page.goto( LIST );
		await expect( page.locator( '.wps-sfw-pro-gateway-notice[data-gateway="eway"]' ) ).toBeVisible();
	} );

	test( 'never shown with Pro active', async ( { page } ) => {
		test.skip( ! ( saved.active_plugins || [] ).includes( PRO ), 'Pro is not installed/active on this site' );
		setPro( true );
		try {
			await page.goto( SECTION );
			await expect( page.locator( '.wps-sfw-pro-gateway-notice' ) ).toHaveCount( 0 );
		} finally {
			setPro( false );
		}
	} );
} );
