// @ts-check
/**
 * WPS-8360 (Pro → Org) – Automatic retry of failed renewal payments.
 *
 * Three setups:
 *   a) Org only        – Pro is deactivated for this block and reactivated after.
 *   b) Org + Pro       – Pro handles retries with its editable schedule; Org stays out.
 *   c) new Pro + older Org – Org's retry hooks are removed in-process; Pro must still retry.
 * Each setup also runs core subscription regression checks.
 *
 * Payments go through a stand-in gateway (`wps_e2e_retry_gw`) hooked in each WP-CLI
 * call: no network. Seeds its own data (wps-8345 fixture) and deletes it after.
 */
const { test, expect } = require( '@playwright/test' );
const { wp, wpFixture, getOption, setOption, loginAsUser } = require( './helpers/wp-cli' );

const PRO      = 'woocommerce-subscriptions-pro';
const OPTION   = 'wsp_enable_automatic_retry_failed_attempts';
const OPTIONS  = [ OPTION, 'wsp_dunning_retry_schedule', 'wsp_after_no_failed_attempt_cancel', 'wps_sfw_onboarding_data_skipped', 'wps_sfw_multistep_done', 'wps_sfw_frontend_subscription_layout' ];
const GENERAL  = '/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=subscriptions-for-woocommerce-general';
const PRO_TAB  = '/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=woocommerce-subscriptions-pro-others';
const DAY      = 86400;

/** @type {Record<string, any>} */
const saved = {};
const orders = [];
let proWasActive = false;

const proActive = () => 'yes' === wp( [ 'eval', `echo in_array( '${ PRO }/${ PRO }.php', (array) get_option( 'active_plugins', array() ), true ) ? 'yes' : 'no';` ] );
const omEta     = ( id, key ) => wp( [ 'eval', `echo wps_sfw_get_meta_data( ${ Number( id ) }, ${ JSON.stringify( key ) }, true );` ] );
const status    = ( id ) => wp( [ 'eval', `echo wc_get_order( ${ Number( id ) } )->get_status();` ] );
const notes     = ( id ) => wp( [ 'eval', `echo wp_json_encode( array_map( function ( $n ) { return wp_strip_all_tags( $n->content ); }, wc_get_order_notes( array( 'order_id' => ${ id } ) ) ) );` ] );
const now       = () => Math.floor( Date.now() / 1000 );

// Stand-in gateway: answers renewal charges for `wps_e2e_retry_gw` with fail / pass / hard.
const gateway = ( mode ) => `
	add_action( 'wps_sfw_other_payment_gateway_renewal', function ( $order, $sub, $pm ) {
		if ( 'wps_e2e_retry_gw' !== $pm ) { return; }
		if ( 'pass' === '${ mode }' ) { $order->payment_complete( 'txn_e2e' ); return; }
		$order->update_status( 'failed' );
		do_action( 'wps_sfw_recurring_payment_failed', $order->get_id(), 'hard' === '${ mode }' ? new WP_Error( 'expired_card', 'Your card has expired.' ) : new WP_Error( 'card_declined', 'Your card was declined.' ) );
	}, 1, 3 );`;

/**
 * Seed a customer with one subscription paid by the stand-in gateway.
 *
 * @return {any}
 */
const seedData = () => {
	const seed   = wpFixture( 'wps-8345-seed.php', [ 'seed', '1' ] );
	const sub    = seed.subscription_ids[ 0 ];
	const parent = Number( wp( [ 'eval', `$o = wc_create_order( array( 'customer_id' => ${ seed.customer_id } ) ); $o->add_product( wc_get_product( ${ seed.product_id } ), 1 ); $o->set_payment_method( 'wps_e2e_retry_gw' ); $o->calculate_totals(); $o->set_status( 'completed' ); $o->save(); echo $o->get_id();` ] ) );
	orders.push( parent );
	wp( [ 'eval', `$s = wc_get_order( ${ sub } ); $s->set_payment_method( 'wps_e2e_retry_gw' ); $s->save(); wps_sfw_update_meta_data( ${ sub }, 'wps_parent_order', ${ parent } ); $p = wc_get_product( ${ seed.product_id } ); $p->set_status( 'publish' ); $p->save();` ] );
	seed.parent = parent;
	return seed;
};
const cleanup = ( seed ) => seed && wpFixture( 'wps-8345-seed.php', [ 'cleanup', JSON.stringify( seed ) ] );

