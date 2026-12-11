// @ts-check
/**
 * WPS-8355 (Pro) – Installments / split payments.
 *
 * Needs Pro active (skipped otherwise). Seeds its own users, product and
 * subscriptions (wps-8345 fixture), restores options and deletes data after.
 */
const { test, expect } = require( '@playwright/test' );
const { wp, wpFixture, getOption, setOption, loginAsUser } = require( './helpers/wp-cli' );

const OPTIONS = [ 'wsp_allow_installment_cancellation', 'wps_sfw_cancel_subscription_for_customer', 'wps_sfw_frontend_subscription_layout', 'wps_sfw_onboarding_data_skipped', 'wps_sfw_multistep_done', 'wps_sfw_cancel_survey_enable' ];

/** @type {Record<string, any>} */
const saved = {};
/** @type {any} */
let seed;
const extraOrders = [];

const proActive = () => 'yes' === wp( [ 'eval', 'echo class_exists( "WPS_WSP_Installments" ) ? "yes" : "no";' ] );
const pmeta = ( id, key ) => wp( [ 'eval', `echo get_post_meta( ${ Number( id ) }, ${ JSON.stringify( key ) }, true );` ] );
const paidOrder = () => {
	const id = Number( wp( [ 'eval', `$o = wc_create_order( array( 'customer_id' => ${ seed.customer_id } ) ); $o->add_product( wc_get_product( ${ seed.product_id } ), 1 ); $o->calculate_totals(); $o->set_status( 'completed' ); $o->save(); echo $o->get_id();` ] ) );
	extraOrders.push( id );
	return id;
};

test.describe.configure( { mode: 'serial' } );

