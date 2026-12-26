import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { submitLoginForm } from './utils/login';
import { wpCli } from './utils/debug-log';

// F6 criteria 1 and 5: an order placed through the Checkout block holds the quantity-break price
// (12 x 72 = 864), and a later price change does not rewrite it.
test.describe( 'Checkout block: the order holds the price charged', () => {
	let createdProductId: string | null = null;
	let createdUserId: number | null = null;
	let codSettings = '';

	test.afterAll( async ( { requestUtils } ) => {
		if ( codSettings ) {
			wpCli( `option update woocommerce_cod_settings '${ codSettings }' --format=json` );
		} else {
			wpCli( 'option delete woocommerce_cod_settings' );
		}
		if ( createdProductId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/products/${ createdProductId }`, params: { force: true } } );
		}
		if ( createdUserId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/users/${ createdUserId }`, params: { force: true, reassign: 1 } } );
		}
	} );

	test( 'a dealer orders 12 and the order line is 864, whatever the price becomes later', async ( { admin, page, requestUtils, browser } ) => {
		await requestUtils.activatePlugin( 'performant-wholesale-prices-for-woocommerce' );
		await admin.visitAdminPage( 'admin.php', 'page=perfwhole-settings' );
		if ( ! ( await page.getByLabel( 'Dealer', { exact: true } ).count() ) ) {
			await page.getByRole( 'button', { name: 'Add a Dealer role' } ).click();
		}
		await requestUtils.rest( { method: 'PUT', path: '/wc-admin/options', data: { woocommerce_coming_soon: 'no' } } );

		codSettings = wpCli( 'option get woocommerce_cod_settings --format=json' ).trim();
		const cod = codSettings ? { ...JSON.parse( codSettings ), enabled: 'yes' } : { enabled: 'yes' };
		wpCli( `option update woocommerce_cod_settings '${ JSON.stringify( cod ) }' --format=json` );

		const name = `Checkout spec product ${ test.info().testId }-${ test.info().repeatEachIndex }`;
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
		await shopper.goto( '/checkout/' );

		await shopper.getByLabel( 'Email address' ).fill( `${ login }@example.com` );
		await shopper.getByLabel( 'First name' ).first().fill( 'Dana' );
		await shopper.getByLabel( 'Last name' ).first().fill( 'Dealer' );
		await shopper.getByLabel( 'Address', { exact: true } ).first().fill( '1 Main Street' );
		await shopper.getByLabel( 'City' ).first().fill( 'Springfield' );
		await shopper.getByLabel( 'ZIP Code' ).first().fill( '90210' );
		const state = shopper.getByLabel( 'State' ).first();
		if ( await state.count() ) {
			await state.selectOption( { label: 'California' } ).catch( async () => {
				await state.fill( 'California' );
			} );
		}
		await shopper.getByLabel( 'Cash on delivery' ).check();
		await shopper.getByRole( 'button', { name: 'Place Order' } ).click();

		// Placing an order takes a while; if it does not go through, name what the block complains about.
		await shopper.waitForURL( /order-received/, { timeout: 30000 } ).catch( async () => {
			const notes = await shopper.locator( '.wc-block-components-validation-error, .wc-block-components-notice-banner, .is-error' ).allInnerTexts();
			const invalid = await shopper.locator( '[aria-invalid="true"]' ).evaluateAll( ( els ) => els.map( ( e ) => e.getAttribute( 'id' ) ) );
			throw new Error( `Order not placed. Notices: ${ notes.join( ' | ' ) }. Invalid fields: ${ invalid.join( ', ' ) }. Page: ${ ( await shopper.locator( '.wp-block-woocommerce-checkout' ).innerText() ).replace( /\s+/g, ' ' ).slice( 0, 1500 ) }` );
		} );
		await expect( shopper.locator( '.woocommerce-order-details, .wc-block-order-confirmation-totals, .wp-block-woocommerce-order-confirmation-totals' ).first() ).toContainText( '864' );

		const subtotal = () =>
			wpCli(
				`eval '$o = wc_get_orders( array( "customer" => ${ user.id }, "limit" => 1, "orderby" => "ID", "order" => "DESC" ) ); foreach ( $o[0]->get_items() as $i ) { echo (float) $i->get_subtotal(); }'`
			).trim();
		expect( subtotal() ).toBe( '864' );

		wpCli( `post meta update ${ productId } _perfwhole_prices '{"perfwhole_dealer":"60"}' --format=json` );
		expect( subtotal() ).toBe( '864' );
		await context.close();
	} );
} );
