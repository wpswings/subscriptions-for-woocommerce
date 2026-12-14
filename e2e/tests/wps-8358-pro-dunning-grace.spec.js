// @ts-check
/**
 * WPS-8358 (Pro) – Grace period for smart dunning.
 *
 * Needs Pro active (skipped otherwise). Seeds its own users, product and
 * subscriptions (wps-8345 fixture), restores options and deletes data after.
 */
const { test, expect } = require( '@playwright/test' );
const { wp, wpFixture, getOption, setOption, loginAsUser } = require( './helpers/wp-cli' );

const GRACE    = 'wsp_dunning_grace_period_days';
const OPTIONS  = [ GRACE, 'wps_sfw_onboarding_data_skipped', 'wps_sfw_multistep_done', 'wps_sfw_frontend_subscription_layout' ];
const END_HOOK = 'wps_wsp_dunning_grace_period_end';
const SETTINGS = '/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=woocommerce-subscriptions-pro-others';

/** @type {Record<string, any>} */
const saved = {};
/** @type {any} */
let seed;
const orders = [];

const proActive = () => 'yes' === wp( [ 'eval', 'echo class_exists( "WPS_WSP_Dunning_Grace" ) ? "yes" : "no";' ] );
const smeta     = ( id, key ) => wp( [ 'eval', `echo wps_sfw_get_meta_data( ${ Number( id ) }, ${ JSON.stringify( key ) }, true );` ] );
const setStatus = ( id, status ) => wp( [ 'eval', `wps_sfw_update_meta_data( ${ Number( id ) }, 'wps_subscription_status', '${ status }' );` ] );
const renewal   = ( subId ) => {
	const id = Number( wp( [ 'eval', `$o = wc_create_order( array( 'customer_id' => ${ seed.customer_id } ) ); $o->add_product( wc_get_product( ${ seed.product_id } ), 1 ); $o->calculate_totals(); $o->update_meta_data( 'wps_sfw_renewal_order', 'yes' ); $o->update_meta_data( 'wps_sfw_subscription', ${ subId } ); $o->set_status( 'pending' ); $o->save(); echo $o->get_id();` ] ) );
	orders.push( id );
	return id;
};
const orderTo   = ( id, status ) => wp( [ 'eval', `wc_get_order( ${ id } )->update_status( '${ status }' );` ] );
const scheduled = ( subId, orderId ) => wp( [ 'eval', `echo false === as_next_scheduled_action( '${ END_HOOK }', array( ${ subId }, ${ orderId } ) ) ? 'no' : 'yes';` ] );
const notes     = ( id ) => wp( [ 'eval', `echo wp_json_encode( array_map( function ( $n ) { return $n->content; }, wc_get_order_notes( array( 'order_id' => ${ id } ) ) ) );` ] );

test.describe.configure( { mode: 'serial' } );

