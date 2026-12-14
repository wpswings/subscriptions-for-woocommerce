// @ts-check
/**
 * WPS-8361 (Pro → Org) – Renewal payment failed email + update-card link.
 *
 * Three setups:
 *   a) Org only        – Pro is deactivated for this block and reactivated after.
 *   b) Org + Pro       – exactly one email per failure, Org's copy (with the link).
 *   c) new Pro + older Org – Org's email and trigger removed in-process; Pro's own copy sends, with the link.
 * Each setup also runs core regression checks. Emails are captured (pre_wp_mail).
 */
const { test, expect } = require( '@playwright/test' );
const { wp, wpFixture, getOption, setOption, loginAsUser } = require( './helpers/wp-cli' );

const PRO      = 'woocommerce-subscriptions-pro';
const SETTINGS = 'woocommerce_wps_wsp_payment_failed_retry_settings';
const OPTIONS  = [ SETTINGS, 'wsp_enable_automatic_retry_failed_attempts', 'wps_sfw_onboarding_data_skipped', 'wps_sfw_multistep_done', 'wps_sfw_frontend_subscription_layout' ];

/** @type {Record<string, any>} */
const saved = {};
const orders = [];
let proWasActive = false;

const proActive = () => 'yes' === wp( [ 'eval', `echo in_array( '${ PRO }/${ PRO }.php', (array) get_option( 'active_plugins', array() ), true ) ? 'yes' : 'no';` ] );
const emailClass = ( prefix = '' ) => wp( [ 'eval', `${ prefix } $m = WC()->mailer()->get_emails(); echo isset( $m['wps_wsp_payment_failed_retry'] ) ? get_class( $m['wps_wsp_payment_failed_retry'] ) : 'none';` ] );

const seedData = () => {
	const seed = wpFixture( 'wps-8345-seed.php', [ 'seed', '1' ] );
	wp( [ 'eval', `$s = wc_get_order( ${ seed.subscription_ids[ 0 ] } ); $s->set_billing_email( 'failed.wps8361@example.invalid' ); $s->save(); $p = wc_get_product( ${ seed.product_id } ); $p->set_status( 'publish' ); $p->save();` ] );
	return seed;
};
const cleanup = ( seed ) => seed && wpFixture( 'wps-8345-seed.php', [ 'cleanup', JSON.stringify( seed ) ] );

/**
 * Create a renewal order, fail it the way gateways do, and capture the emails.
 *
 * @param {any}    seed   Seed.
 * @param {string} code   Failure code.
 * @param {string} prefix PHP run first (e.g. to simulate an older free plugin).
 * @return {{order_id: number, pay_url: string, mails: any[]}}
 */
const failAndCapture = ( seed, code = 'card_declined', prefix = '' ) => {
	const out = JSON.parse( wp( [ 'eval', `${ prefix }
		$mails = array();
		add_filter( 'pre_wp_mail', function ( $r, $atts ) use ( &$mails ) { $mails[] = array( 'to' => $atts['to'], 'subject' => $atts['subject'], 'message' => $atts['message'], 'id' => '' ); return true; }, 10, 2 );
		// Tag each mail with its WooCommerce email ID; only the renewal-failed email is checked (WooCommerce sends its own failed-order emails too).
		add_action( 'woocommerce_email_sent', function ( $ok, $id ) use ( &$mails ) { if ( $mails ) { $mails[ count( $mails ) - 1 ]['id'] = $id; } }, 10, 2 );
		$o = wc_create_order( array( 'customer_id' => ${ seed.customer_id } ) );
		$o->add_product( wc_get_product( ${ seed.product_id } ), 1 );
		$o->set_billing_email( 'failed.wps8361@example.invalid' );
		$o->update_meta_data( 'wps_sfw_renewal_order', 'yes' );
		$o->update_meta_data( 'wps_sfw_subscription', ${ seed.subscription_ids[ 0 ] } );
		$o->calculate_totals(); $o->save();
		$o->update_status( 'failed' );
		do_action( 'wps_sfw_recurring_payment_failed', $o->get_id(), new WP_Error( '${ code }', 'Bank said ${ code }' ) );
		$mails = array_values( array_filter( $mails, function ( $m ) { return 'wps_wsp_payment_failed_retry' === $m['id']; } ) );
		echo wp_json_encode( array( 'order_id' => $o->get_id(), 'pay_url' => $o->get_checkout_payment_url(), 'mails' => $mails ) );
	` ] ) );
	orders.push( out.order_id );
	return out;
};

