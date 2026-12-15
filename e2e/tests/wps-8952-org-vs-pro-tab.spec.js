// @ts-check
/**
 * WPS-8952 (Org) – "ORG vs Pro" tab: feature lists and comparison table.
 *
 * The tab is shown only while Pro is not active, so Pro is deactivated for the
 * main block (and reactivated after); the last block checks it is hidden with Pro.
 * Seeds its own admin (wps-8345 fixture) and deletes it after.
 */
const { test, expect } = require( '@playwright/test' );
const { wp, wpFixture, getOption, setOption, loginAsUser } = require( './helpers/wp-cli' );

const PRO     = 'woocommerce-subscriptions-pro';
const TAB     = '/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=subscriptions-for-woocommerce-subscriptions-free-vs-pro';
const GENERAL = '/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=subscriptions-for-woocommerce-general';
const OPTIONS = [ 'wps_sfw_onboarding_data_skipped', 'wps_sfw_multistep_done' ];

/** @type {Record<string, any>} */
const saved = {};
let proWasActive = false;
/** @type {any} */
let seed;
/** @type {any[]} */
let features = [];

const proActive = () => 'yes' === wp( [ 'eval', `echo in_array( '${ PRO }/${ PRO }.php', (array) get_option( 'active_plugins', array() ), true ) ? 'yes' : 'no';` ] );

test.describe.configure( { mode: 'serial' } );

test.beforeAll( () => {
	proWasActive = proActive();
	for ( const name of OPTIONS ) {
		saved[ name ] = getOption( name );
	}
	setOption( 'wps_sfw_onboarding_data_skipped', Math.floor( Date.now() / 1000 ) );
	setOption( 'wps_sfw_multistep_done', 'yes' );
	if ( proActive() ) {
		wp( [ 'plugin', 'deactivate', PRO ] );
	}
	seed     = wpFixture( 'wps-8345-seed.php', [ 'seed', '1' ] );
	features = JSON.parse( wp( [ 'eval', 'echo wp_json_encode( WPS_SFW_Org_Vs_Pro::features() );' ] ) );
} );

test.afterAll( () => {
	if ( seed ) {
		wpFixture( 'wps-8345-seed.php', [ 'cleanup', JSON.stringify( seed ) ] );
	}
	if ( proWasActive && ! proActive() ) {
		wp( [ 'plugin', 'activate', PRO ] );
	}
	for ( const name of OPTIONS ) {
		setOption( name, saved[ name ] );
	}
} );

