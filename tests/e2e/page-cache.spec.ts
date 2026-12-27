import { createHash } from 'node:crypto';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { submitLoginForm } from './utils/login';
import { pageCache, pageCacheFiles, wpCli } from './utils/debug-log';

// F13 criterion 2, L1: behind a page cache that keys pages by URL and ignores cookies
// (tests/e2e/fixtures/page-cache.php), a dealer's product page is never stored, so the visitor who
// opens the same URL next gets a freshly built page with the store price.
test.describe( 'Page cache that ignores cookies', () => {
	let createdProductId: number | null = null;
	let createdUserId: number | null = null;

	test.beforeAll( () => {
		pageCache( 'on' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		pageCache( 'off' );
		if ( createdProductId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/products/${ createdProductId }`, params: { force: true } } );
		}
		if ( createdUserId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/users/${ createdUserId }`, params: { force: true, reassign: 1 } } );
		}
	} );

	test( "a dealer's product page never reaches the next visitor", async ( { admin, page, requestUtils, browser } ) => {
		await requestUtils.activatePlugin( 'performant-wholesale-prices-for-woocommerce' );
		await admin.visitAdminPage( 'admin.php', 'page=perfwhole-settings' );
		if ( ! ( await page.getByLabel( 'Dealer', { exact: true } ).count() ) ) {
			await page.getByRole( 'button', { name: 'Add a Dealer role' } ).click();
		}
		await requestUtils.rest( { method: 'PUT', path: '/wc-admin/options', data: { woocommerce_coming_soon: 'no' } } );

		const info = test.info();
		const stamp = `${ info.testId }-${ info.repeatEachIndex }`;
		const product: any = await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/products',
			data: {
				name: `Page cache spec mug ${ stamp }`,
				type: 'simple',
				status: 'publish',
				regular_price: '100',
				meta_data: [ { key: '_perfwhole_prices', value: { perfwhole_dealer: '80' } } ],
			},
		} );
		createdProductId = product.id;
		const login = `dealer${ stamp }`.replace( /[^a-z0-9]/gi, '' );
		const user: any = await requestUtils.createUser( { username: login, email: `${ login }@example.com`, password: 'Dealer-pass-1', roles: [ 'perfwhole_dealer' ] } );
		createdUserId = user.id;

		// The prices exactly as the store formats them, so the check holds whatever the currency settings.
		const storePrice = wpCli( `eval 'echo wc_price( 100 );'` ).trim();
		const dealerPrice = wpCli( `eval 'echo wc_price( 80 );'` ).trim();
		const url = new URL( product.permalink );
		const cacheFile = createHash( 'md5' ).update( url.pathname + url.search ).digest( 'hex' ) + '.html';

		const dealerContext = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const dealer = await dealerContext.newPage();
		await submitLoginForm( dealer, login, 'Dealer-pass-1' );
		pageCache( 'on' ); // Empty the cache: only the dealer's product page and the visitor's load count.
		const dealerResponse = await dealer.goto( product.permalink );
		expect( dealerResponse?.status() ).toBe( 200 );
		expect( await dealerResponse?.text(), "the dealer sees the dealer price (the test isn't vacuous)" ).toContain( dealerPrice );
		expect( dealerResponse?.headers()[ 'cache-control' ] ?? '', 'the dealer page forbids shared caches' ).toMatch( /\b(private|no-store)\b/ );
		expect( pageCacheFiles(), "the cache holds no copy of the dealer's page" ).not.toContain( cacheFile );
		await dealerContext.close();

		const visitorContext = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const visitor = await visitorContext.newPage();
		const visitorResponse = await visitor.goto( product.permalink );
		expect( visitorResponse?.status() ).toBe( 200 );
		expect( visitorResponse?.headers()[ 'x-test-cache' ], "the visitor's page is built, not served from the dealer's copy" ).toBe( 'miss' );
		const html = ( await visitorResponse?.text() ) ?? '';
		expect( html, 'the visitor sees the store price' ).toContain( storePrice );
		expect( html, 'the visitor never sees the dealer price' ).not.toContain( dealerPrice );
		// A visitor's page may be shared, so the fixture stores it: proof the cache was really in front of the site.
		expect( pageCacheFiles() ).toContain( cacheFile );
		await visitorContext.close();
	} );
} );
