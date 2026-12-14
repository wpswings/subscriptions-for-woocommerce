// @ts-check
/**
 * WPS-8363 (Pro → Org) – Pre-renewal reminder email (default 7 days, cancel link).
 *
 * Three setups:
 *   a) Org only        – Pro is deactivated for this block and reactivated after.
 *   b) Org + new Pro   – the free plugin sends the reminder; Pro's copy, setting and daily action are gone.
 *   c) mixed versions  – an older Pro still running its reminder makes the free plugin stand down;
 *                        Pro's own email copy (kept for older free versions) still sends.
 * Each setup also runs core regression checks. Emails are captured (pre_wp_mail) and every
 * reminder pass is limited to this test's subscriptions, so other local data is untouched.
 */
const { test, expect } = require( '@playwright/test' );
const { wp, wpFixture, getOption, setOption, loginAsUser } = require( './helpers/wp-cli' );

const PRO       = 'woocommerce-subscriptions-pro';
const DAYS      = 'wsp_send_before_recurring_reminder';
const EMAIL_SET = 'woocommerce_wps_wsp_recurring_reminder_settings';
const OPTIONS   = [ DAYS, EMAIL_SET, 'wps_sfw_cancel_subscription_for_customer', 'wps_sfw_onboarding_data_skipped', 'wps_sfw_multistep_done', 'wps_sfw_frontend_subscription_layout' ];
const GENERAL   = '/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=subscriptions-for-woocommerce-general';
const PRO_TAB   = '/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=woocommerce-subscriptions-pro-others';
const DAY       = 86400;

/** @type {Record<string, any>} */
const saved = {};
let proWasActive = false;

const proActive = () => 'yes' === wp( [ 'eval', `echo in_array( '${ PRO }/${ PRO }.php', (array) get_option( 'active_plugins', array() ), true ) ? 'yes' : 'no';` ] );
const smeta     = ( id, key ) => wp( [ 'eval', `echo wps_sfw_get_meta_data( ${ Number( id ) }, ${ JSON.stringify( key ) }, true );` ] );
const scheduled = ( hook ) => wp( [ 'eval', `echo false === as_next_scheduled_action( '${ hook }' ) ? 'no' : 'yes';` ] );

const seedData = () => {
	const seed = wpFixture( 'wps-8345-seed.php', [ 'seed', '1' ] );
	const id   = seed.subscription_ids[ 0 ];
	wp( [ 'eval', `$s = wc_get_order( ${ id } ); $s->set_billing_email( 'remind.wps8363@example.invalid' ); $s->set_status( 'wc-wps_renewal' ); $s->save(); wps_sfw_update_meta_data( ${ id }, 'wps_parent_order', ${ id } );` ] );
	return seed;
};
const cleanup = ( seed ) => seed && wpFixture( 'wps-8345-seed.php', [ 'cleanup', JSON.stringify( seed ) ] );

/**
 * Put the next payment N days out (fresh cycle: clears the "sent" markers).
 *
 * @param {number} id   Subscription.
 * @param {number} days Days.
 * @param {string} status Subscription status.
 */
const renewIn = ( id, days, status = 'active' ) => wp( [ 'eval', `wps_sfw_update_meta_data( ${ id }, 'wps_next_payment_date', current_time( 'timestamp' ) + ${ days } * DAY_IN_SECONDS + 3600 ); wps_sfw_update_meta_data( ${ id }, 'wps_subscription_status', '${ status }' ); wps_sfw_update_meta_data( ${ id }, 'wps_wsp_recurring_reminder_sent_for', '' ); wps_sfw_update_meta_data( ${ id }, 'wps_sfw_is_recurring_reminder_sent', '' );` ] );

/**
 * Run the free plugin's daily pass for this subscription only and capture the reminder emails.
 *
 * @param {number} id     Subscription.
 * @param {string} prefix PHP run first.
 * @return {{sent: number, mails: any[]}}
 */
