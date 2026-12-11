// @ts-check
/**
 * WPS-8345 – Cancellation survey.
 *
 * Seeds its own admin, customer, product and subscriptions through WP-CLI
 * (see helpers/wp-cli.js) and restores every option it touches afterwards.
 */
const { test, expect } = require( '@playwright/test' );
const { wp, wpFixture, getOption, setOption, loginAsUser } = require( './helpers/wp-cli' );

const OPTIONS = [
	'wps_sfw_cancel_subscription_for_customer',
	'wps_sfw_frontend_subscription_layout',
	'wps_sfw_cancel_survey_enable',
	'wps_sfw_cancel_survey_title',
	'wps_sfw_cancel_survey_reasons',
	'wps_sfw_cancel_survey_show_other',
	'wps_sfw_cancel_survey_require_reason',
	'wps_sfw_onboarding_data_skipped',
	'wps_sfw_multistep_done',
];

const SETTINGS_URL = '/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=subscriptions-for-woocommerce-general';
const REPORT_URL   = '/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=wps-sfw-cancellation-reasons';

/** @type {Record<string, any>} */
const saved = {};
/** @type {any} */
let seed;

function meta( id, key ) {
	return wp( [ 'eval', `echo wps_sfw_get_meta_data( ${ Number( id ) }, ${ JSON.stringify( key ) }, true );` ] );
}

function notes( id ) {
	return wp( [ 'eval', `foreach ( wc_get_order_notes( array( 'order_id' => ${ Number( id ) } ) ) as $n ) { echo $n->content, "\\n"; }` ] );
}

function baseOptions() {
	setOption( 'wps_sfw_cancel_subscription_for_customer', 'on' );
	setOption( 'wps_sfw_frontend_subscription_layout', 'default' );
	setOption( 'wps_sfw_cancel_survey_enable', 'on' );
	setOption( 'wps_sfw_cancel_survey_title', 'Why are you leaving?' );
	setOption( 'wps_sfw_cancel_survey_reasons', null );
	setOption( 'wps_sfw_cancel_survey_show_other', null );
	setOption( 'wps_sfw_cancel_survey_require_reason', null );
}

test.describe.configure( { mode: 'serial' } );

