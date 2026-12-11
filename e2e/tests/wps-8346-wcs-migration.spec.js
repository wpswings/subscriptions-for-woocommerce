// @ts-check
/**
 * WPS-8346 – WooCommerce Subscriptions importer / one-click migration.
 *
 * Seeds WooCommerce Subscriptions-style data straight into the database
 * (fixtures/wps-8346-seed.php), runs the migration from the admin screen and
 * checks the imported data. Cleans up and restores options afterwards.
 */
const { test, expect } = require( '@playwright/test' );
const { wp, wpFixture, getOption, setOption, loginAsUser } = require( './helpers/wp-cli' );

const OPTIONS = [ 'wps_sfw_onboarding_data_skipped', 'wps_sfw_multistep_done' ];
const TAB_URL = '/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=wps-sfw-wcs-migration';

/** @type {Record<string, any>} */
const saved = {};
/** @type {any} */
let seed;

function evalJson( php ) {
	return JSON.parse( wp( [ 'eval', php ] ) );
}

function migratedId( sourceId ) {
	return evalJson( `$m = WPS_SFW_WCS_Migrator::get_migrated_map(); echo wp_json_encode( isset( $m[ ${ Number( sourceId ) } ] ) ? $m[ ${ Number( sourceId ) } ] : null );` );
}

function subMeta( id, keys ) {
	return evalJson( `$out = array(); foreach ( ${ JSON.stringify( keys ).replace( /^\[/, 'array(' ).replace( /\]$/, ')' ) } as $k ) { $out[ $k ] = wps_sfw_get_meta_data( ${ Number( id ) }, $k, true ); } echo wp_json_encode( $out );` );
}

function localTs( gmt ) {
	return evalJson( `echo wp_json_encode( WPS_SFW_WCS_Migrator::to_local_timestamp( ${ JSON.stringify( gmt ) } ) );` );
}

test.describe.configure( { mode: 'serial' } );

