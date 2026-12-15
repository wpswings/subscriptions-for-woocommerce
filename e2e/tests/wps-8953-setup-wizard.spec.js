// @ts-check
/**
 * WPS-8953 (Org) – Basic setup wizard: key settings step, review, "You're all set"
 * screen and "Run setup wizard again".
 *
 * Runs the real wizard on the plugin's main menu. Every option it touches is
 * saved first and restored after, and the product it creates is deleted. The
 * wizard is pointed at a new product so an existing setup product is never changed.
 * Main flow runs with Pro off; a last block checks Pro-handled settings are hidden.
 */
const { test, expect } = require( '@playwright/test' );
const { wp, wpFixture, getOption, setOption, loginAsUser } = require( './helpers/wp-cli' );

const PRO     = 'woocommerce-subscriptions-pro';
const MENU    = '/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu';
const GENERAL = MENU + '&sfw_tab=subscriptions-for-woocommerce-general';
const REMIND  = 'woocommerce_wps_wsp_recurring_reminder_settings';
const OPTIONS = [
	'wps_sfw_multistep_done', 'wps_sfw_multistep_product_create_done', 'wps_sfw_multistep_product_id',
	'wps_sfw_enable_plugin', 'wps_sfw_add_to_cart_text', 'wps_sfw_place_order_button_text', 'wps_sfw_enable_tracking',
	'wps_sfw_cancel_subscription_for_customer', 'wsp_enable_automatic_retry_failed_attempts', 'wsp_allow_multiple_quantity_subscription',
	'wsp_send_before_recurring_reminder', REMIND, 'woocommerce_wps_paypal_settings', 'wps_sfw_onboarding_data_skipped',
];

/** @type {Record<string, any>} */
const saved = {};
let proWasActive = false;
/** @type {any} */
let seed;
const createdProducts = [];

const proActive = () => 'yes' === wp( [ 'eval', `echo in_array( '${ PRO }/${ PRO }.php', (array) get_option( 'active_plugins', array() ), true ) ? 'yes' : 'no';` ] );
const freshSetup = () => {
	for ( const name of [ 'wps_sfw_multistep_done', 'wps_sfw_cancel_subscription_for_customer', 'wsp_enable_automatic_retry_failed_attempts', 'wsp_allow_multiple_quantity_subscription', 'wsp_send_before_recurring_reminder', REMIND ] ) {
		setOption( name, null );
	}
	setOption( 'wps_sfw_multistep_product_create_done', 'no' );
	setOption( 'wps_sfw_multistep_product_id', 0 );
	setOption( 'wps_sfw_onboarding_data_skipped', Math.floor( Date.now() / 1000 ) );
};
const sw = ( page, name ) => page.locator( `input[name="${ name }"]` );
const next = ( page ) => page.getByRole( 'button', { name: 'Next' } ).click();
// Click the visible switch (as a user would) until it has the wanted state.
const setSwitch = async ( page, name, on ) => {
	if ( ( await sw( page, name ).isChecked() ) !== on ) {
		await page.locator( `[data-setting="${ name }"] .MuiFormControlLabel-root` ).click();
	}
	await ( on ? expect( sw( page, name ) ).toBeChecked() : expect( sw( page, name ) ).not.toBeChecked() );
};

test.describe.configure( { mode: 'serial' } );

test.beforeAll( () => {
	proWasActive = proActive();
	for ( const name of OPTIONS ) {
		saved[ name ] = getOption( name );
	}
	if ( proActive() ) {
		wp( [ 'plugin', 'deactivate', PRO ] );
	}
	seed = wpFixture( 'wps-8345-seed.php', [ 'seed', '1' ] );
} );

test.afterAll( () => {
	const pid = Number( getOption( 'wps_sfw_multistep_product_id' ) || 0 );
	if ( pid && ! createdProducts.includes( pid ) ) {
		createdProducts.push( pid );
	}
	for ( const id of createdProducts ) {
		wp( [ 'eval', `wp_delete_post( ${ id }, true );` ] );
	}
	if ( seed ) {
		wpFixture( 'wps-8345-seed.php', [ 'cleanup', JSON.stringify( seed ) ] );
	}
	if ( proWasActive && ! proActive() ) {
		wp( [ 'plugin', 'activate', PRO ] );
	}
	for ( const name of OPTIONS ) {
		setOption( name, saved[ name ] );
	}
} );

