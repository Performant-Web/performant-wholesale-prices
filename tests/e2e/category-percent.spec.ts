import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';
import { submitLoginForm } from './utils/login';

// F5: the owner sets Wholesale 10% on a category; a Wholesale customer then sees 10% off the store price.
test.describe( 'Category percent', () => {
	const ids: { product?: string; user?: string; term?: string } = {};

	test.afterAll( () => {
		wpCli( 'role delete perfwhole_dealer' );
		wpCli( 'option delete perfwhole_roles' );
		if ( ids.product ) {
			wpCli( `post delete ${ ids.product } --force` );
		}
		if ( ids.user ) {
			wpCli( `user delete ${ ids.user } --yes` );
		}
		if ( ids.term ) {
			wpCli( `term delete product_cat ${ ids.term }` );
		}
	} );

	test( 'the owner sets 10% and a dealer sees the price 10% lower', async ( { admin, page, requestUtils, browser } ) => {
		await requestUtils.activatePlugin( 'performant-wholesale-prices-for-woocommerce' ).catch( () => {} );
		await requestUtils.rest( { method: 'PUT', path: '/wc-admin/options', data: { woocommerce_coming_soon: 'no' } } );
		wpCli( 'role delete perfwhole_dealer' );
		wpCli( 'option delete perfwhole_roles' );
		await admin.visitAdminPage( 'admin.php', 'page=perfwhole-settings' );
		await page.getByRole( 'button', { name: 'Add a Dealer role' } ).click();
		await expect( page.getByText( 'The Dealer role was added and ticked.' ) ).toBeVisible();

		const tag = `${ test.info().testId }-${ test.info().repeatEachIndex }`;
		ids.term = wpCli( `term create product_cat "Percent cat ${ tag }" --porcelain` ).trim();
		ids.product = wpCli( `post create --post_type=product --post_status=publish --post_title="Percent product ${ tag }" --porcelain` ).trim();
		wpCli( `post term set ${ ids.product } product_cat ${ ids.term } --by=id` );
		wpCli( `eval '$p = new WC_Product_Simple( ${ ids.product } ); $p->set_regular_price( "100" ); $p->set_stock_status( "instock" ); $p->save();'` );

		await admin.visitAdminPage( 'term.php', `taxonomy=product_cat&tag_ID=${ ids.term }&post_type=product` );
		await page.getByLabel( 'Dealer', { exact: true } ).fill( '10' );
		await page.getByRole( 'button', { name: 'Update' } ).click();
		await expect( page.getByLabel( 'Dealer', { exact: true } ) ).toHaveValue( '10' );

		const login = `catpct${ test.info().testId }x${ test.info().repeatEachIndex }`;
		const user = await requestUtils.createUser( { username: login, email: `${ login }@example.com`, password: 'Dealer-pass-1', roles: [ 'perfwhole_dealer' ] } );
		ids.user = String( user.id );

		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const dealer = await context.newPage();
		await submitLoginForm( dealer, login, 'Dealer-pass-1' );
		await dealer.goto( `/?post_type=product&p=${ ids.product }` );
		await expect( dealer.getByText( '90.00' ).first() ).toBeVisible();
		await dealer.goto( `/?post_type=product&s=Percent+product+${ tag }` );
		await expect( dealer.getByText( '90.00' ).first() ).toBeVisible();
		await context.close();
	} );
} );
