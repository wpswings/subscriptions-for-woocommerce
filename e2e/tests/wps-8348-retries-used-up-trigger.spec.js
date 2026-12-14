// @ts-check
/**
 * WPS-8348 (Org) – Upgrade trigger when automatic retries are used up.
 *
 * The prompt only exists in the free plugin, so Pro is deactivated for the main
 * block (and reactivated after) and a last block checks nothing shows with Pro.
 * Seeds its own data (wps-8345 fixture), restores options and deletes data after.
 */
const { test, expect } = require( '@playwright/test' );
const { wp, wpFixture, getOption, setOption, loginAsUser } = require( './helpers/wp-cli' );

const PRO       = 'woocommerce-subscriptions-pro';
const EXHAUSTED = 'wps_sfw_retries_exhausted_at';
const DISMISSED = 'wps_sfw_retries_notice_dismissed';
const OPTIONS   = [ EXHAUSTED, DISMISSED, 'wsp_enable_automatic_retry_failed_attempts', 'wps_sfw_onboarding_data_skipped', 'wps_sfw_multistep_done' ];

/** @type {Record<string, any>} */
const saved = {};
const orders = [];
let proWasActive = false;
/** @type {any} */
let seed;

const proActive = () => 'yes' === wp( [ 'eval', `echo in_array( '${ PRO }/${ PRO }.php', (array) get_option( 'active_plugins', array() ), true ) ? 'yes' : 'no';` ] );
const notice    = ( page ) => page.locator( '.wps-sfw-retries-notice' );
const freshCount = () => Number( wp( [ 'eval', `delete_transient( 'wps_sfw_failed_renewals_this_month' ); echo WPS_SFW_Upgrade_Triggers::failed_renewals_this_month();` ] ) );

/**
 * A renewal order that has just failed with the given retry count already used.
 *
 * @param {number} retriesDone Retries already used.
 * @param {string} code        Failure code.
 * @return {number}
 */
const failRenewal = ( retriesDone, code = 'card_declined' ) => {
	const id = Number( wp( [ 'eval', `
		add_filter( 'pre_wp_mail', '__return_true' );
		$o = wc_create_order( array( 'customer_id' => ${ seed.customer_id } ) );
		$o->add_product( wc_get_product( ${ seed.product_id } ), 1 );
		$o->update_meta_data( 'wps_sfw_renewal_order', 'yes' );
		$o->update_meta_data( 'wps_sfw_subscription', ${ seed.subscription_ids[ 0 ] } );
		$o->update_meta_data( 'wps_wsp_no_of_retry_attempt', ${ retriesDone } );
		$o->calculate_totals(); $o->save();
		$o->update_status( 'failed' );
		do_action( 'wps_sfw_recurring_payment_failed', $o->get_id(), new WP_Error( '${ code }', 'Declined' ) );
		echo $o->get_id();
	` ] ) );
	orders.push( id );
	return id;
};

test.describe.configure( { mode: 'serial' } );

test.beforeAll( () => {
	proWasActive = proActive();
	for ( const name of OPTIONS ) {
		saved[ name ] = getOption( name );
	}
	setOption( 'wps_sfw_onboarding_data_skipped', Math.floor( Date.now() / 1000 ) );
	setOption( 'wps_sfw_multistep_done', 'yes' );
	setOption( EXHAUSTED, null );
	setOption( DISMISSED, null );
	if ( proActive() ) {
		wp( [ 'plugin', 'deactivate', PRO ] );
	}
	setOption( 'wsp_enable_automatic_retry_failed_attempts', 'on' );
	seed = wpFixture( 'wps-8345-seed.php', [ 'seed', '1' ] );
} );