const coreRegression = ( getSeed ) => {
	test( 'core: customer sees the subscription in My Account', async ( { page, context, baseURL } ) => {
		const seed = getSeed();
		wp( [ 'eval', `wps_sfw_update_meta_data( ${ seed.subscription_ids[ 0 ] }, 'wps_subscription_status', 'active' );` ] );
		await loginAsUser( context, seed.customer_id, baseURL );
		await page.goto( seed.view_urls[ 0 ] );
		await expect( page.locator( '.woocommerce-MyAccount-content' ) ).toContainText( /active/i );
	} );

	test( 'core: other subscription emails are still registered', () => {
		const ids = JSON.parse( wp( [ 'eval', 'echo wp_json_encode( array_keys( WC()->mailer()->get_emails() ) );' ] ) );
		for ( const id of [ 'wps_sfw_cancel_subscription', 'wps_sfw_expired_subscription', 'wps_sfw_onhold_active_subscription', 'wps_wsp_payment_failed_retry' ] ) {
			expect( ids ).toContain( id );
		}
		expect( ids.filter( ( i ) => 'wps_wsp_payment_failed_retry' === i ) ).toHaveLength( 1 );
	} );

	test( 'core: failed renewal puts the subscription on hold', () => {
		const seed = getSeed();
		const sub  = seed.subscription_ids[ 0 ];
		wp( [ 'eval', `wps_sfw_update_meta_data( ${ sub }, 'wps_subscription_status', 'active' );` ] );
		failAndCapture( seed );
		expect( wp( [ 'eval', `echo wps_sfw_get_meta_data( ${ sub }, 'wps_subscription_status', true );` ] ) ).toBe( 'on-hold' );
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
	setOption( SETTINGS, { enabled: 'yes', subject: '', heading: '', email_type: 'html' } );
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
		setOption( 'wsp_enable_automatic_retry_failed_attempts', 'on' );
		seed = seedData();
	} );

	test.afterAll( () => cleanup( seed ) );

	test( 'the email is the free plugin\'s and is listed in WooCommerce emails', async ( { page, context, baseURL } ) => {
		expect( emailClass() ).toBe( 'Subscriptions_For_Woocommerce_Payment_Failed_Email' );
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( '/wp-admin/admin.php?page=wc-settings&tab=email' );
		await expect( page.locator( '#wpbody-content' ) ).toContainText( 'Subscription Renewal Payment Failed' );
	} );

	test( 'a failed renewal emails the customer with reason, retry date and update-card link', () => {
		const out = failAndCapture( seed );
		expect( out.mails ).toHaveLength( 1 );
		const mail = out.mails[ 0 ];
		expect( mail.to ).toBe( 'failed.wps8361@example.invalid' );
		expect( mail.subject ).toContain( 'Your subscription renewal payment failed' );
		expect( mail.message ).toContain( 'We will automatically retry the payment.' );
		expect( mail.message ).toContain( 'Reason: Bank said card_declined' );
		expect( mail.message ).toContain( 'Next retry date:' );
		expect( mail.message ).toContain( 'Update card and pay now' );
		// The link is the failed renewal's payment page (the CSS inliner may re-encode the & in it).
		const key = new URL( out.pay_url ).searchParams.get( 'key' );
		expect( mail.message ).toMatch( new RegExp( `href="[^"]*order-pay/${ out.order_id }/[^"]*key=${ key }` ) );
		expect( mail.message ).toContain( 'View your subscription' );
	} );

	test( 'hard decline: no retry promised, update-card link shown', () => {
		const out = failAndCapture( seed, 'expired_card' );
		expect( out.mails[ 0 ].message ).toContain( 'will not retry automatically' );
		expect( out.mails[ 0 ].message ).not.toContain( 'Next retry date:' );
		expect( out.mails[ 0 ].message ).toContain( 'Update card and pay now' );
	} );

	test( 'with retry off the email still goes out and asks for a new card', () => {
		setOption( 'wsp_enable_automatic_retry_failed_attempts', '' );
		const out = failAndCapture( seed );
		expect( out.mails ).toHaveLength( 1 );
		expect( out.mails[ 0 ].message ).toContain( 'Please update your payment method' );
		expect( out.mails[ 0 ].message ).toContain( 'Reason: Bank said card_declined' );
		setOption( 'wsp_enable_automatic_retry_failed_attempts', 'on' );
	} );

	test( 'the update-card link opens the payment page for the failed renewal', async ( { page, context, baseURL } ) => {
		const out = failAndCapture( seed );
		await loginAsUser( context, seed.customer_id, baseURL );
		await page.goto( out.pay_url );
		await expect( page.locator( '#order_review, form#order_review' ).first() ).toBeVisible();
	} );

	test( 'saved settings from Pro are kept: custom subject, plain text, and disabling', () => {
		setOption( SETTINGS, { enabled: 'yes', subject: 'Card problem at {site_title}', heading: '', email_type: 'plain' } );
		let out = failAndCapture( seed );
		expect( out.mails[ 0 ].subject ).toMatch( /^Card problem at / );
		// Plain emails are word-wrapped, so the URL may start on the next line.
		expect( out.mails[ 0 ].message ).toMatch( /Update card and pay now:\s+http\S*order-pay\// );
		expect( out.mails[ 0 ].message ).not.toContain( '<a ' );

		setOption( SETTINGS, { enabled: 'no', subject: '', heading: '', email_type: 'html' } );
		out = failAndCapture( seed );
		expect( out.mails ).toHaveLength( 0 );
		setOption( SETTINGS, { enabled: 'yes', subject: '', heading: '', email_type: 'html' } );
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
		setOption( 'wsp_enable_automatic_retry_failed_attempts', 'on' );
		seed = seedData();
	} );

	test.afterAll( () => cleanup( seed ) );

	test( 'one email per failure, from the free plugin\'s copy, with the link', () => {
		expect( emailClass() ).toBe( 'Subscriptions_For_Woocommerce_Payment_Failed_Email' );
		const out = failAndCapture( seed );
		expect( out.mails ).toHaveLength( 1 );
		expect( out.mails[ 0 ].message ).toContain( 'Reason: Bank said card_declined' );
		expect( out.mails[ 0 ].message ).toContain( 'Next retry date:' );
		expect( out.mails[ 0 ].message ).toContain( 'Update card and pay now' );
	} );

	coreRegression( () => seed );
} );