test.describe( 'WPS-8345 cancellation survey', () => {
	test.beforeAll( () => {
		for ( const name of OPTIONS ) {
			saved[ name ] = getOption( name );
		}
		// Keep the onboarding popup from covering the settings page, and skip the
		// first-run setup wizard that replaces the settings tabs on a fresh install.
		setOption( 'wps_sfw_onboarding_data_skipped', Math.floor( Date.now() / 1000 ) );
		setOption( 'wps_sfw_multistep_done', 'yes' );
		seed = wpFixture( 'wps-8345-seed.php', [ 'seed', '9' ] );
	} );

	test.afterAll( () => {
		for ( const name of OPTIONS ) {
			setOption( name, saved[ name ] );
		}
		if ( seed ) {
			wpFixture( 'wps-8345-seed.php', [ 'cleanup', JSON.stringify( seed ) ] );
		}
	} );

	test.beforeEach( () => {
		baseOptions();
	} );

	test.describe( 'admin settings', () => {
		test.beforeEach( async ( { context, baseURL } ) => {
			await loginAsUser( context, seed.admin_id, baseURL );
		} );

		test( 'survey settings sit under customer cancellation and hide when it is off', async ( { page } ) => {
			await page.goto( SETTINGS_URL );

			const cancelRow = page.locator( '.wps-sfw-setting-field', { has: page.locator( '#wps_sfw_cancel_subscription_for_customer' ) } );
			const surveyRow = page.locator( '.wps-sfw-setting-field', { has: page.locator( '#wps_sfw_cancel_survey_enable' ) } );
			const titleRow  = page.locator( '.wps-sfw-setting-field', { has: page.locator( '#wps_sfw_cancel_survey_title' ) } );

			await expect( surveyRow ).toBeVisible();
			await expect( titleRow ).toBeVisible();
			await expect( page.locator( '#wps_sfw_cancel_survey_reasons .wps-sfw-reason-list__items .wps-sfw-reason-list__input' ) ).toHaveCount( 6 );
			await expect( page.locator( '#wps_sfw_cancel_survey_show_other' ) ).toBeChecked();
			await expect( page.locator( '#wps_sfw_cancel_survey_require_reason' ) ).not.toBeChecked();

			// The survey toggle comes directly after the cancel toggle.
			const nextRowHasSurvey = await cancelRow.evaluate( ( el ) => !! el.nextElementSibling?.querySelector( '#wps_sfw_cancel_survey_enable' ) );
			expect( nextRowHasSurvey ).toBe( true );

			await cancelRow.locator( '.wps-sfw-toggle' ).click();
			await expect( surveyRow ).toBeHidden();
			await expect( titleRow ).toBeHidden();
		} );

		test( 'reasons can be added, edited, removed and reordered', async ( { page } ) => {
			await page.goto( SETTINGS_URL );
			const box  = page.locator( '#wps_sfw_cancel_survey_reasons' );
			const list = box.locator( '.wps-sfw-reason-list__items' );

			// Remove all but the first two defaults, then edit and add.
			while ( ( await list.locator( '.wps-sfw-reason-list__item' ).count() ) > 2 ) {
				await list.locator( '.wps-sfw-reason-list__remove' ).last().click();
			}
			await list.locator( '.wps-sfw-reason-list__input' ).nth( 0 ).fill( 'Price' );
			await list.locator( '.wps-sfw-reason-list__input' ).nth( 1 ).fill( 'Too many boxes' );
			await box.locator( '.wps-sfw-reason-list__add' ).click();
			await list.locator( '.wps-sfw-reason-list__input' ).nth( 2 ).fill( 'Moving abroad' );

			// Move "Moving abroad" to the top.
			await list.locator( '.wps-sfw-reason-list__up' ).nth( 2 ).click();
			await list.locator( '.wps-sfw-reason-list__up' ).nth( 1 ).click();

			await page.locator( 'button[name="wps_sfw_save_general_settings"]' ).click();
			await page.waitForLoadState( 'domcontentloaded' );

			expect( getOption( 'wps_sfw_cancel_survey_reasons' ) ).toEqual( [ 'Moving abroad', 'Price', 'Too many boxes' ] );
			await expect( page.locator( '#wps_sfw_cancel_survey_reasons .wps-sfw-reason-list__items .wps-sfw-reason-list__input' ) ).toHaveCount( 3 );
			await expect( page.locator( '#wps_sfw_cancel_survey_reasons .wps-sfw-reason-list__items .wps-sfw-reason-list__input' ).first() ).toHaveValue( 'Moving abroad' );
		} );
	} );

	test.describe( 'customer survey', () => {
		test.beforeEach( async ( { context, baseURL } ) => {
			await loginAsUser( context, seed.customer_id, baseURL );
		} );

		test( 'Keep my subscription closes the popup and changes nothing', async ( { page } ) => {
			const id = seed.subscription_ids[ 0 ];
			await page.goto( seed.view_urls[ 0 ] );
			await page.locator( 'a.wps_sfw_cancel_subscription' ).click();

			const popup = page.locator( '#wps-sfw-cancel-survey' );
			await expect( popup ).toBeVisible();
			await expect( popup.locator( '#wps-sfw-cancel-survey-title' ) ).toHaveText( 'Why are you leaving?' );
			await expect( popup.locator( 'input[name="wps_sfw_cancel_reason"]' ) ).toHaveCount( 7 ); // 6 defaults + Other.

			await popup.locator( '.wps-sfw-cancel-survey__keep' ).click();
			await expect( popup ).toBeHidden();
			expect( meta( id, 'wps_subscription_status' ) ).toBe( 'active' );
			expect( meta( id, 'wps_sfw_cancel_reason' ) ).toBe( '' );
		} );

		test( 'picking a reason cancels and saves the answer with an order note', async ( { page } ) => {
			const id = seed.subscription_ids[ 1 ];
			await page.goto( seed.view_urls[ 1 ] );
			await page.locator( 'a.wps_sfw_cancel_subscription' ).click();

			const popup = page.locator( '#wps-sfw-cancel-survey' );
			await popup.getByLabel( 'It is too expensive' ).check();
			await expect( popup.locator( '.wps-sfw-cancel-survey__comment' ) ).toBeHidden();
			await popup.locator( '.wps-sfw-cancel-survey__submit' ).click();

			await expect( page.getByText( 'Subscription Cancelled Successfully' ) ).toBeVisible();
			expect( meta( id, 'wps_subscription_status' ) ).toBe( 'cancelled' );
			expect( meta( id, 'wps_subscription_cancelled_by' ) ).toBe( 'by_user' );
			expect( meta( id, 'wps_sfw_cancel_reason' ) ).toBe( 'it-is-too-expensive' );
			expect( meta( id, 'wps_sfw_cancel_reason_label' ) ).toBe( 'It is too expensive' );
			expect( Number( meta( id, 'wps_sfw_cancel_reason_date' ) ) ).toBeGreaterThan( 0 );
			expect( notes( id ) ).toContain( 'Cancellation reason: It is too expensive' );
		} );

		test( '"Other" shows a comment box and saves the comment', async ( { page } ) => {
			const id = seed.subscription_ids[ 2 ];
			await page.goto( seed.view_urls[ 2 ] );
			await page.locator( 'a.wps_sfw_cancel_subscription' ).click();

			const popup = page.locator( '#wps-sfw-cancel-survey' );
			await popup.getByLabel( 'Other', { exact: true } ).check();
			await expect( popup.locator( '.wps-sfw-cancel-survey__comment' ) ).toBeVisible();
			await popup.locator( '.wps-sfw-cancel-survey__comment' ).fill( 'Switching to a local farm box' );
			await popup.locator( '.wps-sfw-cancel-survey__submit' ).click();

			await expect( page.getByText( 'Subscription Cancelled Successfully' ) ).toBeVisible();
			expect( meta( id, 'wps_sfw_cancel_reason' ) ).toBe( 'other' );
			expect( meta( id, 'wps_sfw_cancel_reason_comment' ) ).toBe( 'Switching to a local farm box' );
			expect( notes( id ) ).toContain( 'Switching to a local farm box' );
		} );

		test( 'cancelling without picking a reason still works when not required', async ( { page } ) => {
			const id = seed.subscription_ids[ 3 ];
			await page.goto( seed.view_urls[ 3 ] );
			await page.locator( 'a.wps_sfw_cancel_subscription' ).click();
			await page.locator( '.wps-sfw-cancel-survey__submit' ).click();

			await expect( page.getByText( 'Subscription Cancelled Successfully' ) ).toBeVisible();
			expect( meta( id, 'wps_subscription_status' ) ).toBe( 'cancelled' );
			expect( meta( id, 'wps_sfw_cancel_reason' ) ).toBe( '' );
		} );

		test( 'required reason keeps the cancel button disabled until one is picked', async ( { page } ) => {
			setOption( 'wps_sfw_cancel_survey_require_reason', 'on' );
			setOption( 'wps_sfw_cancel_survey_show_other', '' );
			const id = seed.subscription_ids[ 4 ];

			await page.goto( seed.view_urls[ 4 ] );
			await page.locator( 'a.wps_sfw_cancel_subscription' ).click();

			const popup  = page.locator( '#wps-sfw-cancel-survey' );
			const submit = popup.locator( '.wps-sfw-cancel-survey__submit' );
			await expect( popup.getByLabel( 'Other', { exact: true } ) ).toHaveCount( 0 );
			await expect( submit ).toBeDisabled();

			await popup.getByLabel( 'I no longer need it' ).check();
			await expect( submit ).toBeEnabled();
			await submit.click();

			await expect( page.getByText( 'Subscription Cancelled Successfully' ) ).toBeVisible();
			expect( meta( id, 'wps_sfw_cancel_reason' ) ).toBe( 'i-no-longer-need-it' );
		} );

		test( 'Aurora layout opens the survey too', async ( { page } ) => {
			setOption( 'wps_sfw_frontend_subscription_layout', 'aurora' );
			const id = seed.subscription_ids[ 5 ];

			await page.goto( seed.view_urls[ 5 ] );
			await page.locator( 'a.wps-sfw-aurora-action-card__button', { hasText: 'Cancel' } ).click();

			const popup = page.locator( '#wps-sfw-cancel-survey' );
			await expect( popup ).toBeVisible();
			await popup.getByLabel( 'I found a better alternative' ).check();
			await popup.locator( '.wps-sfw-cancel-survey__submit' ).click();

			expect( meta( id, 'wps_subscription_status' ) ).toBe( 'cancelled' );
			expect( meta( id, 'wps_sfw_cancel_reason' ) ).toBe( 'i-found-a-better-alternative' );
		} );

		test( 'shortcode dashboard opens the survey too', async ( { page } ) => {
			const id = seed.subscription_ids[ 6 ];

			const url = new URL( seed.page_url );
			url.searchParams.set( 'wps-show-subscription', String( id ) );
			await page.goto( url.toString() );
			await page.locator( 'a.wps_sfw_cancel_subscription' ).click();

			const popup = page.locator( '#wps-sfw-cancel-survey' );
			await expect( popup ).toBeVisible();
			await popup.getByLabel( 'I am not using it enough' ).check();
			await popup.locator( '.wps-sfw-cancel-survey__submit' ).click();
			await page.waitForLoadState( 'domcontentloaded' );

			expect( meta( id, 'wps_subscription_status' ) ).toBe( 'cancelled' );
			expect( meta( id, 'wps_sfw_cancel_reason' ) ).toBe( 'i-am-not-using-it-enough' );
		} );

		test( 'with the survey off, Cancel works directly with no popup', async ( { page } ) => {
			setOption( 'wps_sfw_cancel_survey_enable', '' );
			const id = seed.subscription_ids[ 7 ];

			await page.goto( seed.view_urls[ 7 ] );
			await expect( page.locator( '#wps-sfw-cancel-survey' ) ).toHaveCount( 0 );
			await page.locator( 'a.wps_sfw_cancel_subscription' ).click();

			await expect( page.getByText( 'Subscription Cancelled Successfully' ) ).toBeVisible();
			expect( meta( id, 'wps_subscription_status' ) ).toBe( 'cancelled' );
		} );
	} );

	test.describe( 'without JavaScript', () => {
		test.use( { javaScriptEnabled: false } );

		test( 'the plain Cancel link still cancels', async ( { context, page, baseURL } ) => {
			await loginAsUser( context, seed.customer_id, baseURL );
			const id = seed.subscription_ids[ 8 ];

			await page.goto( seed.view_urls[ 8 ] );
			await expect( page.locator( '#wps-sfw-cancel-survey' ) ).toBeHidden();
			await page.locator( 'a.wps_sfw_cancel_subscription' ).click();

			await expect( page.getByText( 'Subscription Cancelled Successfully' ) ).toBeVisible();
			expect( meta( id, 'wps_subscription_status' ) ).toBe( 'cancelled' );
			expect( meta( id, 'wps_sfw_cancel_reason' ) ).toBe( '' );
		} );
	} );

	test.describe( 'admin display and report', () => {
		test.beforeEach( async ( { context, baseURL } ) => {
			await loginAsUser( context, seed.admin_id, baseURL );
		} );

		test( 'reason shows on the subscription edit screen', async ( { page } ) => {
			await page.goto( seed.edit_urls[ 1 ] );
			const box = page.locator( '#wps-sfw-cancel-reason' );
			await expect( box ).toContainText( 'It is too expensive' );

			await page.goto( seed.edit_urls[ 2 ] );
			await expect( page.locator( '#wps-sfw-cancel-reason' ) ).toContainText( 'Switching to a local farm box' );
		} );

		test( 'reason shows in the subscriptions list', async ( { page } ) => {
			await page.goto( '/wp-admin/admin.php?page=subscriptions_for_woocommerce_menu&sfw_tab=subscriptions-for-woocommerce-subscriptions-table' );
			await expect( page.locator( 'th#cancel_reason' ) ).toBeVisible();
			await expect( page.locator( 'td.column-cancel_reason', { hasText: 'It is too expensive' } ).first() ).toBeVisible();
		} );

		test( 'report counts reasons with share and respects the date range', async ( { page } ) => {
			await page.goto( REPORT_URL );
			const table = page.locator( '.wps-sfw-cancel-reasons-report__table' );

			const expensive = table.locator( 'tr[data-reason="it-is-too-expensive"]' );
			await expect( expensive.locator( '.wps-sfw-cancel-reasons-report__count' ) ).toHaveText( /^[1-9]\d*$/ );
			await expect( expensive.locator( '.wps-sfw-cancel-reasons-report__share' ) ).toHaveText( /%$/ );
			await expect( table.locator( 'tr[data-reason="other"]' ) ).toBeVisible();

			// A range in the past has no answers.
			await page.locator( '#wps_sfw_from' ).fill( '2020-01-01' );
			await page.locator( '#wps_sfw_to' ).fill( '2020-01-31' );
			await page.locator( '.wps-sfw-cancel-reasons-report__filter button[type="submit"]' ).click();
			await expect( page.locator( '.wps-sfw-cancel-reasons-report__empty' ) ).toBeVisible();
		} );
	} );
} );
