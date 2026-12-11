// @ts-check
/**
 * WPS-8349 – One-time notice at 25 / 100 active subscribers with MRR.
 *
 * Runs with Pro switched off (taken out of `active_plugins` without running
 * its hooks) and tops the site up to exactly 25 and then 100 active
 * subscriptions. Restores options and deletes seeded data afterwards.
 */
const { test, expect } = require( '@playwright/test' );
const { wp, wpFixture, getOption, setOption, loginAsUser } = require( './helpers/wp-cli' );

const PRO     = 'woocommerce-subscriptions-pro/woocommerce-subscriptions-pro.php';
const OPTIONS = [ 'active_plugins', 'wps_sfw_subscriber_milestones_done', 'wps_sfw_onboarding_data_skipped', 'wps_sfw_multistep_done' ];

/** @type {Record<string, any>} */
const saved = {};
/** @type {any} */
let seed;

function evalJson( php ) {
	return JSON.parse( wp( [ 'eval', php ] ) );
}

function activeCount() {
	return evalJson( 'delete_transient( "wps_sfw_active_subscriber_count" ); echo wp_json_encode( WPS_SFW_Upgrade_Triggers::active_subscription_count() );' );
}

function topUpTo( target ) {
	const missing = Math.max( 0, target - activeCount() );
	seed = wpFixture( 'wps-8349-seed.php', [ 'add', JSON.stringify( seed ), String( missing ) ] );
}

function expectedMrr() {
	return evalJson( '$s = ( new WPS_AI_Health_Widget() )->get_mrr_summary(); echo wp_json_encode( html_entity_decode( wp_strip_all_tags( wc_price( $s["active_mrr"], array( "currency" => $s["currency"] ) ) ) ) );' );
}

function setPro( active ) {
	const plugins = ( saved.active_plugins || [] ).filter( ( p ) => p !== PRO );
	if ( active && ( saved.active_plugins || [] ).includes( PRO ) ) {
		plugins.push( PRO );
	}
	setOption( 'active_plugins', plugins );
}

test.describe.configure( { mode: 'serial' } );

test.describe( 'WPS-8349 active subscriber milestones', () => {
	test.beforeAll( () => {
		for ( const name of OPTIONS ) {
			saved[ name ] = getOption( name );
		}
		setOption( 'wps_sfw_onboarding_data_skipped', Math.floor( Date.now() / 1000 ) );
		setOption( 'wps_sfw_multistep_done', 'yes' );
		setOption( 'wps_sfw_subscriber_milestones_done', null );
		setPro( false );
		seed = wpFixture( 'wps-8349-seed.php', [ 'setup' ] );
	} );

	test.afterAll( () => {
		if ( seed ) {
			wpFixture( 'wps-8349-seed.php', [ 'cleanup', JSON.stringify( seed ) ] );
		}
		for ( const name of OPTIONS ) {
			setOption( name, saved[ name ] );
		}
	} );

	test.beforeEach( async ( { context, baseURL } ) => {
		await loginAsUser( context, seed.admin_id, baseURL );
	} );

	test( 'no notice below 25 active subscribers', async ( { page } ) => {
		test.skip( activeCount() >= 25, 'Site already has 25+ active subscriptions' );
		await page.goto( '/wp-admin/' );
		await expect( page.locator( '.wps-sfw-milestone-notice' ) ).toHaveCount( 0 );
	} );

	test( 'notice at 25 shows MRR, what Pro adds and the refund line', async ( { page } ) => {
		topUpTo( 25 );
		test.skip( activeCount() >= 100, 'Site already has 100+ active subscriptions' );

		await page.goto( '/wp-admin/' );
		const notice = page.locator( '.wps-sfw-milestone-notice' );
		await expect( notice ).toHaveAttribute( 'data-milestone', '25' );
		await expect( notice.locator( '.wps-sfw-milestone-notice__title' ) ).toContainText( `You now have 25 active subscribers, about ${ expectedMrr() } in monthly recurring revenue.` );
		await expect( notice.locator( '.wps-sfw-milestone-notice__features li' ) ).toHaveCount( 4 );
		await expect( notice.locator( '.wps-sfw-milestone-notice__refund' ) ).toContainText( '30-day' );
		await expect( notice.locator( '.wps-sfw-milestone-notice__cta' ) ).toHaveAttribute( 'href', /utm_campaign=milestone-25/ );

		// Also shown on the plugin screens.
		await page.goto( '/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=subscriptions-for-woocommerce-general' );
		await expect( page.locator( '.wps-sfw-milestone-notice' ) ).toHaveCount( 1 );
	} );

	test( 'dismissing makes it one-time', async ( { page } ) => {
		await page.goto( '/wp-admin/' );
		await page.locator( '.wps-sfw-milestone-notice__dismiss' ).click();
		await page.waitForLoadState( 'domcontentloaded' );
		await expect( page.locator( '.wps-sfw-milestone-notice' ) ).toHaveCount( 0 );
		expect( page.url() ).not.toContain( 'wps_sfw_dismiss_milestone' );

		await page.goto( '/wp-admin/' );
		await expect( page.locator( '.wps-sfw-milestone-notice' ) ).toHaveCount( 0 );
		expect( getOption( 'wps_sfw_subscriber_milestones_done' ) ).toContain( 25 );
	} );

	test( 'notice at 100, then gone after dismissing', async ( { page } ) => {
		topUpTo( 100 );

		await page.goto( '/wp-admin/' );
		const notice = page.locator( '.wps-sfw-milestone-notice' );
		await expect( notice ).toHaveAttribute( 'data-milestone', '100' );
		await expect( notice.locator( '.wps-sfw-milestone-notice__title' ) ).toContainText( `You now have 100 active subscribers, about ${ expectedMrr() } in monthly recurring revenue.` );
		await expect( notice.locator( '.wps-sfw-milestone-notice__cta' ) ).toHaveAttribute( 'href', /utm_campaign=milestone-100/ );

		await notice.locator( '.wps-sfw-milestone-notice__dismiss' ).click();
		await page.waitForLoadState( 'domcontentloaded' );
		await page.goto( '/wp-admin/' );
		await expect( page.locator( '.wps-sfw-milestone-notice' ) ).toHaveCount( 0 );
	} );

	test( 'not shown on unrelated admin screens', async ( { page } ) => {
		setOption( 'wps_sfw_subscriber_milestones_done', null );
		await page.goto( '/wp-admin/edit.php' );
		await expect( page.locator( '.wps-sfw-milestone-notice' ) ).toHaveCount( 0 );
	} );

	test( 'never shown with Pro active', async ( { page } ) => {
		test.skip( ! ( saved.active_plugins || [] ).includes( PRO ), 'Pro is not installed/active on this site' );
		setOption( 'wps_sfw_subscriber_milestones_done', null );
		setPro( true );
		try {
			await page.goto( '/wp-admin/' );
			await expect( page.locator( '.wps-sfw-milestone-notice' ) ).toHaveCount( 0 );
		} finally {
			setPro( false );
		}
	} );
} );