/**
 * A renewal order for the seeded subscription that has just failed (fires the failure hook).
 *
 * @param {any}    seed Seed.
 * @param {string} code Failure code.
 * @return {number}
 */
const failedRenewal = ( seed, code = 'card_declined' ) => {
	const sub = seed.subscription_ids[ 0 ];
	const id  = Number( wp( [ 'eval', `$o = wc_create_order( array( 'customer_id' => ${ seed.customer_id } ) ); $o->add_product( wc_get_product( ${ seed.product_id } ), 1 ); $o->set_payment_method( 'wps_e2e_retry_gw' ); $o->update_meta_data( 'wps_sfw_renewal_order', 'yes' ); $o->update_meta_data( 'wps_sfw_subscription', ${ sub } ); $o->update_meta_data( 'wps_sfw_parent_order_id', ${ seed.parent } ); $o->calculate_totals(); $o->set_status( 'pending' ); $o->save(); echo $o->get_id();` ] ) );
	orders.push( id );
	wp( [ 'eval', `$o = wc_get_order( ${ id } ); $o->update_status( 'failed' ); do_action( 'wps_sfw_recurring_payment_failed', ${ id }, new WP_Error( '${ code }', 'Gateway said ${ code }' ) );` ] );
	return id;
};
// Retry passes query the whole store: keep them to this test's orders so other local orders are never charged.
const onlyOurs = () => `add_filter( 'woocommerce_order_query_args', function ( $a ) { if ( isset( $a['meta_query'] ) && 'shop_order' === ( isset( $a['type'] ) ? $a['type'] : '' ) ) { $a['id'] = array( ${ orders.join( ', ' ) || 0 } ); } return $a; } );`;
const makeDue = ( id ) => wp( [ 'eval', `wps_sfw_update_meta_data( ${ id }, 'wps_wsp_next_retry_at', time() - 60 );` ] );

/**
 * Core subscription flows that must work the same in every setup.
 *
 * @param {() => any} getSeed Seed getter.
 */
const coreRegression = ( getSeed ) => {
	test( 'core: subscription product shows its recurring price', async ( { page } ) => {
		const seed = getSeed();
		await page.goto( wp( [ 'eval', `echo get_permalink( ${ seed.product_id } );` ] ) );
		await expect( page.locator( '.summary .price, .wp-block-woocommerce-product-price' ).first() ).toContainText( /month/i );
	} );

	test( 'core: customer sees the subscription in My Account', async ( { page, context, baseURL } ) => {
		const seed = getSeed();
		wp( [ 'eval', `wps_sfw_update_meta_data( ${ seed.subscription_ids[ 0 ] }, 'wps_subscription_status', 'active' );` ] );
		await loginAsUser( context, seed.customer_id, baseURL );
		await page.goto( seed.view_urls[ 0 ] );
		await expect( page.locator( '.woocommerce-MyAccount-content' ) ).toContainText( /active/i );
	} );

	test( 'core: admin subscriptions list shows the subscription', async ( { page, context, baseURL } ) => {
		const seed = getSeed();
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( `/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=subscriptions-for-woocommerce-subscriptions-table&s=${ seed.subscription_ids[ 0 ] }` );
		await expect( page.locator( 'table.wp-list-table' ) ).toContainText( String( seed.subscription_ids[ 0 ] ) );
	} );

	test( 'core: failed renewal puts the subscription on hold, paying it reactivates', () => {
		const seed = getSeed();
		const sub  = seed.subscription_ids[ 0 ];
		wp( [ 'eval', `wps_sfw_update_meta_data( ${ sub }, 'wps_subscription_status', 'active' );` ] );
		const id = failedRenewal( seed );
		expect( omEta( sub, 'wps_subscription_status' ) ).toBe( 'on-hold' );
		wp( [ 'eval', `wc_get_order( ${ id } )->payment_complete( 'txn_manual' );` ] );
		expect( omEta( sub, 'wps_subscription_status' ) ).toBe( 'active' );
	} );
};

test.describe.configure( { mode: 'serial' } );