test.describe( 'c) new Pro with an older Org (no free copy of the email)', () => {
	/** @type {any} */
	let seed;
	// An older free plugin has neither the email nor its trigger.
	const olderOrg = `add_filter( 'wps_sfw_email_classes', function ( $e ) { unset( $e['wps_wsp_payment_failed_retry'] ); return $e; }, 1 ); WC()->mailer()->init(); global $wp_filter; foreach ( $wp_filter['wps_sfw_recurring_payment_failed']->callbacks as $p => $cbs ) { foreach ( $cbs as $k => $cb ) { if ( is_array( $cb['function'] ) && $cb['function'][0] instanceof WPS_SFW_Payment_Retry ) { unset( $wp_filter['wps_sfw_recurring_payment_failed']->callbacks[ $p ][ $k ] ); } } }`;

	test.beforeAll( () => {
		test.skip( ! proWasActive, 'Pro is not installed/active on this site' );
		seed = seedData();
	} );

	test.afterAll( () => cleanup( seed ) );

	test( 'Pro registers and sends its own copy, once, with the link', () => {
		expect( emailClass( olderOrg ) ).toBe( 'Woocommerce_Subscription_Pro_Payment_Failed_Email' );
		const out = failAndCapture( seed, 'card_declined', olderOrg );
		expect( out.mails ).toHaveLength( 1 );
		expect( out.mails[ 0 ].message ).toContain( 'Reason: Bank said card_declined' );
		expect( out.mails[ 0 ].message ).toContain( 'Update card and pay now' );
	} );
} );
