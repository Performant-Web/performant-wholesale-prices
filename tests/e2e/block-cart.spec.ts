import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { submitLoginForm } from './utils/login';

// F6: a dealer's line is priced by its own quantity in the Cart and Checkout blocks (12 → 72, 11 → 80).
test.describe( 'Cart and Checkout blocks: quantity breaks', () => {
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

	test( 'unit price follows the quantity without a reload, and checkout shows it', async ( { admin, page, requestUtils, browser } ) => {
		await requestUtils.activatePlugin( 'performant-wholesale-prices-for-woocommerce' );
		await admin.visitAdminPage( 'admin.php', 'page=perfwhole-settings' );
		if ( ! ( await page.getByLabel( 'Dealer', { exact: true } ).count() ) ) {
			await page.getByRole( 'button', { name: 'Add a Dealer role' } ).click();
		}

		// A fresh store is in "coming soon" mode, which hides the shop from shoppers.
		await requestUtils.rest( { method: 'PUT', path: '/wc-admin/options', data: { woocommerce_coming_soon: 'no' } } );

		const name = `Cart spec product ${ test.info().testId }-${ test.info().repeatEachIndex }`;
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
		await submitLoginForm( shopper, login, 'Dealer-pass-1' );
		await shopper.goto( `/?add-to-cart=${ productId }&quantity=12` );
		await shopper.goto( '/cart/' );
		const unit = shopper.locator( '.wc-block-components-product-price' ).first();
		await expect( unit ).toContainText( '72' );

		const quantity = shopper.getByRole( 'spinbutton', { name: /Quantity/ } );
		await quantity.fill( '11' );
		await quantity.blur();
		await expect( unit ).toContainText( '80' );

		await shopper.goto( '/checkout/' );
		await expect( shopper.locator( '.wc-block-components-order-summary' ) ).toContainText( '80' );
		await context.close();
	} );
} );