test.describe( 'free plugin (Pro off)', () => {
	test( 'the tab is called "ORG vs Pro" and opens the comparison page', async ( { page, context, baseURL } ) => {
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( GENERAL );
		const tabLink = page.locator( 'a[href*="sfw_tab=subscriptions-for-woocommerce-subscriptions-free-vs-pro"]' ).first();
		await expect( tabLink ).toContainText( 'ORG vs Pro' );
		await expect( page.locator( 'a[href*="sfw_tab="]', { hasText: 'Free Vs Pro' } ) ).toHaveCount( 0 );

		await tabLink.click();
		await expect( page.locator( '#wps-sfw-org-vs-pro' ) ).toBeVisible();
		await expect( page.locator( '#wps-sfw-org-vs-pro h3' ).first() ).toHaveText( 'ORG vs Pro' );
	} );

	test( 'every feature is listed under its area with an ORG or Pro badge', async ( { page, context, baseURL } ) => {
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( TAB );
		await expect( page.locator( '.wps-sfw-ovp__group' ) ).toHaveCount( 5 );
		await expect( page.locator( '.wps-sfw-ovp__item' ) ).toHaveCount( features.length );

		const proOnly = features.filter( ( f ) => ! f.org ).length;
		await expect( page.locator( '.wps-sfw-ovp__item[data-availability="pro"] .wps-sfw-ovp__badge--pro' ) ).toHaveCount( proOnly );
		await expect( page.locator( '.wps-sfw-ovp__item[data-availability="both"] .wps-sfw-ovp__badge--both' ) ).toHaveCount( features.length - proOnly );

		// Features that came to the free plugin in this release are marked.
		await expect( page.locator( '.wps-sfw-ovp__badge--new' ) ).toHaveCount( features.filter( ( f ) => f.new ).length );
		for ( const title of [ 'Multiple quantities', 'Automatic retry of failed payments', 'Pre-renewal reminder email', 'Failed payment email with update-card link' ] ) {
			await expect( page.locator( '.wps-sfw-ovp__item', { hasText: title } ).locator( '.wps-sfw-ovp__badge--new' ) ).toHaveCount( 1 );
		}

		await expect( page.locator( '.wps-sfw-ovp__count-both' ) ).toHaveText( String( features.length - proOnly ) );
		await expect( page.locator( '.wps-sfw-ovp__count-pro' ) ).toHaveText( String( proOnly ) );
	} );

	test( 'the comparison table shows ORG and Pro side by side', async ( { page, context, baseURL } ) => {
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( TAB );
		const table = page.locator( '#wps-sfw-org-vs-pro-table' );
		await expect( table.locator( 'thead th' ) ).toHaveText( [ 'Feature', 'ORG (free)', 'Pro' ] );
		await expect( table.locator( '.wps-sfw-ovp__group-row' ) ).toHaveCount( 5 );
		await expect( table.locator( '.wps-sfw-ovp__row' ) ).toHaveCount( features.length );

		const row = ( title ) => table.locator( '.wps-sfw-ovp__row', { has: page.locator( 'td:first-child', { hasText: title } ) } ).first();
		await expect( row( 'Multiple quantities' ).locator( '.wps-sfw-ovp__org .wps-sfw-ovp__yes' ) ).toHaveCount( 1 );
		await expect( row( 'Variable subscription products' ).locator( '.wps-sfw-ovp__org .wps-sfw-ovp__no' ) ).toHaveCount( 1 );
		await expect( row( 'Variable subscription products' ).locator( '.wps-sfw-ovp__pro .wps-sfw-ovp__yes' ) ).toHaveCount( 1 );
		await expect( row( 'Automatic retry of failed payments' ).locator( '.wps-sfw-ovp__org' ) ).toContainText( 'Fixed: 1, 3, 5 days' );
		await expect( row( 'Automatic retry of failed payments' ).locator( '.wps-sfw-ovp__pro' ) ).toContainText( 'Your own schedule' );

		// Every Pro-only feature has a "not included" mark in the ORG column, and Pro has everything.
		await expect( table.locator( '.wps-sfw-ovp__row[data-availability="pro"] .wps-sfw-ovp__org .wps-sfw-ovp__no' ) ).toHaveCount( features.filter( ( f ) => ! f.org ).length );
		await expect( table.locator( '.wps-sfw-ovp__pro .wps-sfw-ovp__no' ) ).toHaveCount( 0 );
	} );

	test( 'Upgrade to Pro link is tracked and the refund line is shown', async ( { page, context, baseURL } ) => {
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( TAB );
		await expect( page.locator( '.wps-sfw-ovp__upgrade' ) ).toHaveAttribute( 'href', /utm_campaign=org-vs-pro/ );
		await expect( page.locator( '.wps-sfw-ovp__cta' ) ).toContainText( 'money-back guarantee' );
	} );

	test( 'developers can extend the list with the filter', () => {
		const out = wp( [ 'eval', `add_filter( 'wps_sfw_org_vs_pro_features', function ( $f ) { $f[] = array( 'group' => 'admin', 'title' => 'Extra', 'description' => 'x', 'org' => false, 'pro' => true, 'new' => false ); return $f; } ); echo count( WPS_SFW_Org_Vs_Pro::features() );` ] );
		expect( Number( out ) ).toBe( features.length + 1 );
	} );

	test( 'core: the other settings tabs are still there', async ( { page, context, baseURL } ) => {
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( GENERAL );
		for ( const slug of [ 'subscriptions-for-woocommerce-general', 'subscriptions-for-woocommerce-subscriptions-table', 'subscriptions-for-woocommerce-system-status' ] ) {
			await expect( page.locator( `a[href*="sfw_tab=${ slug }"]` ).first() ).toBeVisible();
		}
	} );
} );

test.describe( 'with Pro active', () => {
	test.beforeAll( () => {
		test.skip( ! proWasActive, 'Pro is not installed/active on this site' );
		wp( [ 'plugin', 'activate', PRO ] );
	} );

	test( 'the ORG vs Pro tab is hidden', async ( { page, context, baseURL } ) => {
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( GENERAL );
		await expect( page.locator( 'a[href*="sfw_tab=subscriptions-for-woocommerce-general"]' ).first() ).toBeVisible();
		await expect( page.locator( 'a[href*="sfw_tab=subscriptions-for-woocommerce-subscriptions-free-vs-pro"]' ) ).toHaveCount( 0 );
	} );
} );