test.beforeAll( () => {
	proWasActive = proActive();
	for ( const name of OPTIONS ) {
		saved[ name ] = getOption( name );
	}
	setOption( 'wps_sfw_onboarding_data_skipped', now() );
	setOption( 'wps_sfw_multistep_done', 'yes' );
	setOption( 'wps_sfw_frontend_subscription_layout', 'default' );
} );

test.afterAll( () => {
	for ( const id of orders ) {
		wp( [ 'eval', `$o = wc_get_order( ${ id } ); if ( $o ) { $o->delete( true ); }` ] );
	}
	if ( proWasActive && ! proActive() ) {
		wp( [ 'plugin', 'activate', PRO ] );
	}
	for ( const name of OPTIONS ) {
		setOption( name, saved[ name ] );
	}
} );

test.describe( 'a) Org only', () => {
	/** @type {any} */
	let seed;

	test.beforeAll( () => {
		if ( proActive() ) {
			wp( [ 'plugin', 'deactivate', PRO ] );
		}
		setOption( OPTION, '' );
		seed = seedData();
	} );

	test.afterAll( () => cleanup( seed ) );

	test( 'Org owns retries and shows its setting; saving turns it on and schedules the retry pass', async ( { page, context, baseURL } ) => {
		expect( wp( [ 'eval', 'echo WPS_SFW_Payment_Retry::pro_handles() ? "pro" : "org";' ] ) ).toBe( 'org' );
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( GENERAL );
		const box = page.locator( `#${ OPTION }` );
		await expect( box ).toHaveCount( 1 );
		await expect( page.locator( 'body' ) ).toContainText( 'Retry Failed Renewal Payments' );
		await box.evaluate( ( el ) => {
			/** @type {HTMLInputElement} */ ( el ).checked = true;
		} );
		await page.locator( '[name="wps_sfw_save_general_settings"]' ).click();
		await page.waitForLoadState( 'domcontentloaded' );
		expect( getOption( OPTION ) ).toBe( 'on' );

		await page.goto( GENERAL );
		expect( wp( [ 'eval', `echo false === as_next_scheduled_action( 'wps_sfw_retry_failed_renewal_orders' ) ? 'no' : 'yes';` ] ) ).toBe( 'yes' );
	} );

	test( 'a soft failure schedules retry 1 of 3 one day later', () => {
		const id = failedRenewal( seed );
		const at = Number( omEta( id, 'wps_wsp_next_retry_at' ) );
		expect( at ).toBeGreaterThanOrEqual( now() + DAY - 120 );
		expect( at ).toBeLessThanOrEqual( now() + DAY + 120 );
		expect( omEta( id, 'wps_wsp_last_failure_code' ) ).toBe( 'card_declined' );
		expect( omEta( id, 'wps_wsp_last_failure_type' ) ).toBe( 'soft' );
		expect( notes( id ) ).toContain( 'Automatic retry 1 of 3 scheduled' );
	} );

	test( 'retries follow the fixed 1, 3, 5 day schedule and stop after three', () => {
		const id = orders[ orders.length - 1 ];
		const expectNext = ( days ) => {
			const at = Number( omEta( id, 'wps_wsp_next_retry_at' ) );
			expect( at ).toBeGreaterThanOrEqual( now() + days * DAY - 120 );
			expect( at ).toBeLessThanOrEqual( now() + days * DAY + 120 );
		};
		const pass = () => wp( [ 'eval', `${ onlyOurs() } ${ gateway( 'fail' ) } ( new WPS_SFW_Payment_Retry() )->process_due_retries();` ] );

		makeDue( id );
		pass();
		expect( omEta( id, 'wps_wsp_no_of_retry_attempt' ) ).toBe( '1' );
		expectNext( 3 );

		makeDue( id );
		pass();
		expect( omEta( id, 'wps_wsp_no_of_retry_attempt' ) ).toBe( '2' );
		expectNext( 5 );

		makeDue( id );
		pass();
		expect( omEta( id, 'wps_wsp_no_of_retry_attempt' ) ).toBe( '3' );
		expect( omEta( id, 'wps_wsp_next_retry_at' ) ).toBe( '0' );
		expect( notes( id ) ).toContain( 'All automatic retries have been used' );

		// Nothing is due any more: no fourth attempt.
		makeDue( id );
		pass();
		expect( omEta( id, 'wps_wsp_no_of_retry_attempt' ) ).toBe( '3' );
	} );

	test( 'a successful retry pays the renewal and reactivates the subscription', () => {
		const sub = seed.subscription_ids[ 0 ];
		wp( [ 'eval', `wps_sfw_update_meta_data( ${ sub }, 'wps_subscription_status', 'active' );` ] );
		const id = failedRenewal( seed );
		expect( omEta( sub, 'wps_subscription_status' ) ).toBe( 'on-hold' );
		makeDue( id );
		wp( [ 'eval', `${ onlyOurs() } ${ gateway( 'pass' ) } ( new WPS_SFW_Payment_Retry() )->process_due_retries();` ] );
		expect( [ 'processing', 'completed' ] ).toContain( status( id ) );
		expect( omEta( sub, 'wps_subscription_status' ) ).toBe( 'active' );
	} );

	test( 'hard declines and cancelled subscriptions are not retried', () => {
		const sub  = seed.subscription_ids[ 0 ];
		const hard = failedRenewal( seed, 'expired_card' );
		expect( omEta( hard, 'wps_wsp_next_retry_at' ) ).toBe( '0' );
		expect( omEta( hard, 'wps_wsp_last_failure_type' ) ).toBe( 'hard' );

		const soft = failedRenewal( seed );
		wp( [ 'eval', `wps_sfw_update_meta_data( ${ sub }, 'wps_subscription_status', 'cancelled' );` ] );
		makeDue( soft );
		wp( [ 'eval', `${ onlyOurs() } ${ gateway( 'pass' ) } ( new WPS_SFW_Payment_Retry() )->process_due_retries();` ] );
		expect( status( soft ) ).toBe( 'failed' );
		expect( omEta( soft, 'wps_wsp_no_of_retry_attempt' ) ).toBe( '' );
		wp( [ 'eval', `wps_sfw_update_meta_data( ${ sub }, 'wps_subscription_status', 'active' );` ] );
	} );

	test( 'turned off: failures are not scheduled and the retry pass is removed', async ( { page, context, baseURL } ) => {
		setOption( OPTION, '' );
		const id = failedRenewal( seed );
		expect( omEta( id, 'wps_wsp_next_retry_at' ) ).toBe( '' );
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( GENERAL );
		expect( wp( [ 'eval', `echo false === as_next_scheduled_action( 'wps_sfw_retry_failed_renewal_orders' ) ? 'no' : 'yes';` ] ) ).toBe( 'no' );
		setOption( OPTION, 'on' );
	} );

	coreRegression( () => seed );
} );

