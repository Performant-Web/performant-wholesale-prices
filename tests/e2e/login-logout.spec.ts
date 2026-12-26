import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { submitLoginForm } from './utils/login';

// F6 criteria 3 and 4: the cart is re-priced when a visitor logs in as a dealer, and again when the dealer logs out.
test.describe( 'Cart block: re-pricing on login and logout', () => {
	let createdProductId: string | null = null;
	let createdUserId: number | null = null;

	test.afterAll( async ( { requestUtils } ) => {
		if ( createdProductId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/products/${ createdProductId }`, params: { force: true } } );
		}
		if ( createdUserId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/users/${ createdUserId }`, params: { force: true, reassign: 1 } } );
		}
	} );

	test( 'a visitor is re-priced as a dealer on login, and as a visitor on logout', async ( { admin, page, requestUtils, browser } ) => {
		await requestUtils.activatePlugin( 'performant-wholesale-prices-for-woocommerce' );
		await admin.visitAdminPage( 'admin.php', 'page=perfwhole-settings' );
		if ( ! ( await page.getByLabel( 'Dealer', { exact: true } ).count() ) ) {
			await page.getByRole( 'button', { name: 'Add a Dealer role' } ).click();
		}
		await requestUtils.rest( { method: 'PUT', path: '/wc-admin/options', data: { woocommerce_coming_soon: 'no' } } );

		const name = `Login spec product ${ test.info().testId }-${ test.info().repeatEachIndex }`;
		await admin.visitAdminPage( 'post-new.php', 'post_type=product' );
		await page.getByLabel( 'Product name' ).fill( name );
		await page.getByLabel( 'Regular price' ).fill( '100' );
		await page.getByLabel( /^Dealer price/ ).fill( '80' );
		await page.getByText( 'Quantity breaks for Dealer' ).click();
		await page.getByLabel( 'From quantity, row 1' ).first().fill( '12' );
		await page.getByLabel( 'Price, row 1' ).first().fill( '72' );
		await page.getByRole( 'button', { name: 'Publish', exact: true } ).click();
		await expect( page.getByText( 'Product published.' ) ).toBeVisible();
		const productId = new URL( page.url() ).searchParams.get( 'post' );
		createdProductId = productId;

		const login = `dealer${ test.info().testId }x${ test.info().repeatEachIndex }`;
		const user = await requestUtils.createUser( { username: login, email: `${ login }@example.com`, password: 'Dealer-pass-1', roles: [ 'perfwhole_dealer' ] } );
		createdUserId = user.id;

		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const shopper = await context.newPage();
		const unit = shopper.locator( '.wc-block-components-product-price' ).first();

		await shopper.goto( `/?add-to-cart=${ productId }&quantity=12` );
		await shopper.goto( '/cart/' );
		await expect( unit ).toContainText( '100' );

		await submitLoginForm( shopper, login, 'Dealer-pass-1' );
		await shopper.goto( '/cart/' );
		await expect( unit ).toContainText( '72' );

		await shopper.goto( '/my-account/' );
		await shopper.getByRole( 'link', { name: 'Log out' } ).first().click();
		// WordPress asks "Do you really want to log out?" when the link has no nonce; confirm if so.
		const confirm = shopper.getByRole( 'link', { name: 'log out' } );
		if ( await confirm.count() ) {
			await confirm.click();
		}
		await shopper.goto( '/cart/' );
		await expect( shopper.locator( '.wp-block-woocommerce-cart' ) ).not.toContainText( /\b(72|80)\b/ );
		await context.close();
	} );
} );
