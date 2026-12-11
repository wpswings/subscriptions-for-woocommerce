// @ts-check
/**
 * WPS-8354 (Pro) – Skip next delivery.
 *
 * Needs Pro active (skipped otherwise, e.g. on the free plugin's CI). Seeds its
 * own users and subscriptions (wps-8345 fixture) and restores options after.
 */
const { test, expect } = require( '@playwright/test' );
const { wp, wpFixture, getOption, setOption, loginAsUser } = require( './helpers/wp-cli' );

const OPTIONS = [ 'wsp_allow_customer_skip_delivery', 'wsp_max_consecutive_skips', 'wps_sfw_frontend_subscription_layout', 'wps_sfw_onboarding_data_skipped', 'wps_sfw_multistep_done' ];
const SETTINGS = '/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=woocommerce-subscriptions-pro-others';

/** @type {Record<string, any>} */
const saved = {};
/** @type {any} */
let seed;
let otherUser = 0;

const proActive = () => 'yes' === wp( [ 'eval', 'echo class_exists( "WPS_WSP_Skip_Delivery" ) ? "yes" : "no";' ] );
const meta = ( id, key ) => wp( [ 'eval', `echo wp_json_encode( wps_sfw_get_meta_data( ${ Number( id ) }, ${ JSON.stringify( key ) }, true ) );` ] );
const following = ( ts ) => Number( wp( [ 'eval', `echo wps_sfw_susbcription_calculate_time( ${ Number( ts ) }, 1, 'month' );` ] ) );
const setNext = ( id, days ) => {
	const ts = Number( wp( [ 'eval', `$t = current_time( 'timestamp' ) + ${ days } * DAY_IN_SECONDS; wps_sfw_update_meta_data( ${ id }, 'wps_next_payment_date', $t ); wps_sfw_update_meta_data( ${ id }, 'wps_wsp_consecutive_skips', 0 ); wps_sfw_update_meta_data( ${ id }, 'wps_susbcription_end', 0 ); echo $t;` ] ) );
	return ts;
};

test.describe.configure( { mode: 'serial' } );

