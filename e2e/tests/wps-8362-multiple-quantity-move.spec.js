// @ts-check
/**
 * WPS-8362 (Pro → Org) – Multiple quantities of a subscription product.
 * "Multiple subscriptions per cart" stays in Pro.
 *
 * Three setups:
 *   a) Org only        – Pro is deactivated for this block and reactivated after.
 *   b) Org + Pro       – the free plugin owns the setting; Pro's copy is gone, Pro's cart setting stays.
 *   c) new Pro + older Org – Pro's own quantity logic (kept for older free versions) still works.
 * Each setup also runs core regression checks. Seeds its own data and deletes it after.
 */
const { test, expect } = require( '@playwright/test' );
const { wp, wpFixture, getOption, setOption, loginAsUser } = require( './helpers/wp-cli' );

const PRO      = 'woocommerce-subscriptions-pro';
const OPTION   = 'wsp_allow_multiple_quantity_subscription';
const OPTIONS  = [ OPTION, 'wsp_allow_to_add_multiple_subscription_cart', 'wps_sfw_onboarding_data_skipped', 'wps_sfw_multistep_done', 'wps_sfw_frontend_subscription_layout' ];
const GENERAL  = '/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=subscriptions-for-woocommerce-general';
const PRO_TAB  = '/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=woocommerce-subscriptions-pro-others';
const TEASER   = '/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=subscriptions-for-woocommerce-subscriptions-pro-features';

/** @type {Record<string, any>} */
const saved = {};
let proWasActive = false;

const proActive = () => 'yes' === wp( [ 'eval', `echo in_array( '${ PRO }/${ PRO }.php', (array) get_option( 'active_plugins', array() ), true ) ? 'yes' : 'no';` ] );

const seedData = () => {
	const seed = wpFixture( 'wps-8345-seed.php', [ 'seed', '1' ] );
	const second = wpFixture( 'wps-8345-seed.php', [ 'seed', '1' ] );
	for ( const s of [ seed, second ] ) {
		wp( [ 'eval', `$p = wc_get_product( ${ s.product_id } ); $p->set_status( 'publish' ); $p->set_regular_price( '10' ); $p->save();` ] );
	}
	seed.second = second;
	return seed;
};
const cleanup = ( seed ) => {
	if ( seed ) {
		wpFixture( 'wps-8345-seed.php', [ 'cleanup', JSON.stringify( seed.second ) ] );
		wpFixture( 'wps-8345-seed.php', [ 'cleanup', JSON.stringify( seed ) ] );
	}
};

/**
 * Add a product to a fresh cart and read back its quantity from the Store API
 * (the block cart renders late, so the page itself is not read).
 *
 * @param {import('@playwright/test').Page} page Page.
 * @param {number} productId Product.
 * @param {number} qty Quantity asked for.
 * @return {Promise<number>}
 */
const addToCart = async ( page, productId, qty ) => {
	await page.context().clearCookies();
	await page.goto( `/?add-to-cart=${ productId }&quantity=${ qty }` );
	const cart = await ( await page.request.get( '/wp-json/wc/store/v1/cart' ) ).json();
	const item = ( cart.items || [] ).find( ( i ) => i.id === productId );
	lastTotal  = cart.totals ? Number( cart.totals.total_items ) / Math.pow( 10, cart.totals.currency_minor_unit ) : 0;
	return item ? item.quantity : 0;
};
let lastTotal = 0;

/**
 * Whether the product page offers a quantity box.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @param {number} productId Product.
 * @return {Promise<boolean>}
 */
const productHasQtyBox = async ( page, productId ) => {
	await page.goto( wp( [ 'eval', `echo get_permalink( ${ productId } );` ] ) );
	await expect( page.locator( 'form.cart, .wp-block-add-to-cart-form' ).first() ).toBeVisible();
	return page.locator( 'form.cart input.qty:not([type="hidden"])' ).isVisible();
};