test.describe( 'WPS-8346 WooCommerce Subscriptions migration', () => {
	test.beforeAll( () => {
		for ( const name of OPTIONS ) {
			saved[ name ] = getOption( name );
		}
		setOption( 'wps_sfw_onboarding_data_skipped', Math.floor( Date.now() / 1000 ) );
		setOption( 'wps_sfw_multistep_done', 'yes' );
		seed = wpFixture( 'wps-8346-seed.php', [ 'seed' ] );
	} );

	test.afterAll( () => {
		if ( seed ) {
			wpFixture( 'wps-8346-seed.php', [ 'cleanup', JSON.stringify( seed ) ] );
		}
		for ( const name of OPTIONS ) {
			setOption( name, saved[ name ] );
		}
	} );

	test.beforeEach( async ( { context, baseURL } ) => {
		await loginAsUser( context, seed.admin_id, baseURL );
	} );

	test( 'migration screen shows what will be imported', async ( { page } ) => {
		await page.goto( TAB_URL );

		const counts = page.locator( '.wps-sfw-wcs-migration__counts' );
		await expect( counts.locator( 'tr[data-status="wc-active"] td' ).nth( 1 ) ).toHaveText( '4' );
		await expect( counts.locator( 'tr[data-status="wc-switched"]' ) ).toContainText( 'not imported' );
		await expect( page.locator( '.wps-sfw-wcs-migration__pending' ) ).toHaveText( '8' );
		await expect( page.locator( '.wps-sfw-wcs-migration__migrated' ) ).toHaveText( '0' );
		await expect( page.locator( '.wps-sfw-wcs-migration__products' ) ).toHaveText( '2' );
		await expect( page.locator( '.wps-sfw-wcs-migration__wcs-active' ) ).toHaveCount( 0 );
		await expect( page.locator( '#wps-sfw-wcs-convert-products' ) ).toBeChecked();
	} );

	test( 'one click imports subscriptions and converts products', async ( { page } ) => {
		await page.goto( TAB_URL );
		await page.locator( '#wps-sfw-wcs-migrate' ).click();

		const status = page.locator( '.wps-sfw-wcs-migration__status' );
		await expect( status ).toHaveText( 'Migration finished: 6 subscriptions imported, 2 products converted, 2 need attention.', { timeout: 60_000 } );
		await expect( page.locator( `.wps-sfw-wcs-migration__failed li[data-source-id="${ seed.sources.multi }"]` ) ).toContainText( 'more than one product' );
		await expect( page.locator( `.wps-sfw-wcs-migration__failed li[data-source-id="${ seed.sources.missing }"]` ) ).toContainText( 'no longer exists' );

		await page.reload();
		await expect( page.locator( '.wps-sfw-wcs-migration__migrated' ) ).toHaveText( '6' );
		await expect( page.locator( '.wps-sfw-wcs-migration__products' ) ).toHaveText( '0' );
	} );

	test( 'active subscription keeps its schedule, product, totals, parent and payment data', () => {
		const id = migratedId( seed.sources.active );
		expect( id ).toBeTruthy();

		const meta = subMeta( id, [
			'wps_subscription_status', 'wps_next_payment_date', 'wps_sfw_subscription_number', 'wps_sfw_subscription_interval',
			'product_id', 'product_qty', 'line_total', 'wps_parent_order', 'wps_customer_id', 'wps_sfw_new_sub',
			'_stripe_customer_id', '_stripe_source_id', 'wps_sfw_wcs_source_id',
		] );
		expect( meta.wps_subscription_status ).toBe( 'active' );
		expect( Number( meta.wps_next_payment_date ) ).toBe( localTs( seed.next_gmt ) );
		expect( String( meta.wps_sfw_subscription_number ) ).toBe( '1' );
		expect( meta.wps_sfw_subscription_interval ).toBe( 'month' );
		expect( Number( meta.product_id ) ).toBe( seed.simple_id );
		expect( String( meta.product_qty ) ).toBe( '2' );
		expect( Number( meta.line_total ) ).toBe( 30 );
		expect( Number( meta.wps_parent_order ) ).toBe( seed.parent_order_id );
		expect( Number( meta.wps_customer_id ) ).toBe( seed.customer_id );
		expect( meta.wps_sfw_new_sub ).toBe( 'yes' );
		expect( meta._stripe_customer_id ).toBe( 'cus_test8346' );
		expect( meta._stripe_source_id ).toBe( 'pm_test8346' );
		expect( Number( meta.wps_sfw_wcs_source_id ) ).toBe( seed.sources.active );

		const order = evalJson( `$o = wc_get_order( ${ Number( id ) } ); echo wp_json_encode( array( 'class' => get_class( $o ), 'total' => $o->get_total(), 'items' => count( $o->get_items() ), 'pm' => $o->get_payment_method(), 'first' => $o->get_billing_first_name(), 'customer' => $o->get_customer_id(), 'notes' => wp_list_pluck( wc_get_order_notes( array( 'order_id' => ${ Number( id ) } ) ), 'content' ) ) );` );
		expect( order.class ).toBe( 'WPS_Subscription' );
		expect( Number( order.total ) ).toBe( 30 );
		expect( order.items ).toBe( 1 );
		expect( order.pm ).toBe( 'bacs' );
		expect( order.first ).toBe( 'Wcs' );
		expect( order.customer ).toBe( seed.customer_id );
		expect( order.notes.join( ' ' ) ).toContain( `Imported from WooCommerce Subscriptions #${ seed.sources.active }` );
	} );

	test( 'statuses map correctly and switched subscriptions are skipped', () => {
		expect( subMeta( migratedId( seed.sources.on_hold ), [ 'wps_subscription_status' ] ).wps_subscription_status ).toBe( 'on-hold' );
		expect( subMeta( migratedId( seed.sources.cancelled ), [ 'wps_subscription_status' ] ).wps_subscription_status ).toBe( 'cancelled' );
		expect( subMeta( migratedId( seed.sources.expired ), [ 'wps_subscription_status' ] ).wps_subscription_status ).toBe( 'expired' );

		const pendingCancel = subMeta( migratedId( seed.sources.pending_cancel ), [ 'wps_subscription_status', 'wps_susbcription_end', 'wps_next_payment_date' ] );
		expect( pendingCancel.wps_subscription_status ).toBe( 'active' );
		expect( Number( pendingCancel.wps_susbcription_end ) ).toBe( localTs( seed.end_gmt ) );
		expect( Number( pendingCancel.wps_next_payment_date ) ).toBe( 0 );

		const noParent = subMeta( migratedId( seed.sources.no_parent ), [ 'wps_parent_order', 'product_id', 'wps_sfw_subscription_number', 'wps_sfw_subscription_interval' ] );
		expect( noParent.wps_parent_order ).toBe( 'manual' );
		expect( Number( noParent.product_id ) ).toBe( seed.variation_ids[ 0 ] );
		expect( String( noParent.wps_sfw_subscription_number ) ).toBe( '2' );
		expect( noParent.wps_sfw_subscription_interval ).toBe( 'week' );

		expect( migratedId( seed.sources.switched ) ).toBeNull();
		expect( migratedId( seed.sources.multi ) ).toBeNull();
		expect( migratedId( seed.sources.missing ) ).toBeNull();
	} );

	test( 'products are converted into WPS subscription products', () => {
		const simple = evalJson( `$id = ${ Number( seed.simple_id ) }; echo wp_json_encode( array( 'type' => wc_get_product( $id )->get_type(), 'sub' => get_post_meta( $id, '_wps_sfw_product', true ), 'number' => get_post_meta( $id, 'wps_sfw_subscription_number', true ), 'interval' => get_post_meta( $id, 'wps_sfw_subscription_interval', true ), 'expiry' => get_post_meta( $id, 'wps_sfw_subscription_expiry_number', true ), 'expiry_interval' => get_post_meta( $id, 'wps_sfw_subscription_expiry_interval', true ), 'trial' => get_post_meta( $id, 'wps_sfw_subscription_free_trial_number', true ), 'trial_interval' => get_post_meta( $id, 'wps_sfw_subscription_free_trial_interval', true ), 'fee' => get_post_meta( $id, 'wps_sfw_subscription_initial_signup_price', true ), 'backup' => get_post_meta( $id, '_wps_sfw_wcs_original_type', true ) ) );` );
		expect( simple ).toEqual( { type: 'simple', sub: 'yes', number: '1', interval: 'month', expiry: '12', expiry_interval: 'month', trial: '7', trial_interval: 'day', fee: '5', backup: 'subscription' } );

		const variable = evalJson( `$id = ${ Number( seed.variable_id ) }; $v = ${ Number( seed.variation_ids[ 1 ] ) }; echo wp_json_encode( array( 'type' => wc_get_product( $id )->get_type(), 'flag' => get_post_meta( $id, 'wps_sfw_variable_product', true ), 'v_flag' => get_post_meta( $v, 'wps_sfw_variable_product', true ), 'v_interval' => get_post_meta( $v, 'wps_sfw_subscription_interval', true ), 'backup' => get_post_meta( $id, '_wps_sfw_wcs_original_type', true ) ) );` );
		expect( variable ).toEqual( { type: 'variable', flag: 'yes', v_flag: 'yes', v_interval: 'year', backup: 'variable-subscription' } );
	} );

	test( 'running again imports nothing twice', async ( { page } ) => {
		await page.goto( TAB_URL );
		await page.locator( '#wps-sfw-wcs-migrate' ).click();
		await expect( page.locator( '.wps-sfw-wcs-migration__status' ) ).toHaveText( 'Migration finished: 0 subscriptions imported, 0 products converted, 2 need attention.', { timeout: 60_000 } );
		await expect( page.locator( '.wps-sfw-wcs-migration__migrated' ) ).toHaveText( '6' );
	} );

	test( 'imported subscriptions appear in the admin list and on My Account', async ( { page, context, baseURL } ) => {
		const id = migratedId( seed.sources.active );

		await page.goto( `/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=subscriptions-for-woocommerce-subscriptions-table&s=${ id }` );
		await expect( page.locator( 'tbody .column-subscription_id', { hasText: String( id ) } ).first() ).toBeVisible();

		await context.clearCookies();
		await loginAsUser( context, seed.customer_id, baseURL );
		const viewUrl = evalJson( `echo wp_json_encode( wc_get_endpoint_url( 'show-subscription', ${ Number( id ) }, wc_get_page_permalink( 'myaccount' ) ) );` );
		await page.goto( viewUrl );
		await expect( page.locator( 'body' ) ).not.toContainText( 'not allowed to view this subscription' );
		await expect( page.getByText( 'Active', { exact: false } ).first() ).toBeVisible();
	} );

	test( 'WP-CLI command imports new subscriptions', () => {
		const added = wpFixture( 'wps-8346-seed.php', [ 'add-one', JSON.stringify( seed ) ] );
		seed.source_ids.push( added.source_id );

		const out = wp( [ 'wps-sfw', 'migrate-wcs', '--skip-products' ] );
		expect( out ).toContain( 'Imported 1 subscriptions' );
		expect( migratedId( added.source_id ) ).toBeTruthy();
	} );
} );
