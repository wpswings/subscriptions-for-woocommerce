// @ts-check
/**
 * WPS-8359 (Pro) – Win-back emails.
 *
 * Needs Pro active (skipped otherwise). Seeds its own users, product and
 * subscriptions (wps-8345 fixture). Emails are captured (pre_wp_mail), not
 * sent. Restores options and deletes created coupons and data after.
 */
const { test, expect } = require( '@playwright/test' );
const { wp, wpFixture, getOption, setOption, loginAsUser } = require( './helpers/wp-cli' );

const ENABLE   = 'wsp_enable_win_back_emails';
const DAYS     = 'wsp_win_back_email_days';
const DISCOUNT = 'wsp_win_back_discount';
const OPTIONS  = [ ENABLE, DAYS, DISCOUNT, 'wps_sfw_onboarding_data_skipped', 'wps_sfw_multistep_done' ];
const HOOK     = 'wps_wsp_win_back_send';
const SETTINGS = '/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=woocommerce-subscriptions-pro-others';
const EMAIL    = 'winback.wps8359@example.invalid';

/** @type {Record<string, any>} */
const saved = {};
/** @type {any} */
let seed;

const proActive = () => 'yes' === wp( [ 'eval', 'echo class_exists( "WPS_WSP_Win_Back" ) ? "yes" : "no";' ] );
const smeta     = ( id, key ) => wp( [ 'eval', `echo wp_json_encode( wps_sfw_get_meta_data( ${ Number( id ) }, ${ JSON.stringify( key ) }, true ) );` ] );
const setStatus = ( id, status ) => wp( [ 'eval', `wps_sfw_update_meta_data( ${ Number( id ) }, 'wps_subscription_status', '${ status }' );` ] );
const scheduledAt = ( id, step ) => Number( wp( [ 'eval', `$t = as_next_scheduled_action( '${ HOOK }', array( ${ id }, ${ step } ) ); echo false === $t ? 0 : (int) $t;` ] ) );

/**
 * Run one win-back step and capture any email.
 *
 * @param {number} id   Subscription ID.
 * @param {number} step Step.
 * @return {{sent: boolean, skip: string, mails: any[]}}
 */
const send = ( id, step ) => JSON.parse( wp( [ 'eval', `
	$mails = array(); $skip = '';
	add_filter( 'pre_wp_mail', function ( $r, $atts ) use ( &$mails ) { $mails[] = array( 'to' => $atts['to'], 'subject' => $atts['subject'], 'message' => $atts['message'] ); return true; }, 10, 2 );
	add_action( 'wps_wsp_win_back_skipped', function ( $s, $st, $reason ) use ( &$skip ) { $skip = $reason; }, 10, 3 );
	$m = WC()->mailer()->get_emails();
	$sent = ( new WPS_WSP_Win_Back() )->send( ${ id }, ${ step } );
	echo wp_json_encode( array( 'sent' => $sent, 'skip' => $skip, 'mails' => $mails ) );
` ] ) );

const coupon = ( code ) => JSON.parse( wp( [ 'eval', `$c = new WC_Coupon( ${ JSON.stringify( code ) } ); echo wp_json_encode( array( 'id' => $c->get_id(), 'type' => $c->get_discount_type(), 'amount' => (float) $c->get_amount(), 'limit' => $c->get_usage_limit(), 'emails' => $c->get_email_restrictions(), 'products' => $c->get_product_ids(), 'expires' => $c->get_date_expires() ? $c->get_date_expires()->getTimestamp() : 0 ) );` ] ) );

test.describe.configure( { mode: 'serial' } );

