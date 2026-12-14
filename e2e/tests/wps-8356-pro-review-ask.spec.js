// @ts-check
/**
 * WPS-8356 (Pro) – Review ask after 10 successful renewals.
 *
 * Needs Pro active (skipped otherwise). Seeds its own admin (wps-8345 fixture),
 * restores the review option / count cache and deletes created orders after.
 */
const { test, expect } = require( '@playwright/test' );
const { wp, wpFixture, getOption, setOption, loginAsUser } = require( './helpers/wp-cli' );

const DONE  = 'wps_wsp_review_ask_done';
const CACHE = 'wps_wsp_successful_renewals_count';
const OPTIONS = [ DONE, 'wps_sfw_onboarding_data_skipped', 'wps_sfw_multistep_done' ];

/** @type {Record<string, any>} */
const saved = {};
/** @type {any} */
let seed;
const createdOrders = [];

const proActive = () => 'yes' === wp( [ 'eval', 'echo class_exists( "WPS_WSP_Review_Ask" ) ? "yes" : "no";' ] );
const setCount  = ( n ) => wp( [ 'eval', `set_transient( '${ CACHE }', ${ Number( n ) }, HOUR_IN_SECONDS );` ] );
const notice    = ( page ) => page.locator( '.wps-wsp-review-ask' );
const renewalOrder = ( status ) => {
	const id = Number( wp( [ 'eval', `$o = wc_create_order( array( 'customer_id' => ${ seed.customer_id } ) ); $o->add_product( wc_get_product( ${ seed.product_id } ), 1 ); $o->calculate_totals(); $o->update_meta_data( 'wps_sfw_renewal_order', 'yes' ); $o->set_status( '${ status }' ); $o->save(); echo $o->get_id();` ] ) );
	createdOrders.push( id );
	return id;
};
const freshCount = () => Number( wp( [ 'eval', `delete_transient( '${ CACHE }' ); echo WPS_WSP_Review_Ask::successful_renewals();` ] ) );

test.describe.configure( { mode: 'serial' } );

