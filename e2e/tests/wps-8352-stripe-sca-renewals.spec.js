// @ts-check
/**
 * WPS-8352 – Stripe 3DS/SCA and Apple/Google Pay renewals.
 *
 * Runs a real WPS Stripe renewal against a mocked Stripe API
 * (fixtures/wps-8352-stripe-renewal.php): no request leaves the site, no email
 * is sent, and all created data is deleted. Skipped when WooCommerce Stripe is
 * not active (e.g. the CI site).
 */
const { test, expect } = require( '@playwright/test' );
const { wp, wpFixture } = require( './helpers/wp-cli' );

const stripeActive = () => 'yes' === wp( [ 'eval', 'echo class_exists( "WC_Gateway_Stripe" ) ? "yes" : "no";' ] );

test.describe( 'WPS-8352 Stripe renewals', () => {
	test.beforeAll( () => {
		test.skip( ! stripeActive(), 'WooCommerce Stripe is not active on this site' );
	} );

	for ( const scenario of [ 'sca_new_api', 'sca_old_api' ] ) {
		test( `authentication required (${ scenario }) fails cleanly and emails the customer a pay link`, () => {
			const r = wpFixture( 'wps-8352-stripe-renewal.php', [ scenario ] );

			expect( r.fatal ).toBeUndefined();
			expect( r.php_errors ).toEqual( [] );
			expect( r.requests ).toContain( 'POST payment_intents' );
			expect( r.status ).toBe( 'failed' );
			expect( r.needs_payment ).toBe( true );
			expect( r.transaction_id ).toBe( 'sca_old_api' === scenario ? 'ch_old8352' : 'ch_new8352' );
			expect( r.intent_meta ).toBe( 'pi_sca8352' );
			expect( r.notes.join( ' ' ) ).toContain( 'Stripe needs the customer to authenticate this renewal payment (3D Secure)' );

			const payLink = r.emails.filter( ( e ) => e.has_pay_link && e.to.startsWith( 'wps8352_' ) );
			expect( payLink ).toHaveLength( 1 );
		} );
	}

	test( 'Apple Pay / Google Pay wallet card renews off-session', () => {
		const r = wpFixture( 'wps-8352-stripe-renewal.php', [ 'wallet_ok' ] );

		expect( r.fatal ).toBeUndefined();
		expect( r.php_errors ).toEqual( [] );
		expect( r.status ).toBe( 'processing' );
		expect( r.transaction_id ).toBe( 'ch_ok8352' );
		expect( r.needs_payment ).toBe( false );
		expect( r.emails.filter( ( e ) => e.has_pay_link ) ).toHaveLength( 0 );
	} );
} );