const pass = ( id, prefix = '' ) => JSON.parse( wp( [ 'eval', `${ prefix }
	$mails = array();
	add_filter( 'pre_wp_mail', function ( $r, $a ) use ( &$mails ) { $mails[] = array( 'to' => $a['to'], 'subject' => $a['subject'], 'message' => $a['message'], 'id' => '' ); return true; }, 10, 2 );
	add_action( 'woocommerce_email_sent', function ( $ok, $eid ) use ( &$mails ) { if ( $mails ) { $mails[ count( $mails ) - 1 ]['id'] = $eid; } }, 10, 2 );
	add_filter( 'wps_sfw_renewal_reminder_subscription_ids', function ( $ids ) { return array_values( array_intersect( $ids, array( ${ id } ) ) ); } );
	$sent = ( new WPS_SFW_Renewal_Reminder() )->send_due_reminders();
	$mails = array_values( array_filter( $mails, function ( $m ) { return 'wps_wsp_recurring_reminder' === $m['id']; } ) );
	echo wp_json_encode( array( 'sent' => $sent, 'mails' => $mails ) );
` ] ) );

const coreRegression = ( getSeed ) => {
	test( 'core: customer sees the subscription in My Account', async ( { page, context, baseURL } ) => {
		const seed = getSeed();
		wp( [ 'eval', `wps_sfw_update_meta_data( ${ seed.subscription_ids[ 0 ] }, 'wps_subscription_status', 'active' );` ] );
		await loginAsUser( context, seed.customer_id, baseURL );
		await page.goto( seed.view_urls[ 0 ] );
		await expect( page.locator( '.woocommerce-MyAccount-content' ) ).toContainText( /active/i );
	} );

	test( 'core: subscription emails registered once each', () => {
		const ids = JSON.parse( wp( [ 'eval', 'echo wp_json_encode( array_keys( WC()->mailer()->get_emails() ) );' ] ) );
		for ( const id of [ 'wps_sfw_cancel_subscription', 'wps_sfw_expired_subscription', 'wps_wsp_recurring_reminder' ] ) {
			expect( ids.filter( ( i ) => i === id ) ).toHaveLength( 1 );
		}
	} );

	test( 'core: admin subscriptions list shows the subscription', async ( { page, context, baseURL } ) => {
		const seed = getSeed();
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( `/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=subscriptions-for-woocommerce-subscriptions-table&s=${ seed.subscription_ids[ 0 ] }` );
		await expect( page.locator( 'table.wp-list-table' ) ).toContainText( String( seed.subscription_ids[ 0 ] ) );
	} );
};

test.describe.configure( { mode: 'serial' } );

test.beforeAll( () => {
	proWasActive = proActive();
	for ( const name of OPTIONS ) {
		saved[ name ] = getOption( name );
	}
	setOption( 'wps_sfw_onboarding_data_skipped', Math.floor( Date.now() / 1000 ) );
	setOption( 'wps_sfw_multistep_done', 'yes' );
	setOption( 'wps_sfw_frontend_subscription_layout', 'default' );
	setOption( 'wps_sfw_cancel_subscription_for_customer', 'on' );
	setOption( EMAIL_SET, { enabled: 'yes', subject: '', heading: '', email_type: 'html' } );
} );

