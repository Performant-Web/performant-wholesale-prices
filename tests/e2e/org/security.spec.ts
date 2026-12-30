import { request as playwrightRequest } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { securityProbe, wpCli } from '../utils/debug-log';
import { submitLoginForm } from '../utils/login';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. An empty plugin has none. The
// PR that adds one (a REST route, an admin-ajax or admin-post action) lists it here and adds its
// refusals: anonymous, a subscriber with their own valid nonce, and the administrator with a missing
// or wrong one. tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a user's
// own nonce for an action (`nonce_for`).
const REST: string[] = [];
const AJAX: string[] = [];
// The probe lists admin-post only. Hooks WooCommerce owns are not ours to list: the product and variation
// save hooks (woocommerce_process_product_meta, woocommerce_save_product_variation) are refused by
// ProductFieldsTest and VariationFieldsTest in PHPUnit. The Settings save (options.php, the perfwhole
// option group) is refused by SettingsSaveTest. Each of those tests is the refusal this spec would need.
const ADMIN_POST: string[] = [
	'admin_post_perfwhole_add_dealer_role', // Settings: the Add a Dealer role button (#19).
	'admin_post_perfwhole_export', // Wholesale import and export: the CSV download (#168).
	'admin_post_perfwhole_import', // The same screen: check, confirm and cancel an import (#168). Refused in TransferScreenTest.
];
const ADD_DEALER = 'perfwhole_add_dealer_role';
const DEALER_ROLE = 'perfwhole_dealer';

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

test.describe( 'Org pain suite: our entry points', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
	} );

	test.afterAll( () => {
		securityProbe( 'off' );
		wpCli( `role delete ${ DEALER_ROLE }` );
		wpCli( 'option delete perfwhole_roles' );
	} );

	test( 'are the ones this spec checks', async ( { page } ) => {
		const response = await page.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe' );
		expect( response.status(), 'the security probe answers' ).toBe( 200 );
		const found = ( await response.json() ) as Probe;
		expect( found.rest, 'REST routes of ours (add them to this spec)' ).toEqual( REST );
		expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
	} );

	test( 'the Add a Dealer role button refuses anonymous users, a subscriber with a valid nonce and a missing or wrong nonce', async ( { page, requestUtils, baseURL, browser }, testInfo ) => {
		const roleExists = () => wpCli( 'role list --field=role' ).split( /\s+/ ).includes( DEALER_ROLE );
		const post = ( request: typeof page.request, form: Record< string, string > ) =>
			request.post( '/wp-admin/admin-post.php', { form: { action: ADD_DEALER, ...form }, maxRedirects: 0 } );
		const nonceFor = async ( request: typeof page.request ) =>
			( ( await ( await request.get( `/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=${ ADD_DEALER }` ) ).json() ) as Probe ).nonce;

		wpCli( `role delete ${ DEALER_ROLE }` );
		wpCli( 'option delete perfwhole_roles' );
		const adminNonce = await nonceFor( page.request );

		const visitor = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		expect( ( await post( visitor, { _wpnonce: adminNonce } ) ).status(), 'anonymous: refused' ).toBeGreaterThanOrEqual( 400 );
		await visitor.dispose();

		const login = `security-subscriber-${ testInfo.repeatEachIndex }`;
		const user = ( await requestUtils.createUser( { username: login, email: `${ login }@example.com`, password: 'Subscriber-pass-1', roles: [ 'subscriber' ] } ) ) as { id: number };
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		try {
			await submitLoginForm( await context.newPage(), login, 'Subscriber-pass-1' );
			const own = await nonceFor( context.request );
			expect( own, 'the subscriber has a nonce of their own' ).not.toBe( '' );
			expect( ( await post( context.request, { _wpnonce: own } ) ).status(), 'subscriber, valid nonce: refused' ).toBe( 403 );
		} finally {
			await context.close();
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/users/${ user.id }`, params: { force: true, reassign: 1 } } );
		}

		expect( ( await post( page.request, {} ) ).status(), 'administrator, no nonce: refused' ).toBe( 403 );
		expect( ( await post( page.request, { _wpnonce: 'wrong' } ) ).status(), 'administrator, wrong nonce: refused' ).toBe( 403 );
		expect( roleExists(), 'none of the refused requests added the role' ).toBe( false );

		expect( ( await post( page.request, { _wpnonce: adminNonce } ) ).status(), 'administrator, valid nonce: redirects to the settings' ).toBe( 302 );
		expect( roleExists(), 'the valid request added it' ).toBe( true );
	} );
} );
