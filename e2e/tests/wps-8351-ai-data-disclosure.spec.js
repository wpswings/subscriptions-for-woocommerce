// @ts-check
/**
 * WPS-8351 – AI Health data disclosure + product-name toggle.
 *
 * Seeds one active subscription with a recognisable product name and checks
 * the disclosure, the preview and the actual prompt payload. The prompt is
 * captured through `wps_ai_before_health_prompt` and every HTTP request is
 * short-circuited, so nothing is sent to an AI provider.
 */
const { test, expect } = require( '@playwright/test' );
const { wp, wpFixture, getOption, setOption, loginAsUser } = require( './helpers/wp-cli' );

const OPTIONS  = [ 'wps_ai_share_product_names', 'wps_sfw_onboarding_data_skipped', 'wps_sfw_multistep_done' ];
const SETTINGS = '/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=wps-subscriptions-ai-settings';

/** @type {Record<string, any>} */
const saved = {};
/** @type {any} */
let seed;
let productName = '';

/**
 * The user message that would be sent to the AI provider (no HTTP request is made).
 *
 * @return {string}
 */
function capturedPrompt() {
	return wp( [ 'eval', `
		$captured = '';
		add_filter( 'pre_http_request', function () { return new WP_Error( 'blocked', 'blocked in test' ); }, 1 );
		add_filter( 'wps_ai_before_health_prompt', function ( $messages ) use ( &$captured ) { $captured = $messages[1]['content']; return $messages; } );
		$w = new WPS_AI_Health_Widget();
		$m = new ReflectionMethod( $w, 'generate_ai_summary' ); $m->setAccessible( true );
		$c = new ReflectionMethod( $w, 'get_subscription_counts' ); $c->setAccessible( true );
		$m->invoke( $w, $c->invoke( $w ) );
		echo $captured;
	` ] );
}

test.describe.configure( { mode: 'serial' } );

test.describe( 'WPS-8351 AI data disclosure', () => {
	test.beforeAll( () => {
		for ( const name of OPTIONS ) {
			saved[ name ] = getOption( name );
		}
		setOption( 'wps_sfw_onboarding_data_skipped', Math.floor( Date.now() / 1000 ) );
		setOption( 'wps_sfw_multistep_done', 'yes' );
		setOption( 'wps_ai_share_product_names', null );

		seed = wpFixture( 'wps-8345-seed.php', [ 'seed', '1' ] );
		productName = wp( [ 'eval', `echo get_the_title( ${ seed.product_id } );` ] );
		wp( [ 'eval', `wps_sfw_update_meta_data( ${ seed.subscription_ids[ 0 ] }, 'product_name', get_the_title( ${ seed.product_id } ) );` ] );
	} );

	test.afterAll( () => {
		if ( seed ) {
			wpFixture( 'wps-8345-seed.php', [ 'cleanup', JSON.stringify( seed ) ] );
		}
		for ( const name of OPTIONS ) {
			setOption( name, saved[ name ] );
		}
	} );

	test.beforeEach( async ( { context, baseURL } ) => {
		await loginAsUser( context, seed.admin_id, baseURL );
	} );

	test( 'settings explain what is shared, with product names on by default', async ( { page } ) => {
		await page.goto( SETTINGS );
		const section = page.locator( '#wps-ai-data-disclosure' );
		await expect( section ).toContainText( 'Data shared with your AI provider' );
		await expect( section.locator( '.wps-ai-disclosure__list li' ) ).toHaveCount( 4 );
		await expect( section ).toContainText( 'Never sent: customer names, email addresses' );
		await expect( page.locator( '#wps_ai_share_product_names' ) ).toBeChecked();

		await section.locator( '.wps-ai-disclosure__preview summary' ).click();
		await expect( section.locator( '.wps-ai-disclosure__json' ) ).toContainText( productName );
		await expect( section.locator( '.wps-ai-disclosure__json' ) ).toContainText( '"active_mrr"' );

		expect( capturedPrompt() ).toContain( productName );
	} );

	test( 'turning product names off removes them from the preview and the prompt', async ( { page } ) => {
		wp( [ 'eval', `set_transient( WPS_AI_Health_Widget::TRANSIENT_KEY, array( 'summary' => 'cached' ), DAY_IN_SECONDS );` ] );

		await page.goto( SETTINGS );
		await page.locator( '#wps-ai-data-disclosure .wps-sfw-toggle' ).click();
		await page.locator( '#wps_ai_save_settings' ).click();
		await page.waitForLoadState( 'domcontentloaded' );

		expect( getOption( 'wps_ai_share_product_names' ) ).toBe( '0' );
		expect( wp( [ 'eval', `echo wp_json_encode( get_transient( WPS_AI_Health_Widget::TRANSIENT_KEY ) );` ] ) ).toBe( 'false' );

		await expect( page.locator( '#wps_ai_share_product_names' ) ).not.toBeChecked();
		const json = page.locator( '#wps-ai-data-disclosure .wps-ai-disclosure__json' );
		await expect( json ).not.toContainText( productName );
		await expect( json ).toContainText( '"Plan 1"' );

		const prompt = capturedPrompt();
		expect( prompt ).not.toContain( productName );
		expect( prompt ).toContain( 'Plan 1' );
	} );

	test( 'turning product names back on restores them', async ( { page } ) => {
		await page.goto( SETTINGS );
		await page.locator( '#wps-ai-data-disclosure .wps-sfw-toggle' ).click();
		await page.locator( '#wps_ai_save_settings' ).click();
		await page.waitForLoadState( 'domcontentloaded' );

		expect( getOption( 'wps_ai_share_product_names' ) ).toBe( '1' );
		expect( capturedPrompt() ).toContain( productName );
	} );

	test( 'the AI Insights widget links to the disclosure', () => {
		const html = wp( [ 'eval', `
			$state = array( 'enabled' => true, 'ready' => true, 'error' => false, 'message' => '', 'counts' => array(), 'result' => array( 'summary' => '', 'trend' => 'stable', 'groups' => array() ), 'settings_url' => '' );
			ob_start(); include SUBSCRIPTIONS_FOR_WOOCOMMERCE_DIR_PATH . 'admin/partials/wps-ai-health-widget.php'; echo ob_get_clean();
		` ] );
		expect( html ).toContain( 'wps-ai-health-disclosure-link' );
		expect( html ).toContain( 'sfw_tab=wps-subscriptions-ai-settings#wps-ai-data-disclosure' );
	} );
} );