test.afterAll( () => {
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
		setOption( DAYS, null );
		seed = seedData();
	} );

	test.afterAll( () => cleanup( seed ) );

	test( 'setting defaults to 7 days, saves, and the email is listed', async ( { page, context, baseURL } ) => {
		expect( wp( [ 'eval', 'echo wps_sfw_renewal_reminder_days();' ] ) ).toBe( '7' );
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( GENERAL );
		const field = page.locator( `#${ DAYS }` );
		await expect( field ).toHaveValue( '7' );
		await field.fill( '10' );
		await page.locator( '[name="wps_sfw_save_general_settings"]' ).click();
		await page.waitForLoadState( 'domcontentloaded' );
		expect( String( getOption( DAYS ) ) ).toBe( '10' );
		expect( scheduled( 'wps_sfw_send_renewal_reminders' ) ).toBe( 'yes' );

		await page.goto( '/wp-admin/admin.php?page=wc-settings&tab=email' );
		await expect( page.locator( '#wpbody-content' ) ).toContainText( 'Subscription Recurring Payment Notification' );
		setOption( DAYS, null );
	} );

	test( 'a renewal within 7 days gets one reminder with date, manage and cancel links', () => {
		const id = seed.subscription_ids[ 0 ];
		renewIn( id, 5 );
		const out = pass( id );
		expect( out.mails ).toHaveLength( 1 );
		const mail = out.mails[ 0 ];
		expect( mail.to ).toBe( 'remind.wps8363@example.invalid' );
		expect( mail.subject ).toContain( 'Reminder Of Recurring Payment' );
		expect( mail.message ).toContain( `Your subscription #${ id } renews on` );
		expect( mail.message ).toContain( 'Manage subscription' );
		expect( mail.message ).toContain( 'Cancel subscription' );
		expect( mail.message ).toContain( `show-subscription/${ id }` );
		expect( smeta( id, 'wps_wsp_recurring_reminder_sent_for' ) ).toBe( smeta( id, 'wps_next_payment_date' ) );

		// The next daily pass does not repeat it.
		expect( pass( id ).mails ).toHaveLength( 0 );
	} );

	test( 'outside the window nothing is sent; a longer setting includes it', () => {
		const id = seed.subscription_ids[ 0 ];
		renewIn( id, 9 );
		expect( pass( id ).mails ).toHaveLength( 0 );
		setOption( DAYS, '10' );
		expect( pass( id ).mails ).toHaveLength( 1 );
		setOption( DAYS, null );
	} );

	test( 'a value saved in Pro (3 days) is honoured', () => {
		const id = seed.subscription_ids[ 0 ];
		setOption( DAYS, '3' );
		renewIn( id, 5 );
		expect( pass( id ).mails ).toHaveLength( 0 );
		renewIn( id, 2 );
		expect( pass( id ).mails ).toHaveLength( 1 );
		setOption( DAYS, null );
	} );

	test( 'no cancel link when customers cannot cancel', () => {
		const id = seed.subscription_ids[ 0 ];
		setOption( 'wps_sfw_cancel_subscription_for_customer', '' );
		renewIn( id, 5 );
		const out = pass( id );
		expect( out.mails[ 0 ].message ).toContain( 'Manage subscription' );
		expect( out.mails[ 0 ].message ).not.toContain( 'Cancel subscription' );
		setOption( 'wps_sfw_cancel_subscription_for_customer', 'on' );
	} );

	test( 'a reminder already sent by the old flag is not repeated; a new cycle gets one', () => {
		const id = seed.subscription_ids[ 0 ];
		renewIn( id, 5 );
		wp( [ 'eval', `wps_sfw_update_meta_data( ${ id }, 'wps_sfw_is_recurring_reminder_sent', 'sent' );` ] );
		expect( pass( id ).mails ).toHaveLength( 0 );
		expect( smeta( id, 'wps_wsp_recurring_reminder_sent_for' ) ).toBe( smeta( id, 'wps_next_payment_date' ) );

		wp( [ 'eval', `wps_sfw_update_meta_data( ${ id }, 'wps_next_payment_date', current_time( 'timestamp' ) + 6 * DAY_IN_SECONDS );` ] );
		expect( pass( id ).mails ).toHaveLength( 1 );
	} );

	test( 'on-hold and cancelled subscriptions get no reminder', () => {
		const id = seed.subscription_ids[ 0 ];
		for ( const status of [ 'on-hold', 'cancelled' ] ) {
			renewIn( id, 5, status );
			expect( pass( id ).mails ).toHaveLength( 0 );
		}
		renewIn( id, 30 );
	} );

	coreRegression( () => seed );
} );