test.describe( 'b) Org + Pro', () => {
	/** @type {any} */
	let seed;

	test.beforeAll( () => {
		test.skip( ! proWasActive, 'Pro is not installed/active on this site' );
		if ( ! proActive() ) {
			wp( [ 'plugin', 'activate', PRO ] );
		}
		setOption( OPTION, 'on' );
		setOption( 'wsp_dunning_retry_schedule', '2,4' );
		seed = seedData();
	} );

	test.afterAll( () => cleanup( seed ) );

	test( 'Pro owns retries: Org setting hidden, Pro settings kept, Org pass not scheduled', async ( { page, context, baseURL } ) => {
		expect( wp( [ 'eval', 'echo WPS_SFW_Payment_Retry::pro_handles() ? "pro" : "org";' ] ) ).toBe( 'pro' );
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( GENERAL );
		await expect( page.locator( '#wpbody-content' ) ).toBeVisible();
		await expect( page.locator( `#${ OPTION }[type="checkbox"].sfw-checkbox-class` ) ).toHaveCount( 0 );
		expect( wp( [ 'eval', `echo false === as_next_scheduled_action( 'wps_sfw_retry_failed_renewal_orders' ) ? 'no' : 'yes';` ] ) ).toBe( 'no' );

		await page.goto( PRO_TAB );
		await expect( page.locator( '#wsp_dunning_retry_schedule' ) ).toHaveCount( 1 );
		await expect( page.locator( `[name="${ OPTION }"]` ).first() ).toHaveCount( 1 );
	} );

	test( 'a failure follows Pro\'s editable schedule, never Org\'s', () => {
		const id = failedRenewal( seed );
		const at = Number( omEta( id, 'wps_wsp_next_retry_at' ) );
		expect( at ).toBeGreaterThanOrEqual( now() + 2 * DAY - 120 );
		expect( at ).toBeLessThanOrEqual( now() + 2 * DAY + 120 );
		expect( notes( id ) ).not.toContain( 'Automatic retry 1 of 3' );

		// Org's own pass does nothing while Pro handles retries.
		makeDue( id );
		wp( [ 'eval', `${ onlyOurs() } ${ gateway( 'pass' ) } ( new WPS_SFW_Payment_Retry() )->process_due_retries();` ] );
		expect( status( id ) ).toBe( 'failed' );
	} );

	test( 'Pro\'s retry pass charges a due order once', () => {
		const id = orders[ orders.length - 1 ];
		makeDue( id );
		wp( [ 'eval', `${ onlyOurs() } ${ gateway( 'pass' ) } ( new Woocommerce_Subscriptions_Pro_Scheduler() )->wps_wsp_retry_failed_reneal_order_callback();` ] );
		expect( [ 'processing', 'completed' ] ).toContain( status( id ) );
		expect( omEta( id, 'wps_wsp_no_of_retry_attempt' ) ).toBe( '1' );
	} );

	coreRegression( () => seed );
} );