test.describe( 'WPS-8359 Pro win-back emails', () => {
	test.beforeAll( () => {
		test.skip( ! proActive(), 'Pro is not active on this site' );
		for ( const name of OPTIONS ) {
			saved[ name ] = getOption( name );
		}
		setOption( 'wps_sfw_onboarding_data_skipped', Math.floor( Date.now() / 1000 ) );
		setOption( 'wps_sfw_multistep_done', 'yes' );
		// Three subscriptions of one customer, all cancelled: an active one would count as resubscribed.
		seed = wpFixture( 'wps-8345-seed.php', [ 'seed', '3' ] );
		for ( const id of seed.subscription_ids ) {
			wp( [ 'eval', `$s = wc_get_order( ${ id } ); $s->set_billing_email( '${ EMAIL }' ); $s->save(); wps_sfw_update_meta_data( ${ id }, 'product_id', ${ seed.product_id } ); wps_sfw_update_meta_data( ${ id }, 'wps_subscription_status', 'cancelled' );` ] );
		}
	} );

	test.afterAll( () => {
		if ( ! seed ) {
			return;
		}
		wp( [ 'eval', `foreach ( ${ JSON.stringify( seed.subscription_ids ) } as $id ) { foreach ( array( 0, 1, 2 ) as $st ) { as_unschedule_all_actions( '${ HOOK }', array( $id, $st ) ); } } foreach ( get_posts( array( 'post_type' => 'shop_coupon', 'numberposts' => -1, 'post_status' => 'any', 'meta_key' => '_wps_wsp_win_back_subscription', 'meta_value' => ${ JSON.stringify( seed.subscription_ids.map( String ) ) }, 'meta_compare' => 'IN', 'fields' => 'ids' ) ) as $c ) { wp_delete_post( $c, true ); }` ] );
		wp( [ 'eval', `delete_user_meta( ${ seed.customer_id }, 'wps_wsp_win_back_opt_out' );` ] );
		wpFixture( 'wps-8345-seed.php', [ 'cleanup', JSON.stringify( seed ) ] );
		for ( const name of OPTIONS ) {
			setOption( name, saved[ name ] );
		}
	} );

	test( 'admin turns on win-back emails and sets schedule and discount', async ( { page, context, baseURL } ) => {
		setOption( ENABLE, '' );
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( SETTINGS );
		const days    = page.locator( `#${ DAYS }` );
		const section = page.locator( '.wps-sfw-settings-section', { has: days } ).first();
		await expect( section ).toContainText( 'Win-back Emails' );
		if ( ! ( await days.isVisible() ) ) {
			await section.locator( '.wps-sfw-settings-section__head' ).first().click();
		}
		await section.locator( `[name="${ ENABLE }"]` ).evaluate( ( el ) => {
			/** @type {HTMLInputElement} */ ( el ).checked = true;
		} );
		await days.fill( '7,30' );
		await page.locator( `#${ DISCOUNT }` ).fill( '20' );
		await page.locator( '[name="wsp_save_other_settings"]' ).click();
		await page.waitForLoadState( 'domcontentloaded' );

		expect( getOption( ENABLE ) ).toBe( 'on' );
		expect( getOption( DAYS ) ).toBe( '7,30' );
		expect( String( getOption( DISCOUNT ) ) ).toBe( '20' );
	} );

	test( 'cancelling schedules one email per configured day', () => {
		const id  = seed.subscription_ids[ 0 ];
		const now = Math.floor( Date.now() / 1000 );
		setStatus( id, 'cancelled' );
		wp( [ 'eval', `do_action( 'wps_sfw_subscription_cancel', ${ id }, 'Cancel' );` ] );

		const first  = scheduledAt( id, 0 );
		const second = scheduledAt( id, 1 );
		expect( first ).toBeGreaterThanOrEqual( now + 7 * 86400 - 5 );
		expect( first ).toBeLessThanOrEqual( now + 7 * 86400 + 120 );
		expect( second ).toBeGreaterThanOrEqual( now + 30 * 86400 - 5 );
		expect( scheduledAt( id, 2 ) ).toBe( 0 );
	} );

	test( 'first email goes to the customer with a one-time come-back coupon', () => {
		const id  = seed.subscription_ids[ 0 ];
		const out = send( id, 0 );
		expect( out.sent ).toBe( true );
		expect( out.mails ).toHaveLength( 1 );
		const mail = out.mails[ 0 ];
		expect( mail.to ).toBe( EMAIL );
		expect( mail.subject ).toContain( 'We miss you' );

		const code = JSON.parse( smeta( id, 'wps_wsp_win_back_coupon' ) );
		expect( code ).toMatch( /^comeback-[a-z0-9]{8}$/i );
		expect( mail.message ).toContain( code );
		expect( mail.message ).toContain( '20% off' );
		expect( mail.message ).toContain( 'wps_wsp_win_back_opt_out=' + id );
		expect( mail.message ).toContain( 'Subscribe again' );

		const c = coupon( code );
		expect( c.type ).toBe( 'percent' );
		expect( c.amount ).toBe( 20 );
		expect( c.limit ).toBe( 1 );
		expect( c.emails ).toEqual( [ EMAIL ] );
		expect( c.products ).toEqual( [ seed.product_id ] );
		const now = Math.floor( Date.now() / 1000 );
		expect( c.expires ).toBeGreaterThan( now + 29 * 86400 );
		expect( c.expires ).toBeLessThan( now + 31 * 86400 );
	} );

	test( 'the same step is never sent twice; the next step reuses the coupon', () => {
		const id   = seed.subscription_ids[ 0 ];
		const code = JSON.parse( smeta( id, 'wps_wsp_win_back_coupon' ) );
		const again = send( id, 0 );
		expect( again.sent ).toBe( false );
		expect( again.skip ).toBe( 'already_sent' );
		expect( again.mails ).toHaveLength( 0 );

		const next = send( id, 1 );
		expect( next.sent ).toBe( true );
		expect( next.mails[ 0 ].message ).toContain( code );
		expect( JSON.parse( smeta( id, 'wps_wsp_win_back_sent' ) ) ).toEqual( [ 0, 1 ] );
	} );

	test( 'no email when the customer has subscribed again or the subscription is not cancelled', () => {
		const id    = seed.subscription_ids[ 1 ];
		const other = seed.subscription_ids[ 2 ];
		setStatus( id, 'active' );
		expect( send( id, 0 ).skip ).toBe( 'not_cancelled' );

		setStatus( id, 'cancelled' );
		setStatus( other, 'active' );
		const out = send( id, 0 );
		expect( out.skip ).toBe( 'resubscribed' );
		expect( out.mails ).toHaveLength( 0 );
	} );

	test( 'with discount 0 the email has no coupon; turning the feature off stops emails', () => {
		const id    = seed.subscription_ids[ 1 ];
		const other = seed.subscription_ids[ 2 ];
		setStatus( other, 'cancelled' );
		setOption( DISCOUNT, '0' );
		const out = send( id, 0 );
		expect( out.sent ).toBe( true );
		expect( out.mails[ 0 ].message ).not.toMatch( /comeback-/i );
		expect( out.mails[ 0 ].message ).toContain( 'pick up where you left off' );
		expect( JSON.parse( smeta( id, 'wps_wsp_win_back_coupon' ) ) ).toBe( '' );
		setOption( DISCOUNT, '20' );

		setOption( ENABLE, '' );
		expect( send( id, 1 ).skip ).toBe( 'disabled' );
		wp( [ 'eval', `do_action( 'wps_sfw_subscription_cancel', ${ other }, 'Cancel' );` ] );
		expect( scheduledAt( other, 0 ) ).toBe( 0 );
		setOption( ENABLE, 'on' );
	} );

	test( 'the opt-out link stops the remaining emails', async ( { page } ) => {
		const id = seed.subscription_ids[ 2 ];
		wp( [ 'eval', `do_action( 'wps_sfw_subscription_cancel', ${ id }, 'Cancel' );` ] );
		expect( scheduledAt( id, 0 ) ).toBeGreaterThan( 0 );
		const url = wp( [ 'eval', `echo WPS_WSP_Win_Back::opt_out_url( ${ id } );` ] );

		// A tampered key does nothing.
		await page.goto( url.replace( /key=[^&]+/, 'key=bad' ) );
		expect( JSON.parse( smeta( id, 'wps_wsp_win_back_opt_out' ) ) ).toBe( '' );

		await page.goto( url );
		await expect( page.getByText( 'You will not receive any more emails about your cancelled subscription.' ) ).toBeVisible();
		expect( Number( JSON.parse( smeta( id, 'wps_wsp_win_back_opt_out' ) ) ) ).toBeGreaterThan( 0 );
		expect( scheduledAt( id, 0 ) ).toBe( 0 );
		expect( scheduledAt( id, 1 ) ).toBe( 0 );
		expect( send( id, 0 ).skip ).toBe( 'opted_out' );
	} );
} );