const coreRegression = ( getSeed ) => {
	test( 'core: customer sees the subscription in My Account', async ( { page, context, baseURL } ) => {
		const seed = getSeed();
		wp( [ 'eval', `wps_sfw_update_meta_data( ${ seed.subscription_ids[ 0 ] }, 'wps_subscription_status', 'active' );` ] );
		await loginAsUser( context, seed.customer_id, baseURL );
		await page.goto( seed.view_urls[ 0 ] );
		await expect( page.locator( '.woocommerce-MyAccount-content' ) ).toContainText( /active/i );
	} );

	test( 'core: subscription product page shows the recurring price', async ( { page } ) => {
		const seed = getSeed();
		await page.goto( wp( [ 'eval', `echo get_permalink( ${ seed.product_id } );` ] ) );
		await expect( page.locator( '.summary .price, .wp-block-woocommerce-product-price' ).first() ).toContainText( /month/i );
	} );

	test( 'core: normal products are not affected', () => {
		const out = wp( [ 'eval', '$p = new WC_Product_Simple(); $p->set_name( "wps8362 plain" ); $p->set_regular_price( "5" ); $id = $p->save(); echo wc_get_product( $id )->is_sold_individually() ? "single" : "multi"; wp_delete_post( $id, true );' ] );
		expect( out ).toBe( 'multi' );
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
	setOption( 'wsp_allow_to_add_multiple_subscription_cart', '' );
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
		setOption( OPTION, '' );
		seed = seedData();
	} );

	test.afterAll( () => cleanup( seed ) );

	test( 'off by default: one per subscription product, as before', async ( { page } ) => {
		expect( await productHasQtyBox( page, seed.product_id ) ).toBe( false );
		expect( await addToCart( page, seed.product_id, 3 ) ).toBe( 1 );
	} );

	test( 'admin turns on "Allow Multiple Quantities" in General settings', async ( { page, context, baseURL } ) => {
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( GENERAL );
		await expect( page.locator( 'body' ) ).toContainText( 'Allow Multiple Quantities' );
		await page.locator( `#${ OPTION }` ).evaluate( ( el ) => {
			/** @type {HTMLInputElement} */ ( el ).checked = true;
		} );
		await page.locator( '[name="wps_sfw_save_general_settings"]' ).click();
		await page.waitForLoadState( 'domcontentloaded' );
		expect( getOption( OPTION ) ).toBe( 'on' );
	} );

	test( 'customers can buy several of a subscription product', async ( { page } ) => {
		expect( await productHasQtyBox( page, seed.product_id ) ).toBe( true );
		expect( await addToCart( page, seed.product_id, 3 ) ).toBe( 3 );
		expect( lastTotal ).toBe( 30 );
	} );

	test( 'two different subscription products in one cart is still blocked (Pro feature)', async ( { page } ) => {
		await page.context().clearCookies();
		await page.goto( `/?add-to-cart=${ seed.product_id }&quantity=2` );
		await page.goto( `/?add-to-cart=${ seed.second.product_id }` );
		const cart = await ( await page.request.get( '/wp-json/wc/store/v1/cart' ) ).json();
		expect( cart.items.map( ( i ) => [ i.id, i.quantity ] ) ).toEqual( [ [ seed.product_id, 2 ] ] );
	} );

	test( 'the Pro teaser no longer lists multiple quantities; multiple subscriptions per cart stays', async ( { page, context, baseURL } ) => {
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( TEASER );
		await expect( page.locator( 'body' ) ).toContainText( 'Ability to allow the customer to add multiple subscriptions in cart' );
		await expect( page.locator( 'body' ) ).not.toContainText( 'add multiple quantity subscription in cart' );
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
		setOption( OPTION, 'on' );
		seed = seedData();
	} );

	test.afterAll( () => cleanup( seed ) );

	test( 'one setting, in the free plugin; Pro keeps its cart setting', async ( { page, context, baseURL } ) => {
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( GENERAL );
		await expect( page.locator( 'body' ) ).toContainText( 'Allow Multiple Quantities' );
		await page.goto( PRO_TAB );
		await expect( page.locator( '#wsp_allow_to_add_multiple_subscription_cart, [name="wsp_allow_to_add_multiple_subscription_cart"]' ).first() ).toHaveCount( 1 );
		await expect( page.locator( `[name="${ OPTION }"]` ) ).toHaveCount( 0 );
	} );

	test( 'saving Pro settings keeps the quantity setting', async ( { page, context, baseURL } ) => {
		await loginAsUser( context, seed.admin_id, baseURL );
		await page.goto( PRO_TAB );
		await page.locator( '[name="wsp_save_other_settings"]' ).click();
		await page.waitForLoadState( 'domcontentloaded' );
		expect( getOption( OPTION ) ).toBe( 'on' );
	} );

	test( 'quantities follow the setting with Pro active', async ( { page } ) => {
		expect( await addToCart( page, seed.product_id, 3 ) ).toBe( 3 );
		setOption( OPTION, '' );
		expect( await addToCart( page, seed.product_id, 3 ) ).toBe( 1 );
		setOption( OPTION, 'on' );
	} );

	coreRegression( () => seed );
} );

test.describe( 'c) new Pro with an older Org', () => {
	/** @type {any} */
	let seed;

	test.beforeAll( () => {
		test.skip( ! proWasActive, 'Pro is not installed/active on this site' );
		seed = seedData();
	} );

	test.afterAll( () => cleanup( seed ) );

	test( 'Pro\'s own quantity logic (used with older free versions) still works', () => {
		const run = ( value ) => {
			setOption( OPTION, value );
			return wp( [ 'eval', `$pub = new Woocommerce_Subscriptions_Pro_Public( 'woocommerce-subscriptions-pro', WOOCOMMERCE_SUBSCRIPTIONS_PRO_VERSION ); echo $pub->wps_wsp_show_quantity_fields_for_susbcriptions( true, wc_get_product( ${ seed.product_id } ) ) ? 'single' : 'multi';` ] );
		};
		expect( run( 'on' ) ).toBe( 'multi' );
		expect( run( '' ) ).toBe( 'single' );
		expect( wp( [ 'eval', 'echo function_exists( "wps_wsp_enable_multiple_quantity_field" ) ? "kept" : "gone";' ] ) ).toBe( 'kept' );
		setOption( OPTION, 'on' );
	} );
} );