test.describe( 'WPS-8358 Pro dunning grace period', () => {
	test.beforeAll( () => {
		test.skip( ! proActive(), 'Pro is not active on this site' );
		for ( const name of OPTIONS ) {
			saved[ name ] = getOption( name );
		}
		setOption( 'wps_sfw_onboarding_data_skipped', Math.floor( Date.now() / 1000 ) );
		setOption( 'wps_sfw_multistep_done', 'yes' );
		setOption( 'wps_sfw_frontend_subscription_layout', 'default' );
		seed = wpFixture( 'wps-8345-seed.php', [ 'seed', '3' ] );
	} );

	test.afterAll( () => {
		if ( ! seed ) {
			return;
		}
		for ( const id of orders ) {
			wp( [ 'eval', `as_unschedule_all_actions( '${ END_HOOK }' ); $o = wc_get_order( ${ id } ); if ( $o ) { $o->delete( true ); }` ] );
		}
		wpFixture( 'wps-8345-seed.php', [ 'cleanup', JSON.stringify( seed ) ] );
		for ( const name of OPTIONS ) {
			setOption( name, saved[ name ] );
		}
	} );

	test( 'admin sets the grace period under the smart retry schedule', async ( { page, context, baseURL } ) => {
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( SETTINGS );
		const field   = page.locator( `#${ GRACE }` );
		// Sections start collapsed; open the one holding the dunning settings.
		const section = page.locator( '.wps-sfw-settings-section', { has: field } ).first();
		if ( ! ( await field.isVisible() ) ) {
			await section.locator( '.wps-sfw-settings-section__head' ).first().click();
		}
		await expect( field ).toBeVisible();

		// Sits right after the retry schedule field.
		const order = await page.locator( 'input#wsp_dunning_retry_schedule, input#' + GRACE ).evaluateAll( ( els ) => els.map( ( e ) => e.id ) );
		expect( order ).toEqual( [ 'wsp_dunning_retry_schedule', GRACE ] );

		await field.fill( '3' );
		await page.locator( '[name="wsp_save_other_settings"]' ).click();
		await page.waitForLoadState( 'domcontentloaded' );
		expect( String( getOption( GRACE ) ) ).toBe( '3' );
	} );

	test( 'with no grace period a failed renewal still puts the subscription on hold', () => {
		setOption( GRACE, '0' );
		const sub = seed.subscription_ids[ 1 ];
		const id  = renewal( sub );
		orderTo( id, 'failed' );
		expect( smeta( sub, 'wps_subscription_status' ) ).toBe( 'on-hold' );
		expect( smeta( sub, 'wps_wsp_grace_period_until' ) ).toBe( '' );
		setStatus( sub, 'active' );
	} );

	test( 'a failed renewal keeps the subscription active until the grace period ends', () => {
		setOption( GRACE, '3' );
		const sub    = seed.subscription_ids[ 0 ];
		const id     = renewal( sub );
		const before = Math.floor( Date.now() / 1000 );
		orderTo( id, 'failed' );

		expect( smeta( sub, 'wps_subscription_status' ) ).toBe( 'active' );
		const until = Number( smeta( sub, 'wps_wsp_grace_period_until' ) );
		expect( until ).toBeGreaterThanOrEqual( before + 3 * 86400 - 5 );
		expect( until ).toBeLessThanOrEqual( before + 3 * 86400 + 60 );
		expect( Number( smeta( sub, 'wps_wsp_grace_period_order' ) ) ).toBe( id );
		expect( scheduled( sub, id ) ).toBe( 'yes' );
		expect( notes( id ) ).toContain( 'grace period until' );
	} );

	test( 'customer sees when access ends in My Account', async ( { page, context, baseURL } ) => {
		await loginAsUser( context, seed.customer_id, baseURL );
		await page.goto( seed.view_urls[ 0 ] );
		await expect( page.locator( '.wps-wsp-grace-period-notice' ) ).toContainText( 'Your last renewal payment failed. Your subscription stays active until' );
		await page.goto( seed.view_urls[ 2 ] );
		await expect( page.locator( '.woocommerce-MyAccount-content' ) ).toBeVisible();
		await expect( page.locator( '.wps-wsp-grace-period-notice' ) ).toHaveCount( 0 );
	} );

	test( 'another failed retry does not extend the grace period', () => {
		const sub   = seed.subscription_ids[ 0 ];
		const id    = orders[ orders.length - 1 ];
		const until = smeta( sub, 'wps_wsp_grace_period_until' );
		orderTo( id, 'pending' );
		orderTo( id, 'failed' );
		expect( smeta( sub, 'wps_subscription_status' ) ).toBe( 'active' );
		expect( smeta( sub, 'wps_wsp_grace_period_until' ) ).toBe( until );
	} );

	test( 'paying the renewal ends the grace period', () => {
		const sub = seed.subscription_ids[ 0 ];
		const id  = orders[ orders.length - 1 ];
		orderTo( id, 'processing' );
		expect( smeta( sub, 'wps_subscription_status' ) ).toBe( 'active' );
		expect( smeta( sub, 'wps_wsp_grace_period_until' ) ).toBe( '' );
		expect( scheduled( sub, id ) ).toBe( 'no' );
	} );

	test( 'grace period ends unpaid: the subscription goes on hold', () => {
		const sub = seed.subscription_ids[ 0 ];
		const id  = renewal( sub );
		orderTo( id, 'failed' );
		expect( smeta( sub, 'wps_subscription_status' ) ).toBe( 'active' );

		wp( [ 'eval', `do_action( '${ END_HOOK }', ${ sub }, ${ id } );` ] );
		expect( smeta( sub, 'wps_subscription_status' ) ).toBe( 'on-hold' );
		expect( smeta( sub, 'wps_wsp_grace_period_until' ) ).toBe( '' );
		expect( notes( id ) ).toContain( 'Grace period ended without payment' );

		// A retry failing after the grace period does not reactivate it.
		orderTo( id, 'pending' );
		orderTo( id, 'failed' );
		expect( smeta( sub, 'wps_subscription_status' ) ).toBe( 'on-hold' );
		setStatus( sub, 'active' );
	} );

	test( 'a subscription cancelled during the grace period stays cancelled', () => {
		const sub = seed.subscription_ids[ 2 ];
		const id  = renewal( sub );
		orderTo( id, 'failed' );
		expect( smeta( sub, 'wps_subscription_status' ) ).toBe( 'active' );
		setStatus( sub, 'cancelled' );
		wp( [ 'eval', `do_action( '${ END_HOOK }', ${ sub }, ${ id } );` ] );
		expect( smeta( sub, 'wps_subscription_status' ) ).toBe( 'cancelled' );
	} );
} );
