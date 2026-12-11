// @ts-check
/**
 * WPS-8347 – Upgrade trigger on variable products.
 *
 * Runs with Pro switched off (Pro is taken out of `active_plugins` without
 * running its hooks, then restored), and checks the prompt is absent with Pro
 * on when Pro is installed.
 */
const { test, expect } = require( '@playwright/test' );
const { wp, getOption, setOption, loginAsUser } = require( './helpers/wp-cli' );

const PRO = 'woocommerce-subscriptions-pro/woocommerce-subscriptions-pro.php';
const OPTIONS = [ 'active_plugins', 'wps_sfw_onboarding_data_skipped', 'wps_sfw_multistep_done' ];

/** @type {Record<string, any>} */
const saved = {};
/** @type {{ admin: number, variable: number, simple: number }} */
let ids;

function evalJson( php ) {
	return JSON.parse( wp( [ 'eval', php ] ) );
}

function setPro( active ) {
	const plugins = ( saved.active_plugins || [] ).filter( ( p ) => p !== PRO );
	if ( active && ( saved.active_plugins || [] ).includes( PRO ) ) {
		plugins.push( PRO );
	}
	setOption( 'active_plugins', plugins );
}

test.describe.configure( { mode: 'serial' } );

test.describe( 'WPS-8347 variable product upgrade trigger', () => {
	test.beforeAll( () => {
		for ( const name of OPTIONS ) {
			saved[ name ] = getOption( name );
		}
		setOption( 'wps_sfw_onboarding_data_skipped', Math.floor( Date.now() / 1000 ) );
		setOption( 'wps_sfw_multistep_done', 'yes' );
		setPro( false );

		ids = evalJson( `
			$s = wp_generate_password( 6, false );
			$admin = wp_insert_user( array( 'user_login' => 'wps8347_admin_' . $s, 'user_email' => 'wps8347_' . $s . '@example.invalid', 'user_pass' => wp_generate_password( 32 ), 'role' => 'administrator' ) );
			$v = new WC_Product_Variable(); $v->set_name( 'WPS-8347 Variable ' . $s ); $v->set_status( 'draft' ); $variable = $v->save();
			$p = new WC_Product_Simple(); $p->set_name( 'WPS-8347 Simple ' . $s ); $p->set_regular_price( '10' ); $p->set_status( 'draft' ); $simple = $p->save();
			echo wp_json_encode( array( 'admin' => $admin, 'variable' => $variable, 'simple' => $simple ) );
		` );
	} );

	test.afterAll( () => {
		for ( const name of OPTIONS ) {
			setOption( name, saved[ name ] );
		}
		if ( ids ) {
			wp( [ 'eval', `require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_post( ${ ids.variable }, true ); wp_delete_post( ${ ids.simple }, true ); wp_delete_user( ${ ids.admin } );` ] );
		}
	} );

	test.beforeEach( async ( { context, baseURL } ) => {
		await loginAsUser( context, ids.admin, baseURL );
	} );

	test( 'ticking Subscription on a variable product shows the Pro card', async ( { page } ) => {
		await page.goto( `/wp-admin/post.php?post=${ ids.variable }&action=edit` );
		await page.waitForLoadState( 'load' );
		await expect( page.locator( '#product-type' ) ).toHaveValue( 'variable' );

		const checkbox = page.locator( '#_wps_sfw_product' );
		const card     = page.locator( '#wps-sfw-variable-upgrade-card' );
		await expect( checkbox ).toBeVisible();
		await expect( card ).toBeHidden();

		await checkbox.check( { force: true } ).catch( () => {} );
		await expect( card ).toBeVisible();
		await expect( card ).toContainText( 'Variable subscriptions are Pro' );
		await expect( card.locator( '.wps-sfw-upgrade-card__refund' ) ).toContainText( '30-day' );
		await expect( card.locator( '.wps-sfw-upgrade-card__cta' ) ).toHaveAttribute( 'href', /utm_campaign=variable-product/ );
		await expect( checkbox ).not.toBeChecked();
		await expect( page.locator( '.wps_sfw_product_options' ) ).toBeHidden();

		await card.locator( '.wps-sfw-upgrade-card__dismiss' ).click();
		await expect( card ).toBeHidden();
	} );

	test( 'a variable product is never saved as a subscription', async ( { page } ) => {
		await page.goto( `/wp-admin/post.php?post=${ ids.variable }&action=edit` );
		await page.waitForLoadState( 'load' );
		await page.locator( '#_wps_sfw_product' ).check( { force: true } ).catch( () => {} );
		await page.locator( '#save-post' ).click();
		await page.waitForLoadState( 'domcontentloaded' );

		expect( wp( [ 'eval', `echo get_post_meta( ${ ids.variable }, '_wps_sfw_product', true );` ] ) ).not.toBe( 'yes' );
	} );

	test( 'simple products keep working as before', async ( { page } ) => {
		await page.goto( `/wp-admin/post.php?post=${ ids.simple }&action=edit` );
		await page.waitForLoadState( 'load' );
		const checkbox = page.locator( '#_wps_sfw_product' );
		await checkbox.check();

		await expect( checkbox ).toBeChecked();
		await expect( page.locator( '#wps-sfw-variable-upgrade-card' ) ).toBeHidden();
		await expect( page.locator( '.wps_sfw_product_options' ) ).toBeVisible();
	} );

	test( 'with Pro active there is no upgrade card', async ( { page } ) => {
		test.skip( ! ( saved.active_plugins || [] ).includes( PRO ), 'Pro is not installed/active on this site' );
		setPro( true );
		try {
			await page.goto( `/wp-admin/post.php?post=${ ids.variable }&action=edit` );
		await page.waitForLoadState( 'load' );
			await expect( page.locator( '#wps-sfw-variable-upgrade-card' ) ).toHaveCount( 0 );
		} finally {
			setPro( false );
		}
	} );
} );