test.describe( 'c) new Pro with an older Org (no Org retry)', () => {
	/** @type {any} */
	let seed;
	// An older Org has no WPS_SFW_Payment_Retry: drop its hooks in every call.
	const olderOrg = `remove_all_actions( 'wps_sfw_retry_failed_renewal_orders' ); global $wp_filter; foreach ( array( 'wps_sfw_recurring_payment_failed', 'init' ) as $h ) { if ( isset( $wp_filter[ $h ] ) ) { foreach ( $wp_filter[ $h ]->callbacks as $p => $cbs ) { foreach ( $cbs as $k => $cb ) { if ( is_array( $cb['function'] ) && $cb['function'][0] instanceof WPS_SFW_Payment_Retry ) { unset( $wp_filter[ $h ]->callbacks[ $p ][ $k ] ); } } } } }`;

	test.beforeAll( () => {
		test.skip( ! proWasActive, 'Pro is not installed/active on this site' );
		setOption( OPTION, 'on' );
		setOption( 'wsp_dunning_retry_schedule', '1,3,5' );
		seed = seedData();
	} );

	test.afterAll( () => cleanup( seed ) );

	test( 'Pro alone records the failure and retries it', () => {
		const sub = seed.subscription_ids[ 0 ];
		const id  = Number( wp( [ 'eval', `${ olderOrg } $o = wc_create_order( array( 'customer_id' => ${ seed.customer_id } ) ); $o->add_product( wc_get_product( ${ seed.product_id } ), 1 ); $o->set_payment_method( 'wps_e2e_retry_gw' ); $o->update_meta_data( 'wps_sfw_renewal_order', 'yes' ); $o->update_meta_data( 'wps_sfw_subscription', ${ sub } ); $o->update_meta_data( 'wps_sfw_parent_order_id', ${ seed.parent } ); $o->calculate_totals(); $o->save(); $o->update_status( 'failed' ); do_action( 'wps_sfw_recurring_payment_failed', $o->get_id(), new WP_Error( 'card_declined', 'Declined' ) ); echo $o->get_id();` ] ) );
		orders.push( id );
		const at = Number( omEta( id, 'wps_wsp_next_retry_at' ) );
		expect( at ).toBeGreaterThanOrEqual( now() + DAY - 120 );
		expect( notes( id ) ).not.toContain( 'Automatic retry 1 of 3' );

		makeDue( id );
		wp( [ 'eval', `${ olderOrg } ${ onlyOurs() } ${ gateway( 'pass' ) } ( new Woocommerce_Subscriptions_Pro_Scheduler() )->wps_wsp_retry_failed_reneal_order_callback();` ] );
		expect( [ 'processing', 'completed' ] ).toContain( status( id ) );
		expect( omEta( sub, 'wps_subscription_status' ) ).toBe( 'active' );
	} );
} );
