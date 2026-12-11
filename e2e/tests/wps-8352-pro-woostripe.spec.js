// @ts-check
/**
 * WPS-8352 (Pro) – Payment Plugins Stripe ("woostripe") renewal compatibility.
 *
 * Runs Pro's real woostripe renewal method with Payment Plugins Stripe
 * replaced by stand-ins (fixtures/wps-8352-pro-woostripe.php). No network,
 * emails captured, data deleted. Skipped when Pro is not active or when the
 * real Payment Plugins Stripe plugin is installed.
 */
const { test, expect } = require( '@playwright/test' );
const { wpFixture } = require( './helpers/wp-cli' );

function run( scenario ) {
	const r = wpFixture( 'wps-8352-pro-woostripe.php', [ scenario ] );
	test.skip( !! r.skip, r.skip );
	r.payLinkEmails = ( r.emails || [] ).filter( ( e ) => e.has_pay_link ).length;
	return r;
}

test.describe( 'WPS-8352 Pro woostripe renewals', () => {
	test( 'succeeded intent with latest_charge (current Stripe API) completes the renewal', () => {
		const r = run( 'success_new_api' );
		expect( r.fatal ).toBeUndefined();
		expect( r.php_errors ).toEqual( [] );
		expect( r.status ).toBe( 'processing' );
		expect( r.transaction_id ).toBe( 'ch_ok8352' );
		expect( r.payLinkEmails ).toBe( 0 );
	} );

	test( 'authentication_required error fails the renewal and emails a pay link', () => {
		const r = run( 'auth_error' );
		expect( r.fatal ).toBeUndefined();
		expect( r.php_errors ).toEqual( [] );
		expect( r.status ).toBe( 'failed' );
		expect( r.notes.join( ' ' ) ).toContain( 'The customer has been emailed a link to complete the renewal payment.' );
		expect( r.payLinkEmails ).toBe( 1 );
	} );

	test( 'requires_action without a charge waits for the customer and emails a pay link', () => {
		const r = run( 'requires_action' );
		expect( r.fatal ).toBeUndefined();
		expect( r.php_errors ).toEqual( [] );
		expect( r.status ).toBe( 'pending' );
		expect( r.notes.join( ' ' ) ).toContain( 'Stripe needs the customer to authenticate this renewal payment (3D Secure).' );
		expect( r.payLinkEmails ).toBe( 1 );
	} );
} );