test.describe( 'free plugin (Pro off)', () => {
	test( 'first visit opens the wizard with the new Key Settings step and recommended choices', async ( { page, context, baseURL } ) => {
		freshSetup();
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( MENU );
		await expect( page.locator( '.wpsMsfWrapper' ) ).toBeVisible();
		await expect( page.locator( '.wpsStepper' ) ).toContainText( 'Key Settings' );
		await expect( page.locator( '.MuiStepLabel-label' ) ).toHaveCount( 5 );

		await next( page );
		await expect( page.locator( 'h3.wps-title' ) ).toHaveText( 'Key Settings' );
		for ( const name of [ 'CancelByCustomer', 'RetryFailed', 'MultipleQuantity', 'ReminderEmail' ] ) {
			await expect( sw( page, name ) ).toHaveCount( 1 );
		}
		await expect( sw( page, 'CancelByCustomer' ) ).toBeChecked();
		await expect( sw( page, 'RetryFailed' ) ).toBeChecked();
		await expect( sw( page, 'MultipleQuantity' ) ).not.toBeChecked();
		await expect( sw( page, 'ReminderEmail' ) ).not.toBeChecked();
		await expect( page.locator( '#ReminderDays' ) ).toHaveCount( 0 );
	} );

	test( 'walk through every step, review, finish and see what to do next', async ( { page, context, baseURL } ) => {
		freshSetup();
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( MENU );
		await expect( page.locator( '.wpsMsfWrapper' ) ).toBeVisible();

		// 1. General settings (defaults).
		await next( page );

		// 2. Key settings.
		await setSwitch( page, 'MultipleQuantity', true );
		await setSwitch( page, 'ReminderEmail', true );
		await expect( page.locator( '#ReminderDays' ) ).toHaveValue( '7' );
		await page.locator( '#ReminderDays' ).fill( '10' );
		await next( page );

		// 3. Subscription product.
		await expect( page.locator( 'h3.wps-title' ) ).toHaveText( 'Create Subscription Product' );
		await page.locator( '#ProductName' ).fill( 'WPS-8953 Coffee Club' );
		await page.locator( '#ProductPrice' ).fill( '12' );
		await next( page );

		// 4. Payment gateways.
		await next( page );

		// 5. Review and finish.
		await expect( page.locator( 'h3.wps-title' ) ).toHaveText( 'Review and finish' );
		const summary = page.locator( '.wpsSetupSummary' );
		await expect( summary.locator( '[data-summary="plugin"]' ) ).toContainText( 'Enabled' );
		await expect( summary.locator( '[data-summary="product"]' ) ).toContainText( 'WPS-8953 Coffee Club' );
		await expect( summary.locator( '[data-summary="cancel"]' ) ).toContainText( 'Yes' );
		await expect( summary.locator( '[data-summary="retry"]' ) ).toContainText( 'Yes' );
		await expect( summary.locator( '[data-summary="reminder"]' ) ).toContainText( '10 days before' );
		await page.getByRole( 'button', { name: 'Finish' } ).click();

		// Done screen with next steps (no automatic redirect).
		await expect( page.locator( '.wpsSetupComplete' ) ).toBeVisible( { timeout: 30000 } );
		await expect( page.locator( '.wpsSetupComplete h2' ) ).toHaveText( "You're all set" );
		const pid = Number( getOption( 'wps_sfw_multistep_product_id' ) );
		createdProducts.push( pid );
		await expect( page.locator( '.wpsSetupNext__product_edit' ) ).toHaveAttribute( 'href', new RegExp( `post=${ pid }&action=edit` ) );
		await expect( page.locator( '.wpsSetupNext__product_view' ) ).toHaveCount( 1 );
		await expect( page.locator( '.wpsSetupNext__payments' ) ).toHaveAttribute( 'href', /tab=checkout/ );
		await expect( page.locator( '.wpsSetupNext__subscriptions' ) ).toHaveCount( 1 );
		await expect( page.locator( '.wpsSetupDashboard' ) ).toHaveAttribute( 'href', /sfw_tab=subscriptions-for-woocommerce-general/ );
		await page.waitForTimeout( 2000 );
		await expect( page.locator( '.wpsSetupComplete' ) ).toBeVisible();

		// Saved.
		expect( getOption( 'wps_sfw_multistep_done' ) ).toBe( 'yes' );
		expect( getOption( 'wps_sfw_enable_plugin' ) ).toBe( 'on' );
		expect( getOption( 'wps_sfw_cancel_subscription_for_customer' ) ).toBe( 'on' );
		expect( getOption( 'wsp_enable_automatic_retry_failed_attempts' ) ).toBe( 'on' );
		expect( getOption( 'wsp_allow_multiple_quantity_subscription' ) ).toBe( 'on' );
		expect( getOption( REMIND ).enabled ).toBe( 'yes' );
		expect( String( getOption( 'wsp_send_before_recurring_reminder' ) ) ).toBe( '10' );
		expect( wp( [ 'eval', `$p = wc_get_product( ${ pid } ); echo $p->get_name(), '|', $p->get_price(), '|', get_post_meta( ${ pid }, '_wps_sfw_product', true );` ] ) ).toBe( 'WPS-8953 Coffee Club|12|yes' );
	} );

	test( 'after setup the main menu shows the settings with "Run setup wizard again"', async ( { page, context, baseURL } ) => {
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( MENU );
		await expect( page.locator( '.wpsMsfWrapper' ) ).toHaveCount( 0 );
		await page.goto( GENERAL );
		const link = page.locator( '.wps-sfw-run-setup__link' );
		await expect( link ).toHaveText( 'Run setup wizard again' );

		// Only on the General tab.
		await page.goto( MENU + '&sfw_tab=subscriptions-for-woocommerce-system-status' );
		await expect( page.locator( '#wpbody-content' ) ).toBeVisible();
		await expect( page.locator( '.wps-sfw-run-setup__link' ) ).toHaveCount( 0 );
	} );

	test( 'running it again reopens the wizard with the saved choices and updates the same product', async ( { page, context, baseURL } ) => {
		const pid = Number( getOption( 'wps_sfw_multistep_product_id' ) );
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( GENERAL );
		await page.locator( '.wps-sfw-run-setup__link' ).click();
		await expect( page.locator( '.wpsMsfWrapper' ) ).toBeVisible();
		expect( getOption( 'wps_sfw_multistep_done' ) ).toBeNull();

		await next( page );
		await expect( sw( page, 'MultipleQuantity' ) ).toBeChecked();
		await expect( sw( page, 'ReminderEmail' ) ).toBeChecked();
		await expect( page.locator( '#ReminderDays' ) ).toHaveValue( '10' );
		await setSwitch( page, 'RetryFailed', false );
		await next( page );
		await expect( page.locator( '#ProductName' ) ).toHaveValue( 'WPS-8953 Coffee Club' );
		await next( page );
		await next( page );
		await page.getByRole( 'button', { name: 'Finish' } ).click();
		await expect( page.locator( '.wpsSetupComplete' ) ).toBeVisible( { timeout: 30000 } );

		expect( getOption( 'wsp_enable_automatic_retry_failed_attempts' ) ).toBe( '' );
		expect( Number( getOption( 'wps_sfw_multistep_product_id' ) ) ).toBe( pid );
	} );

	test( 'a forged restart link changes nothing', async ( { page, context, baseURL } ) => {
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( MENU + '&wps_sfw_run_setup=1&_wpnonce=bad' );
		expect( getOption( 'wps_sfw_multistep_done' ) ).toBe( 'yes' );
	} );

	test( 'an older wizard request without the new fields leaves those settings alone', () => {
		setOption( 'wps_sfw_cancel_subscription_for_customer', 'on' );
		setOption( 'wsp_allow_multiple_quantity_subscription', 'on' );
		wp( [ 'eval', `WPS_SFW_Setup_Wizard::save_key_settings( array( 'EnablePlugin' => 'true', 'consetCheck' => 'no' ) );` ] );
		expect( getOption( 'wps_sfw_cancel_subscription_for_customer' ) ).toBe( 'on' );
		expect( getOption( 'wsp_allow_multiple_quantity_subscription' ) ).toBe( 'on' );

		// Sent fields are saved; reminder days are kept between 1 and 60.
		wp( [ 'eval', `WPS_SFW_Setup_Wizard::save_key_settings( array( 'CancelByCustomer' => 'false', 'ReminderDays' => '400' ) );` ] );
		expect( getOption( 'wps_sfw_cancel_subscription_for_customer' ) ).toBe( '' );
		expect( String( getOption( 'wsp_send_before_recurring_reminder' ) ) ).toBe( '60' );
	} );
} );

test.describe( 'with Pro active', () => {
	test.beforeAll( () => {
		test.skip( ! proWasActive, 'Pro is not installed/active on this site' );
		wp( [ 'plugin', 'activate', PRO ] );
	} );

	test( 'Pro-handled retry is not offered or changed by the wizard', async ( { page, context, baseURL } ) => {
		freshSetup();
		setOption( 'wsp_enable_automatic_retry_failed_attempts', 'on' );
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( MENU );
		await expect( page.locator( '.wpsMsfWrapper' ) ).toBeVisible();
		await next( page );
		await expect( sw( page, 'CancelByCustomer' ) ).toHaveCount( 1 );
		await expect( sw( page, 'RetryFailed' ) ).toHaveCount( 0 );
		await expect( sw( page, 'MultipleQuantity' ) ).toHaveCount( 1 );

		// Even a crafted request cannot change it while Pro handles retries.
		wp( [ 'eval', `WPS_SFW_Setup_Wizard::save_key_settings( array( 'RetryFailed' => 'false' ) );` ] );
		expect( getOption( 'wsp_enable_automatic_retry_failed_attempts' ) ).toBe( 'on' );
		setOption( 'wps_sfw_multistep_done', 'yes' );
	} );
} );
