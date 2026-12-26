import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { submitLoginForm } from './utils/login';

// F7: with the switch off, a dealer's coupon is refused in the Cart block and the total is unchanged.
test.describe( 'Coupons for dealer roles', () => {
	test( 'a dealer applying a coupon is refused when the switch is off', async ( { admin, page, requestUtils, browser } ) => {
		await requestUtils.activatePlugin( 'performant-wholesale-prices-for-woocommerce' ).catch( () => {} );
		await admin.visitAdminPage( 'admin.php', 'page=perfwhole-settings' );
		if ( ! ( await page.getByLabel( 'Dealer', { exact: true } ).count() ) ) {
			await page.getByRole( 'button', { name: 'Add a Dealer role' } ).click();
		}
		await page.getByLabel( 'Allow coupons for dealer roles' ).uncheck();
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		await requestUtils.rest( { method: 'PUT', path: '/wc-admin/options', data: { woocommerce_coming_soon: 'no' } } );

		const code = `ten${ Date.now() }`;
		await requestUtils.rest( { method: 'POST', path: '/wc/v3/coupons', data: { code, discount_type: 'percent', amount: '10' } } );

		const name = `Coupon spec product ${ Date.now() }`;
		await admin.visitAdminPage( 'post-new.php', 'post_type=product' );
		await page.getByLabel( 'Product name' ).fill( name );
		await page.getByLabel( 'Regular price' ).fill( '100' );
		await page.getByLabel( /^Dealer price/ ).fill( '80' );
		await page.getByRole( 'button', { name: 'Publish', exact: true } ).click();
		await expect( page.getByText( 'Product published.' ) ).toBeVisible();
		const productId = new URL( page.url() ).searchParams.get( 'post' );

		const login = `dealer${ Date.now() }`;
		await requestUtils.createUser( { username: login, email: `${ login }@example.com`, password: 'Dealer-pass-1', roles: [ 'perfwhole_dealer' ] } );

		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const shopper = await context.newPage();
		await submitLoginForm( shopper, login, 'Dealer-pass-1' );
		await shopper.goto( `/?add-to-cart=${ productId }` );
		await shopper.goto( '/cart/' );
		const total = shopper.locator( '.wc-block-components-totals-footer-item .wc-block-components-totals-item__value' );
		const before = await total.textContent();
		await shopper.getByRole( 'button', { name: /Add coupons/ } ).click();
		await shopper.getByLabel( 'Enter code' ).fill( code );
		await shopper.getByRole( 'button', { name: 'Apply', exact: true } ).click();
		await expect( shopper.getByText( 'Coupons are not available for your account' ) ).toBeVisible();
		await expect( total ).toHaveText( before ?? '' );
		await context.close();
	} );
} );
