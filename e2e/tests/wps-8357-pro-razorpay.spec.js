// @ts-check
/**
 * WPS-8357 (Pro) – Razorpay / UPI recurring via payment links.
 *
 * Needs Pro active (skipped otherwise). Razorpay's API is answered locally by
 * the fixture (fixtures/wps-8357-pro-razorpay.php): no keys, no network. Seeds
 * its own users and product (wps-8345 fixture) and deletes everything after.
 */
const { test, expect } = require( '@playwright/test' );
const { wp, wpFixture, getOption, setOption, loginAsUser } = require( './helpers/wp-cli' );

/** @type {any} */
let seed;
/** @type {any} */
let savedSettings;
let seededOrder = 0;

const proActive = () => 'yes' === wp( [ 'eval', 'echo function_exists( "wps_wsp_get_meta_data" ) ? "yes" : "no";' ] );
const run       = ( scenario ) => wpFixture( 'wps-8357-pro-razorpay.php', [ scenario, String( seed.customer_id ), String( seed.product_id ) ] );

test.describe.configure( { mode: 'serial' } );

test.describe( 'WPS-8357 Pro Razorpay / UPI recurring', () => {
	test.beforeAll( () => {
		test.skip( ! proActive(), 'Pro is not active on this site' );
		savedSettings = getOption( 'woocommerce_razorpay_settings' );
		seed          = wpFixture( 'wps-8345-seed.php', [ 'seed', '1' ] );
	} );

	test.afterAll( () => {
		if ( ! seed ) {
			return;
		}
		if ( seededOrder ) {
			wpFixture( 'wps-8357-pro-razorpay.php', [ 'cleanup', String( seededOrder ) ] );
		}
		wpFixture( 'wps-8345-seed.php', [ 'cleanup', JSON.stringify( seed ) ] );
		setOption( 'woocommerce_razorpay_settings', savedSettings );
	} );

	test( 'Razorpay is allowed for subscription products, other gateways untouched', () => {
		const out = run( 'supported' );
		expect( out.supported ).toBe( true );
		expect( out.other ).toBe( false );
	} );

	test( 'a renewal creates a Razorpay payment link and sends it to the customer', () => {
		const out = run( 'create_link' );
		expect( out.requests_for_other_gateway ).toBe( 0 );
		expect( out.requests ).toHaveLength( 1 );

		const req = out.requests[ 0 ];
		expect( req.url ).toBe( 'https://api.razorpay.com/v1/payment_links' );
		expect( req.auth ).toBe( 'Basic ' + Buffer.from( 'rzp_test_wps8357:secret_wps8357' ).toString( 'base64' ) );
		expect( req.body.amount ).toBe( 49950 );
		expect( req.body.currency ).toBe( 'INR' );
		expect( req.body.reference_id ).toBe( `wps-renewal-${ out.order_id }` );
		expect( req.body.customer ).toEqual( { name: 'Asha Rao', email: 'asha.wps8357@example.invalid', contact: '+919876543210' } );
		expect( req.body.notify ).toEqual( { sms: true, email: true } );
		expect( req.body.notes.wc_order_id ).toBe( String( out.order_id ) );
		expect( req.body.callback_url ).toMatch( /wc-api[=/]wps_wsp_razorpay_renewal/ );
		expect( req.body.callback_url ).toContain( `order_id=${ out.order_id }` );
		expect( req.body.callback_method ).toBe( 'get' );

		expect( out.status ).toBe( 'pending' );
		expect( out.link_id ).toBe( 'plink_wps8357' );
		expect( out.link_url ).toBe( 'https://rzp.io/i/wps8357' );
		expect( out.customer_notes.join( ' ' ) ).toContain( 'https://rzp.io/i/wps8357' );
		expect( out.failed ).toEqual( [] );
	} );

	test( 'missing API keys fail the renewal and fire the failure hook', () => {
		const out = run( 'missing_keys' );
		expect( out.requests ).toHaveLength( 0 );
		expect( out.status ).toBe( 'failed' );
		expect( out.failed ).toEqual( [ 'razorpay_missing_keys' ] );
	} );

	test( 'a Razorpay API error fails the renewal with the reason', () => {
		const out = run( 'api_error' );
		expect( out.status ).toBe( 'failed' );
		expect( out.link_id ).toBe( '' );
		expect( out.failed ).toEqual( [ 'razorpay_payment_link_failed' ] );
		expect( out.notes.join( ' ' ) ).toContain( 'Authentication failed' );
	} );

	test( 'a signed callback marks the renewal paid exactly once', () => {
		const out = run( 'callback' );
		expect( [ 'processing', 'completed' ] ).toContain( out.status_after_first );
		expect( out.status ).toBe( out.status_after_first );
		expect( out.transaction_id ).toBe( 'pay_wps8357' );
		expect( out.notes.filter( ( n ) => n.includes( 'Razorpay renewal payment received' ) ) ).toHaveLength( 1 );
	} );

	test( 'a forged callback or another link leaves the renewal unpaid', () => {
		const out = run( 'bad_callback' );
		expect( out.other_link_matched ).toBe( false );
		expect( out.status ).toBe( 'pending' );
		expect( out.transaction_id ).toBe( '' );
		expect( out.notes.join( ' ' ) ).toContain( 'invalid signature' );
	} );

	test( 'a signed payment_link.paid webhook marks the renewal paid', () => {
		const out = run( 'webhook' );
		expect( out.webhook_result ).toBe( true );
		expect( [ 'processing', 'completed' ] ).toContain( out.status );
		expect( out.transaction_id ).toBe( 'pay_wh8357' );
	} );

	test( 'a webhook with a wrong signature is ignored', () => {
		const out = run( 'bad_webhook' );
		expect( out.webhook_result ).toBe( false );
		expect( out.status ).toBe( 'pending' );
	} );

	test( 'customer sees the payment link on the renewal order in My Account', async ( { page, context, baseURL } ) => {
		const out   = run( 'seed' );
		seededOrder = out.order_id;
		await loginAsUser( context, seed.customer_id, baseURL );
		await page.goto( out.view_url );
		const link = page.locator( '.woocommerce-OrderUpdates a[href="https://rzp.io/i/wps8357"], .woocommerce-OrderUpdate a[href="https://rzp.io/i/wps8357"]' );
		await expect( page.getByText( 'Your subscription renewal is due' ) ).toBeVisible();
		await expect( link.first() ).toBeVisible();
	} );
} );