test.describe( 'WPS-8356 Pro review ask', () => {
	test.beforeAll( () => {
		test.skip( ! proActive(), 'Pro is not active on this site' );
		for ( const name of OPTIONS ) {
			saved[ name ] = getOption( name );
		}
		saved.cache = wp( [ 'eval', `echo wp_json_encode( get_transient( '${ CACHE }' ) );` ] );
		setOption( 'wps_sfw_onboarding_data_skipped', Math.floor( Date.now() / 1000 ) );
		setOption( 'wps_sfw_multistep_done', 'yes' );
		setOption( DONE, null );
		seed = wpFixture( 'wps-8345-seed.php', [ 'seed', '1' ] );
	} );

	test.afterAll( () => {
		if ( ! seed ) {
			return;
		}
		for ( const id of createdOrders ) {
			wp( [ 'eval', `$o = wc_get_order( ${ id } ); if ( $o ) { $o->delete( true ); }` ] );
		}
		wpFixture( 'wps-8345-seed.php', [ 'cleanup', JSON.stringify( seed ) ] );
		for ( const name of OPTIONS ) {
			setOption( name, saved[ name ] );
		}
		const cache = JSON.parse( saved.cache );
		wp( [ 'eval', false === cache ? `delete_transient( '${ CACHE }' );` : `set_transient( '${ CACHE }', ${ Number( cache ) }, HOUR_IN_SECONDS );` ] );
	} );

	test( 'only paid renewal orders count, up to 10', () => {
		const existing = freshCount();
		if ( existing >= 10 ) {
			expect( existing ).toBe( 10 );
			return;
		}
		for ( let i = existing; i < 9; i++ ) {
			renewalOrder( 'completed' );
		}
		expect( freshCount() ).toBe( 9 );

		// Unpaid renewals and normal orders do not count.
		renewalOrder( 'pending' );
		renewalOrder( 'failed' );
		expect( freshCount() ).toBe( 9 );

		renewalOrder( 'processing' );
		expect( freshCount() ).toBe( 10 );
	} );

	test( 'no notice below 10 successful renewals', async ( { page, context, baseURL } ) => {
		setCount( 9 );
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( '/wp-admin/index.php' );
		await expect( page.locator( '#wpbody-content' ) ).toBeVisible();
		await expect( notice( page ) ).toHaveCount( 0 );
	} );

	test( 'at 10 renewals the notice shows on the dashboard and plugin screen, with no incentive', async ( { page, context, baseURL } ) => {
		setCount( 10 );
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( '/wp-admin/index.php' );
		await expect( notice( page ) ).toHaveCount( 1 );
		await expect( notice( page ) ).toContainText( '10 successful subscription renewals' );
		await expect( notice( page ).locator( '.wps-wsp-review-ask__review' ) ).toHaveText( 'Leave a review' );
		await expect( notice( page ).locator( '.wps-wsp-review-ask__dismiss' ) ).toHaveText( 'Dismiss' );
		await expect( notice( page ) ).not.toContainText( /coupon|discount|free|reward|% off/i );

		await page.goto( '/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu' );
		await expect( notice( page ) ).toHaveCount( 1 );

		// Unrelated admin screens stay clean.
		await page.goto( '/wp-admin/edit.php' );
		await expect( page.locator( '#wpbody-content' ) ).toBeVisible();
		await expect( notice( page ) ).toHaveCount( 0 );
	} );

	test( 'users without manage_woocommerce never see it', () => {
		setCount( 10 );
		const out = wp( [ 'eval', `wp_set_current_user( ${ seed.customer_id } ); set_current_screen( 'dashboard' ); echo WPS_WSP_Review_Ask::should_show() ? 'yes' : 'no';` ] );
		expect( out ).toBe( 'no' );
	} );

	test( 'a forged action without a valid nonce changes nothing', async ( { page, context, baseURL } ) => {
		setCount( 10 );
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( '/wp-admin/index.php?wps_wsp_review_ask=dismiss&_wpnonce=bad' );
		expect( getOption( DONE ) ).toBeNull();
		await expect( notice( page ) ).toHaveCount( 1 );
	} );

	test( 'Dismiss hides it for good', async ( { page, context, baseURL } ) => {
		setCount( 10 );
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( '/wp-admin/index.php' );
		await notice( page ).locator( '.wps-wsp-review-ask__dismiss' ).click();
		await page.waitForURL( ( url ) => ! url.search.includes( 'wps_wsp_review_ask' ) );
		await expect( notice( page ) ).toHaveCount( 0 );
		expect( getOption( DONE ).action ).toBe( 'dismiss' );

		await page.goto( '/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu' );
		await expect( page.locator( '#wpbody-content' ) ).toBeVisible();
		await expect( notice( page ) ).toHaveCount( 0 );
	} );

	test( 'Leave a review sends the owner to the review page and hides it for good', async ( { page, context, baseURL } ) => {
		setOption( DONE, null );
		setCount( 10 );
		// Keep the test offline: answer the wordpress.org request locally.
		await context.route( 'https://wordpress.org/**', ( route ) => route.fulfill( { status: 200, contentType: 'text/html', body: '<p>review page</p>' } ) );
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( '/wp-admin/index.php' );
		const href = await notice( page ).locator( '.wps-wsp-review-ask__review' ).getAttribute( 'href' );
		await page.goto( String( href ) );
		expect( page.url() ).toContain( 'wordpress.org/support/plugin/subscriptions-for-woocommerce/reviews' );
		expect( getOption( DONE ).action ).toBe( 'review' );

		await page.goto( '/wp-admin/index.php' );
		await expect( page.locator( '#wpbody-content' ) ).toBeVisible();
		await expect( notice( page ) ).toHaveCount( 0 );
	} );
} );
