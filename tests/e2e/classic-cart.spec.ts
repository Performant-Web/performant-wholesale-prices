import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { submitLoginForm } from './utils/login';
import { wpCli } from './utils/debug-log';

// F6, L4: a dealer buying 12 through the classic (shortcode) cart and checkout is charged 72 a unit everywhere.
test.describe( 'Classic cart and checkout: quantity breaks', () => {
	const ids: { product?: string; user?: string; cartPage?: string; checkoutPage?: string; order?: string } = {};
	let previousCartPage = '';
	let previousCheckoutPage = '';
	let previousGateway = '';

	test.afterAll( async () => {
		wpCli( `option update woocommerce_cart_page_id ${ previousCartPage }` );
		wpCli( `option update woocommerce_checkout_page_id ${ previousCheckoutPage }` );
		if ( previousGateway ) {
			wpCli( `option update woocommerce_cod_settings '${ previousGateway }' --format=json` );
		} else {
			wpCli( 'option delete woocommerce_cod_settings' );
		}
		if ( ids.order ) {
			wpCli( `eval 'wc_get_order( ${ ids.order } )->delete( true );'` );
		}
		for ( const id of [ ids.cartPage, ids.checkoutPage, ids.product ] ) {
			if ( id ) {
				wpCli( `post delete ${ id } --force` );
			}
		}
		if ( ids.user ) {
			wpCli( `user delete ${ ids.user } --yes` );
		}
	} );

	test( 'a dealer pays 72 a unit in the cart, mini-cart, checkout and order', async ( { admin, page, requestUtils, browser } ) => {
		await requestUtils.activatePlugin( 'performant-wholesale-prices-for-woocommerce' );
		await admin.visitAdminPage( 'admin.php', 'page=perfwhole-settings' );
		if ( ! ( await page.getByLabel( 'Dealer', { exact: true } ).count() ) ) {
			await page.getByRole( 'button', { name: 'Add a Dealer role' } ).click();
		}
		await requestUtils.rest( { method: 'PUT', path: '/wc-admin/options', data: { woocommerce_coming_soon: 'no' } } );

		const tag = `${ test.info().testId }-${ test.info().repeatEachIndex }`;
		ids.product = wpCli( `post create --post_type=product --post_status=publish --post_title="Classic cart product ${ tag }" --porcelain` ).trim();
		wpCli(
			`eval '$p = new WC_Product_Simple( ${ ids.product } ); $p->set_regular_price( "100" ); $p->set_virtual( true ); $p->set_stock_status( "instock" ); $p->save(); ` +
				`Performant\\WholesalePrices\\Prices\\Store::save_prices( ${ ids.product }, array( "perfwhole_dealer" => "80" ) ); ` +
				`Performant\\WholesalePrices\\Prices\\Store::save_breaks( ${ ids.product }, array( "perfwhole_dealer" => array( array( "qty" => 12, "price" => "72" ) ) ) );'`
		);

		const login = `classic${ test.info().testId }x${ test.info().repeatEachIndex }`;
		const user = await requestUtils.createUser( { username: login, email: `${ login }@example.com`, password: 'Dealer-pass-1', roles: [ 'perfwhole_dealer' ] } );
		ids.user = String( user.id );
		const billing: Record< string, string > = {
			first_name: 'Dee',
			last_name: 'Aler',
			address_1: '1 Test Street',
			city: 'London',
			postcode: 'SW1A 1AA',
			country: 'GB',
			email: `${ login }@example.com`,
			phone: '0123456789',
		};
		for ( const [ key, value ] of Object.entries( billing ) ) {
			wpCli( `user meta update ${ ids.user } billing_${ key } '${ value }'` );
		}

		ids.cartPage = wpCli( `post create --post_type=page --post_status=publish --post_title="Classic cart ${ tag }" --post_content='[woocommerce_cart]' --porcelain` ).trim();
		ids.checkoutPage = wpCli( `post create --post_type=page --post_status=publish --post_title="Classic checkout ${ tag }" --post_content='[woocommerce_checkout]' --porcelain` ).trim();
		previousCartPage = wpCli( 'option get woocommerce_cart_page_id' ).trim();
		previousCheckoutPage = wpCli( 'option get woocommerce_checkout_page_id' ).trim();
		previousGateway = wpCli( `eval 'echo wp_json_encode( get_option( "woocommerce_cod_settings", array() ) );'` ).trim().replace( /^\[\]$/, '' );
		wpCli( `option update woocommerce_cart_page_id ${ ids.cartPage }` );
		wpCli( `option update woocommerce_checkout_page_id ${ ids.checkoutPage }` );
		wpCli( `eval '$s = get_option( "woocommerce_cod_settings", array() ); $s["enabled"] = "yes"; update_option( "woocommerce_cod_settings", $s );'` );

		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const shopper = await context.newPage();
		await submitLoginForm( shopper, login, 'Dealer-pass-1' );

		await shopper.goto( `/?p=${ ids.product }` );
		await shopper.locator( 'input.qty' ).fill( '12' );
		await shopper.getByRole( 'button', { name: 'Add to cart' } ).click();

		await shopper.goto( `/?page_id=${ ids.cartPage }` );
		const row = shopper.locator( '.woocommerce-cart-form .cart_item' );
		await expect( row.locator( '.product-price' ) ).toContainText( '72.00' );
		await expect( row.locator( '.product-subtotal' ) ).toContainText( '864.00' );

		const response = await context.request.get( '/?wc-ajax=get_refreshed_fragments' );
		const fragments = JSON.stringify( await response.json() );
		expect( fragments ).toContain( '72.00' );
		expect( fragments ).not.toContain( '80.00' );
		expect( fragments ).not.toContain( '100.00' );

		await shopper.goto( `/?page_id=${ ids.checkoutPage }` );
		await expect( shopper.locator( '.woocommerce-checkout-review-order-table .cart_item .product-total' ) ).toContainText( '864.00' );
		await shopper.locator( '#payment_method_cod' ).check();
		await shopper.locator( '#place_order' ).click();
		await shopper.waitForURL( /order-received/ );

		// The order-received page is the Order Confirmation block template under a block theme, the classic table otherwise: find the line by its row.
		const orderLine = shopper.getByRole( 'row' ).filter( { hasText: `Classic cart product ${ tag }` } ).filter( { hasText: '× 12' } );
		await expect( orderLine ).toContainText( '864.00' );
		const received = new URL( shopper.url() );
		ids.order = received.pathname.match( /order-received\/(\d+)/ )?.[ 1 ] ?? received.searchParams.get( 'order-received' ) ?? undefined;
		expect( ids.order ).toBeTruthy();

		const subtotal = wpCli( `eval '$o = wc_get_order( ${ ids.order } ); foreach ( $o->get_items() as $i ) { echo $i->get_subtotal(); }'` ).trim();
		expect( parseFloat( subtotal ) ).toBe( 864 );
		await context.close();
	} );
} );
