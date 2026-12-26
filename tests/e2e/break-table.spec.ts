import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { submitLoginForm } from './utils/login';

// F4: a dealer's "Buy more, pay less" table follows the chosen variation without a reload; a visitor sees none.
test.describe( 'Break table on a variable product', () => {
	let createdProductId: number | null = null;
	let createdUserId: number | null = null;

	test.afterAll( async ( { requestUtils } ) => {
		if ( createdProductId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/products/${ createdProductId }`, params: { force: true } } );
		}
		if ( createdUserId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/users/${ createdUserId }`, params: { force: true, reassign: 1 } } );
		}
	} );

	test( 'swaps with the variation for a dealer, absent for a visitor', async ( { admin, page, requestUtils, browser } ) => {
		await requestUtils.activatePlugin( 'performant-wholesale-prices-for-woocommerce' );
		await admin.visitAdminPage( 'admin.php', 'page=perfwhole-settings' );
		if ( ! ( await page.getByLabel( 'Dealer', { exact: true } ).count() ) ) {
			await page.getByRole( 'button', { name: 'Add a Dealer role' } ).click();
		}
		await requestUtils.rest( { method: 'PUT', path: '/wc-admin/options', data: { woocommerce_coming_soon: 'no' } } );

		const info = test.info();
		const stamp = `${ info.testId }-${ info.repeatEachIndex }`;
		const breaks = ( qty: number, price: string ) => ( { value: { perfwhole_dealer: [ { qty, price } ] } } );
		const parent: any = await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/products',
			data: {
				name: `Break spec shirt ${ stamp }`,
				type: 'variable',
				status: 'publish',
				attributes: [ { name: 'Size', visible: true, variation: true, options: [ 'Small', 'Large' ] } ],
			},
		} );
		createdProductId = parent.id;
		const prices: Record< string, string > = { Small: '72', Large: '55' };
		for ( const size of Object.keys( prices ) ) {
			await requestUtils.rest( {
				method: 'POST',
				path: `/wc/v3/products/${ parent.id }/variations`,
				data: {
					regular_price: '100',
					attributes: [ { name: 'Size', option: size } ],
					meta_data: [ { key: '_perfwhole_breaks', ...breaks( size === 'Small' ? 12 : 24, prices[ size ] ) } ],
				},
			} );
		}

		const login = `dealer${ stamp }`.replace( /[^a-z0-9]/gi, '' );
		const user: any = await requestUtils.createUser( { username: login, email: `${ login }@example.com`, password: 'Dealer-pass-1', roles: [ 'perfwhole_dealer' ] } );
		createdUserId = user.id;

		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const shopper = await context.newPage();
		await submitLoginForm( shopper, login, 'Dealer-pass-1' );
		await shopper.goto( parent.permalink );
		await shopper.getByLabel( 'Size' ).selectOption( 'Small' );
		await expect( shopper.locator( '.perfwhole-breaks' ) ).toContainText( 'From 12' );
		await expect( shopper.locator( '.perfwhole-breaks' ) ).toContainText( '72' );
		await shopper.getByLabel( 'Size' ).selectOption( 'Large' );
		await expect( shopper.locator( '.perfwhole-breaks' ) ).toContainText( 'From 24' );
		await expect( shopper.locator( '.perfwhole-breaks' ) ).not.toContainText( 'From 12' );
		await context.close();

		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const guest = await visitor.newPage();
		await guest.goto( parent.permalink );
		await guest.getByLabel( 'Size' ).selectOption( 'Small' );
		await expect( guest.locator( '.perfwhole-breaks' ) ).toHaveCount( 0 );
		await visitor.close();
	} );
} );
