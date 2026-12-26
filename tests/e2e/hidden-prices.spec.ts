import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// F8, F9: with prices hidden, a visitor sees the line and no button, an add by URL is refused, and logging in
// through the line returns to the product with its price and button.
test.describe( 'Hidden prices', () => {
	// Whatever happens in the test, leave the mode on "everyone" for the specs that follow.
	test.afterEach( async ( { admin, page } ) => {
		await admin.visitAdminPage( 'admin.php', 'page=perfwhole-settings' );
		await page.getByLabel( 'Everyone' ).first().check();
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
	} );

	test( 'visitor sees the line, cannot add, and logs in back to the product', async ( { admin, page, requestUtils, browser } ) => {
		await requestUtils.activatePlugin( 'performant-wholesale-prices-for-woocommerce' );
		await requestUtils.rest( { method: 'PUT', path: '/wc-admin/options', data: { woocommerce_coming_soon: 'no' } } );

		const info = test.info();
		const stamp = `${ info.testId }-${ info.repeatEachIndex }`;
		const product: any = await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name: `Hidden spec mug ${ stamp }`, type: 'simple', status: 'publish', regular_price: '47' },
		} );
		const login = `shopper${ stamp }`.replace( /[^a-z0-9]/gi, '' );
		// A site that outlives a run keeps its users: the name is stable, so clear a leftover first.
		const old: any[] = await requestUtils.rest( { path: '/wp/v2/users', params: { search: login, context: 'edit' } } );
		for ( const user of old.filter( ( u ) => u.username === login ) ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/users/${ user.id }`, params: { force: true, reassign: 1 } } );
		}
		await requestUtils.createUser( { username: login, email: `${ login }@example.com`, password: 'Shopper-pass-1', roles: [ 'customer' ] } );

		await admin.visitAdminPage( 'admin.php', 'page=perfwhole-settings' );
		await page.getByLabel( 'Logged-in customers' ).check();
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();

		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const guest = await context.newPage();
		await guest.goto( '/shop/' );
		await expect( guest.getByText( 'Log in to see prices' ).first() ).toBeVisible();
		await guest.goto( product.permalink );
		await expect( guest.getByText( 'Log in to see prices' ).first() ).toBeVisible();
		await expect( guest.getByRole( 'button', { name: 'Add to cart' } ) ).toHaveCount( 0 );

		await guest.goto( `${ product.permalink }?add-to-cart=${ product.id }` );
		await expect( guest.getByText( 'Log in to buy' ).first() ).toBeVisible();
		await guest.goto( '/cart/' );
		await expect( guest.locator( '.cart_item, .wc-block-cart-items__row' ) ).toHaveCount( 0 );

		await guest.goto( product.permalink );
		await guest.locator( '.perfwhole-price-line a' ).first().click();
		await guest.locator( '#username' ).fill( login );
		await guest.locator( '#password' ).fill( 'Shopper-pass-1' );
		await guest.getByRole( 'button', { name: 'Log in' } ).click();
		await expect( guest ).toHaveURL( product.permalink );
		await expect( guest.getByText( '$47.00' ).first() ).toBeVisible();
		await expect( guest.locator( '.single_add_to_cart_button' ) ).toBeVisible();
		await context.close();
	} );
} );