test.describe( 'WPS-8354 Pro skip next delivery', () => {
	test.beforeAll( () => {
		test.skip( ! proActive(), 'Pro is not active on this site' );
		for ( const name of OPTIONS ) {
			saved[ name ] = getOption( name );
		}
		setOption( 'wps_sfw_onboarding_data_skipped', Math.floor( Date.now() / 1000 ) );
		setOption( 'wps_sfw_multistep_done', 'yes' );
		setOption( 'wps_sfw_frontend_subscription_layout', 'default' );
		setOption( 'wsp_allow_customer_skip_delivery', 'on' );
		setOption( 'wsp_max_consecutive_skips', '1' );
		seed = wpFixture( 'wps-8345-seed.php', [ 'seed', '2' ] );
		otherUser = Number( wp( [ 'eval', `$s = wp_generate_password( 6, false ); echo wp_insert_user( array( 'user_login' => 'wps8354_other_' . $s, 'user_email' => 'wps8354_' . $s . '@example.invalid', 'user_pass' => wp_generate_password( 32 ), 'role' => 'customer' ) );` ] ) );
	} );

	test.afterAll( () => {
		if ( ! seed ) {
			return;
		}
		wpFixture( 'wps-8345-seed.php', [ 'cleanup', JSON.stringify( seed ) ] );
		wp( [ 'eval', `require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( ${ otherUser } );` ] );
		for ( const name of OPTIONS ) {
			setOption( name, saved[ name ] );
		}
	} );

	test( 'settings sit with the other customer self-service options', async ( { page, context, baseURL } ) => {
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( SETTINGS );
		await expect( page.locator( '#wsp_allow_customer_skip_delivery' ) ).toHaveCount( 1 );
		await expect( page.locator( '#wsp_max_consecutive_skips' ) ).toHaveValue( '1' );
		const order = await page.evaluate( () => [ ...document.querySelectorAll( 'input[id]' ) ].map( ( el ) => el.id ).filter( ( id ) => [ 'wsp_allow_customer_subsciption_edit', 'wsp_allow_customer_skip_delivery', 'wsp_max_consecutive_skips' ].includes( id ) ) );
		expect( order ).toEqual( [ 'wsp_allow_customer_subsciption_edit', 'wsp_allow_customer_skip_delivery', 'wsp_max_consecutive_skips' ] );
	} );

	test( 'customer skips the next delivery: next payment moves one period, note and log added', async ( { page, context, baseURL } ) => {
		const id   = seed.subscription_ids[ 0 ];
		const next = setNext( id, 5 );
		await loginAsUser( context, seed.customer_id, baseURL );
		await page.goto( seed.view_urls[ 0 ] );

		await page.locator( 'a.wps_wsp_skip_next_delivery' ).click();
		await expect( page.getByText( 'Your next delivery has been skipped.' ) ).toBeVisible();
		expect( page.url() ).not.toContain( 'wps_wsp_skip_next' );

		expect( Number( JSON.parse( meta( id, 'wps_next_payment_date' ) ) ) ).toBe( following( next ) );
		expect( Number( JSON.parse( meta( id, 'wps_wsp_consecutive_skips' ) ) ) ).toBe( 1 );
		const log = JSON.parse( meta( id, 'wps_wsp_skipped_deliveries' ) );
		expect( log ).toHaveLength( 1 );
		expect( log[ 0 ].skipped ).toBe( next );
		expect( log[ 0 ].by ).toBe( 'customer' );
		expect( wp( [ 'eval', `echo implode( ' | ', wp_list_pluck( wc_get_order_notes( array( 'order_id' => ${ id } ) ), 'content' ) );` ] ) ).toContain( 'skipped by customer' );
	} );

	test( 'the in-a-row limit blocks another skip until a renewal happens', async ( { page, context, baseURL } ) => {
		const id = seed.subscription_ids[ 0 ];
		await loginAsUser( context, seed.customer_id, baseURL );
		await page.goto( seed.view_urls[ 0 ] );
		await expect( page.locator( 'a.wps_wsp_skip_next_delivery' ) ).toHaveCount( 0 );
		await expect( page.locator( '.wps_wsp_skip_unavailable' ) ).toContainText( 'at most 1 delivery in a row' );

		const before = meta( id, 'wps_next_payment_date' );
		const url    = wp( [ 'eval', `wp_set_current_user( ${ seed.customer_id } ); echo WPS_WSP_Skip_Delivery::skip_url( ${ id } );` ] );
		await page.goto( new URL( url, seed.view_urls[ 0 ] ).toString().replace( /^.*\?/, seed.view_urls[ 0 ] + '?' ) );
		await expect( page.getByText( 'at most 1 delivery in a row' ).first() ).toBeVisible();
		expect( meta( id, 'wps_next_payment_date' ) ).toBe( before );

		// A renewal resets the run.
		expect( wp( [ 'eval', `global $wp_filter; $found = false; foreach ( $wp_filter['wps_sfw_renewal_order_creation']->callbacks as $cbs ) { foreach ( $cbs as $cb ) { if ( is_array( $cb['function'] ) && $cb['function'][0] instanceof WPS_WSP_Skip_Delivery && 'reset_consecutive_skips' === $cb['function'][1] ) { $found = true; } } } echo $found ? 'yes' : 'no';` ] ) ).toBe( 'yes' );
		wp( [ 'eval', `( new WPS_WSP_Skip_Delivery() )->reset_consecutive_skips( null, ${ id } );` ] );
		await page.goto( seed.view_urls[ 0 ] );
		await expect( page.locator( 'a.wps_wsp_skip_next_delivery' ) ).toHaveCount( 1 );
	} );

	test( 'cannot skip past the subscription end date', async ( { page, context, baseURL } ) => {
		const id   = seed.subscription_ids[ 0 ];
		const next = setNext( id, 5 );
		wp( [ 'eval', `wps_sfw_update_meta_data( ${ id }, 'wps_susbcription_end', ${ next } + 10 * DAY_IN_SECONDS );` ] );
		await loginAsUser( context, seed.customer_id, baseURL );
		await page.goto( seed.view_urls[ 0 ] );
		await expect( page.locator( 'a.wps_wsp_skip_next_delivery' ) ).toHaveCount( 0 );
		await expect( page.locator( '.wps_wsp_skip_unavailable' ) ).toContainText( 'ends before the following delivery' );
	} );

	test( 'bad nonce or another customer changes nothing', async ( { page, context, baseURL } ) => {
		const id   = seed.subscription_ids[ 1 ];
		const next = setNext( id, 5 );

		await loginAsUser( context, seed.customer_id, baseURL );
		await page.goto( `${ seed.view_urls[ 1 ] }${ seed.view_urls[ 1 ].includes( '?' ) ? '&' : '?' }wps_wsp_skip_next=${ id }&_wpnonce=bad` );
		expect( Number( JSON.parse( meta( id, 'wps_next_payment_date' ) ) ) ).toBe( next );

		// Another logged-in customer with their own valid nonce for this subscription.
		await context.clearCookies();
		await loginAsUser( context, otherUser, baseURL );
		const nonce = wp( [ 'eval', `wp_set_current_user( ${ otherUser } ); echo wp_create_nonce( 'wps_wsp_skip_next_${ id }' );` ] );
		await page.goto( `/?wps_wsp_skip_next=${ id }&_wpnonce=${ nonce }` );
		expect( Number( JSON.parse( meta( id, 'wps_next_payment_date' ) ) ) ).toBe( next );
	} );

	test( 'no button when the setting is off', async ( { page, context, baseURL } ) => {
		setOption( 'wsp_allow_customer_skip_delivery', '' );
		try {
			setNext( seed.subscription_ids[ 1 ], 5 );
			await loginAsUser( context, seed.customer_id, baseURL );
			await page.goto( seed.view_urls[ 1 ] );
			await expect( page.locator( 'a.wps_wsp_skip_next_delivery' ) ).toHaveCount( 0 );
		} finally {
			setOption( 'wsp_allow_customer_skip_delivery', 'on' );
		}
	} );

	test( 'Aurora layout shows the button too', async ( { page, context, baseURL } ) => {
		setOption( 'wps_sfw_frontend_subscription_layout', 'aurora' );
		setNext( seed.subscription_ids[ 1 ], 5 );
		await loginAsUser( context, seed.customer_id, baseURL );
		await page.goto( seed.view_urls[ 1 ] );
		await expect( page.locator( 'a.wps_wsp_skip_next_delivery' ) ).toHaveCount( 1 );
	} );
} );