test.describe( 'WPS-8355 Pro installments', () => {
	test.beforeAll( () => {
		test.skip( ! proActive(), 'Pro is not active on this site' );
		for ( const name of OPTIONS ) {
			saved[ name ] = getOption( name );
		}
		setOption( 'wps_sfw_onboarding_data_skipped', Math.floor( Date.now() / 1000 ) );
		setOption( 'wps_sfw_multistep_done', 'yes' );
		setOption( 'wps_sfw_frontend_subscription_layout', 'default' );
		setOption( 'wps_sfw_cancel_subscription_for_customer', 'on' );
		setOption( 'wps_sfw_cancel_survey_enable', '' );
		setOption( 'wsp_allow_installment_cancellation', '' );
		seed = wpFixture( 'wps-8345-seed.php', [ 'seed', '1' ] );
		wp( [ 'eval', `$p = wc_get_product( ${ seed.product_id } ); $p->set_regular_price( '25' ); $p->set_status( 'publish' ); $p->save();` ] );
	} );

	test.afterAll( () => {
		if ( ! seed ) {
			return;
		}
		for ( const id of extraOrders ) {
			wp( [ 'eval', `$o = wc_get_order( ${ id } ); if ( $o ) { $o->delete( true ); }` ] );
		}
		wpFixture( 'wps-8345-seed.php', [ 'cleanup', JSON.stringify( seed ) ] );
		for ( const name of OPTIONS ) {
			setOption( name, saved[ name ] );
		}
	} );

	test( 'admin sets a product as a 4-installment plan; expiry follows', async ( { page, context, baseURL } ) => {
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( `/wp-admin/post.php?post=${ seed.product_id }&action=edit` );
		await page.waitForLoadState( 'load' );
		await page.locator( '.wps_sfw_product_options a' ).click();
		await page.locator( '#wps_wsp_installment_plan' ).check();
		await page.locator( '#wps_wsp_installment_count' ).fill( '4' );
		await page.locator( '#publish' ).click();
		await page.waitForLoadState( 'domcontentloaded' );

		expect( pmeta( seed.product_id, 'wps_wsp_installment_plan' ) ).toBe( 'yes' );
		expect( pmeta( seed.product_id, 'wps_wsp_installment_count' ) ).toBe( '4' );
		expect( pmeta( seed.product_id, 'wps_sfw_subscription_expiry_number' ) ).toBe( '4' );
		expect( pmeta( seed.product_id, 'wps_sfw_subscription_expiry_interval' ) ).toBe( 'month' );
	} );

	test( 'an invalid installment count turns the plan off', () => {
		wp( [ 'eval', `$_POST = array( 'wps_wsp_installment_plan' => 'yes', 'wps_wsp_installment_count' => '1' ); ( new WPS_WSP_Installments() )->save_product_fields( ${ seed.product_id }, $_POST );` ] );
		expect( pmeta( seed.product_id, 'wps_wsp_installment_plan' ) ).toBe( 'no' );
		wp( [ 'eval', `$_POST = array( 'wps_wsp_installment_plan' => 'yes', 'wps_wsp_installment_count' => '4' ); ( new WPS_WSP_Installments() )->save_product_fields( ${ seed.product_id }, $_POST );` ] );
		expect( pmeta( seed.product_id, 'wps_wsp_installment_count' ) ).toBe( '4' );
	} );

	test( 'product page and cart show the installment plan', async ( { page, context, baseURL } ) => {
		await loginAsUser( context, seed.customer_id, baseURL );
		const url = wp( [ 'eval', `echo get_permalink( ${ seed.product_id } );` ] );
		await page.goto( url );
		await expect( page.locator( '.wps-wsp-installment-summary' ).first() ).toContainText( /Pay in 4 installments of .*25\.00.*\(total .*100\.00\)/ );

		await page.goto( `/?add-to-cart=${ seed.product_id }` );
		await page.goto( wp( [ 'eval', 'echo wc_get_cart_url();' ] ) );
		await expect( page.getByText( 'Installment plan' ).first() ).toBeVisible();
		await expect( page.getByText( '4 payments' ).first() ).toBeVisible();
	} );

	test( 'a new subscription gets the plan from its product', () => {
		const id = seed.subscription_ids[ 0 ];
		wp( [ 'eval', `wps_sfw_update_meta_data( ${ id }, 'product_id', ${ seed.product_id } ); ( new WPS_WSP_Installments() )->copy_plan_to_subscription( ${ id }, 0 );` ] );
		expect( wp( [ 'eval', `echo wps_sfw_get_meta_data( ${ id }, 'wps_wsp_installment_count', true );` ] ) ).toBe( '4' );
	} );

	test( 'customer sees progress and cannot cancel until paid in full', async ( { page, context, baseURL } ) => {
		const id     = seed.subscription_ids[ 0 ];
		const parent = paidOrder();
		wp( [ 'eval', `wps_sfw_update_meta_data( ${ id }, 'wps_parent_order', ${ parent } ); wps_sfw_update_meta_data( ${ id }, 'wps_wsp_renewal_order_data', array() );` ] );

		await loginAsUser( context, seed.customer_id, baseURL );
		await page.goto( seed.view_urls[ 0 ] );
		await expect( page.locator( '.wps-wsp-installment-progress' ) ).toContainText( '1 of 4 paid, 3 left' );
		await expect( page.locator( 'a.wps_sfw_cancel_subscription' ) ).toHaveCount( 0 );

		// Store allows cancelling unfinished plans.
		setOption( 'wsp_allow_installment_cancellation', 'on' );
		await page.goto( seed.view_urls[ 0 ] );
		await expect( page.locator( 'a.wps_sfw_cancel_subscription' ) ).toHaveCount( 1 );
		setOption( 'wsp_allow_installment_cancellation', '' );

		// Three paid renewals: paid in full, cancel available again.
		const renewals = [ paidOrder(), paidOrder(), paidOrder() ];
		wp( [ 'eval', `wps_sfw_update_meta_data( ${ id }, 'wps_wsp_renewal_order_data', array( ${ renewals.join( ', ' ) } ) );` ] );
		await page.goto( seed.view_urls[ 0 ] );
		await expect( page.locator( '.wps-wsp-installment-progress' ) ).toContainText( 'Paid in full' );
		await expect( page.locator( 'a.wps_sfw_cancel_subscription' ) ).toHaveCount( 1 );
	} );

	test( 'admin list shows installments paid', async ( { page, context, baseURL } ) => {
		const id = seed.subscription_ids[ 0 ];
		wp( [ 'eval', `wps_sfw_update_meta_data( ${ id }, 'wps_wsp_renewal_order_data', array() );` ] );
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( `/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=subscriptions-for-woocommerce-subscriptions-table&s=${ id }` );
		await expect( page.locator( 'th#installments' ) ).toBeVisible();
		await expect( page.locator( 'td.column-installments' ).first() ).toHaveText( '1 / 4' );
	} );
} );