test.describe( 'b) Org + new Pro', () => {
	/** @type {any} */
	let seed;

	test.beforeAll( () => {
		test.skip( ! proWasActive, 'Pro is not installed/active on this site' );
		if ( ! proActive() ) {
			wp( [ 'plugin', 'activate', PRO ] );
		}
		setOption( DAYS, null );
		seed = seedData();
	} );

	test.afterAll( () => cleanup( seed ) );

	test( 'the free plugin owns the reminder: one setting, its email, its daily pass only', async ( { page, context, baseURL } ) => {
		expect( wp( [ 'eval', `$m = WC()->mailer()->get_emails(); echo get_class( $m['wps_wsp_recurring_reminder'] );` ] ) ).toBe( 'Subscriptions_For_Woocommerce_Renewal_Reminder_Email' );
		expect( wp( [ 'eval', `echo has_action( 'wps_wsp_send_reminder_recurring' ) ? 'pro' : 'none';` ] ) ).toBe( 'none' );

		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( GENERAL );
		await expect( page.locator( `#${ DAYS }` ) ).toHaveValue( '7' );
		await page.goto( PRO_TAB );
		await expect( page.locator( '#wpbody-content' ) ).toBeVisible();
		await expect( page.locator( `[name="${ DAYS }"]` ) ).toHaveCount( 0 );
		expect( scheduled( 'wps_sfw_send_renewal_reminders' ) ).toBe( 'yes' );
		expect( scheduled( 'wps_wsp_send_reminder_recurring' ) ).toBe( 'no' );
	} );

	test( 'one reminder per cycle with Pro active', () => {
		const id = seed.subscription_ids[ 0 ];
		renewIn( id, 5 );
		const out = pass( id );
		expect( out.mails ).toHaveLength( 1 );
		expect( out.mails[ 0 ].message ).toContain( 'Cancel subscription' );
		expect( pass( id ).mails ).toHaveLength( 0 );
	} );

	coreRegression( () => seed );
} );

test.describe( 'c) mixed versions', () => {
	/** @type {any} */
	let seed;

	test.beforeAll( () => {
		test.skip( ! proWasActive, 'Pro is not installed/active on this site' );
		seed = seedData();
	} );

	test.afterAll( () => cleanup( seed ) );

	test( 'older Pro still running its reminder: the free plugin stands down', () => {
		const id    = seed.subscription_ids[ 0 ];
		const older = `add_action( 'wps_wsp_send_reminder_recurring', '__return_null' );`;
		renewIn( id, 5 );
		expect( pass( id, older ) ).toEqual( { sent: 0, mails: [] } );
		const fields = JSON.parse( wp( [ 'eval', `${ older } echo wp_json_encode( array_column( apply_filters( 'wps_sfw_general_settings_array', array() ), 'id' ) );` ] ) );
		expect( fields ).not.toContain( DAYS );
	} );

	test( 'new Pro with an older free plugin: Pro\'s own email copy still sends', () => {
		const id  = seed.subscription_ids[ 0 ];
		renewIn( id, 5 );
		const out = JSON.parse( wp( [ 'eval', `
			$mails = array();
			add_filter( 'pre_wp_mail', function ( $r, $a ) use ( &$mails ) { $mails[] = array( 'to' => $a['to'], 'message' => $a['message'] ); return true; }, 10, 2 );
			$email = require WOOCOMMERCE_SUBSCRIPTIONS_PRO_DIR_PATH . 'emails/class-woocommerce-subscription-pro-reminder-email.php';
			$email->trigger( ${ id } );
			echo wp_json_encode( array( 'class' => get_class( $email ), 'mails' => $mails ) );
		` ] ) );
		expect( out.class ).toBe( 'Woocommerce_Subscription_Pro_Reminder_Email' );
		expect( out.mails ).toHaveLength( 1 );
		expect( out.mails[ 0 ].to ).toBe( 'remind.wps8363@example.invalid' );
	} );
} );
