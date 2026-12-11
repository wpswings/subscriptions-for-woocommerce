/**
 * WP-CLI helpers for e2e tests that need to seed data or read it back.
 *
 * WP_CLI  – command used to run WP-CLI against the test site (default: `wp`).
 * WP_ROOT – WordPress path passed as --path when set (as in the CI workflow).
 */
const { execFileSync } = require( 'child_process' );
const path             = require( 'path' );

/**
 * Run a WP-CLI command and return trimmed stdout.
 *
 * @param {string[]} args WP-CLI arguments.
 * @return {string}
 */
function wp( args ) {
	const bin  = process.env.WP_CLI || 'wp';
	const root = process.env.WP_ROOT ? [ `--path=${ process.env.WP_ROOT }` ] : [];
	return execFileSync( bin, [ ...root, ...args ], { encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'pipe' ] } ).trim();
}

/**
 * Run a PHP fixture file from tests/fixtures and parse its JSON output.
 *
 * @param {string}   file Fixture file name.
 * @param {string[]} args Extra arguments passed to the file.
 * @return {any}
 */
function wpFixture( file, args = [] ) {
	const out  = wp( [ 'eval-file', path.join( __dirname, '..', 'fixtures', file ), ...args ] );
	const json = out.slice( out.indexOf( '{' ) );
	return JSON.parse( json );
}

/**
 * Read an option, returning null when it does not exist.
 *
 * @param {string} name Option name.
 * @return {any}
 */
function getOption( name ) {
	const out = wp( [ 'eval', `echo wp_json_encode( get_option( ${ JSON.stringify( name ) }, null ) );` ] );
	return JSON.parse( out );
}

/**
 * Set an option, or delete it when value is null.
 *
 * @param {string} name  Option name.
 * @param {any}    value Value.
 */
function setOption( name, value ) {
	if ( null === value ) {
		wp( [ 'eval', `delete_option( ${ JSON.stringify( name ) } );` ] );
		return;
	}
	wp( [ 'eval', `update_option( ${ JSON.stringify( name ) }, json_decode( ${ JSON.stringify( JSON.stringify( value ) ) }, true ) );` ] );
}

/**
 * Log a browser context in as a user by setting WordPress auth cookies.
 *
 * @param {import('@playwright/test').BrowserContext} context Browser context.
 * @param {number} userId User ID.
 * @param {string} baseURL Site URL.
 */
async function loginAsUser( context, userId, baseURL ) {
	const out     = wp( [ 'eval', `$e = time() + HOUR_IN_SECONDS; echo wp_json_encode( array( AUTH_COOKIE => wp_generate_auth_cookie( ${ Number( userId ) }, $e, 'auth' ), LOGGED_IN_COOKIE => wp_generate_auth_cookie( ${ Number( userId ) }, $e, 'logged_in' ) ) );` ] );
	const cookies = JSON.parse( out );
	await context.addCookies(
		Object.entries( cookies ).map( ( [ name, value ] ) => ( { name, value, url: baseURL } ) )
	);
}

module.exports = { wp, wpFixture, getOption, setOption, loginAsUser };