test.afterAll( () => {
	for ( const id of orders ) {
		wp( [ 'eval', `$o = wc_get_order( ${ id } ); if ( $o ) { $o->delete( true ); }` ] );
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
	wp( [ 'eval', `delete_transient( 'wps_sfw_failed_renewals_this_month' );` ] );
} );

test.describe( 'free plugin (Pro off)', () => {
	test( 'no notice while retries are still left, or for a hard decline', async ( { page, context, baseURL } ) => {
		failRenewal( 0 );
		failRenewal( 3, 'expired_card' );
		expect( getOption( EXHAUSTED ) ).toBeNull();
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( '/wp-admin/index.php' );
		await expect( page.locator( '#wpbody-content' ) ).toBeVisible();
		await expect( notice( page ) ).toHaveCount( 0 );
	} );

	test( 'the third failed retry records it and the dashboard shows the prompt with this month\'s count', async ( { page, context, baseURL } ) => {
		const id = failRenewal( 3 );
		expect( Number( getOption( EXHAUSTED ) ) ).toBeGreaterThan( 0 );
		expect( wp( [ 'eval', `echo wp_json_encode( array_map( function ( $n ) { return $n->content; }, wc_get_order_notes( array( 'order_id' => ${ id } ) ) ) );` ] ) ).toContain( 'All automatic retries have been used' );

		const count = freshCount();
		expect( count ).toBeGreaterThanOrEqual( 3 );

		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( '/wp-admin/index.php' );
		await expect( notice( page ) ).toHaveCount( 1 );
		await expect( notice( page ) ).toContainText( 'Pro dunning recovers more renewals' );
		await expect( notice( page ) ).toContainText( `${ count } renewal payments have failed this month` );
		await expect( notice( page ).locator( '.wps-sfw-retries-notice__cta' ) ).toHaveAttribute( 'href', /utm_campaign=retries-used-up/ );
		await expect( notice( page ) ).toContainText( 'money-back guarantee' );

		await page.goto( '/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu' );
		await expect( notice( page ) ).toHaveCount( 1 );
		await page.goto( '/wp-admin/edit.php' );
		await expect( page.locator( '#wpbody-content' ) ).toBeVisible();
		await expect( notice( page ) ).toHaveCount( 0 );
	} );

	test( 'a renewal recovered later still counts as a failure this month', () => {
		const before = freshCount();
		const id     = failRenewal( 1 );
		wp( [ 'eval', `wc_get_order( ${ id } )->payment_complete( 'txn_recovered' );` ] );
		expect( freshCount() ).toBe( before + 1 );
	} );

	test( 'Dismiss hides it for the month; retries used up in a later month bring it back', async ( { page, context, baseURL } ) => {
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( '/wp-admin/index.php' );
		await notice( page ).locator( '.wps-sfw-retries-notice__dismiss' ).click();
		await page.waitForURL( ( url ) => ! url.search.includes( 'wps_sfw_dismiss_retries_notice' ) );
		await expect( notice( page ) ).toHaveCount( 0 );

		// Again this month: still hidden.
		failRenewal( 3 );
		await page.goto( '/wp-admin/index.php' );
		await expect( page.locator( '#wpbody-content' ) ).toBeVisible();
		await expect( notice( page ) ).toHaveCount( 0 );

		// Retries used up next month: shown again.
		setOption( EXHAUSTED, Math.floor( Date.now() / 1000 ) + 40 * 86400 );
		await page.goto( '/wp-admin/index.php' );
		await expect( notice( page ) ).toHaveCount( 1 );
	} );

	test( 'a forged dismiss link changes nothing', async ( { page, context, baseURL } ) => {
		const before = getOption( DISMISSED );
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( '/wp-admin/index.php?wps_sfw_dismiss_retries_notice=1&_wpnonce=bad' );
		expect( getOption( DISMISSED ) ).toBe( before );
		await expect( notice( page ) ).toHaveCount( 1 );
	} );

	test( 'customers never see it', () => {
		const out = wp( [ 'eval', `wp_set_current_user( ${ seed.customer_id } ); set_current_screen( 'dashboard' ); ob_start(); ( new WPS_SFW_Upgrade_Triggers() )->render_retries_notice(); echo strlen( ob_get_clean() );` ] );
		expect( out ).toBe( '0' );
	} );
} );

test.describe( 'with Pro active', () => {
	test.beforeAll( () => {
		test.skip( ! proWasActive, 'Pro is not installed/active on this site' );
		wp( [ 'plugin', 'activate', PRO ] );
	} );

	test( 'no prompt and no recording (Pro handles retries)', async ( { page, context, baseURL } ) => {
		setOption( EXHAUSTED, Math.floor( Date.now() / 1000 ) );
		setOption( DISMISSED, null );
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( '/wp-admin/index.php' );
		await expect( page.locator( '#wpbody-content' ) ).toBeVisible();
		await expect( notice( page ) ).toHaveCount( 0 );
		expect( wp( [ 'eval', `echo has_action( 'wps_sfw_payment_retries_exhausted' ) ? 'hooked' : 'none';` ] ) ).toBe( 'none' );
	} );
} );
