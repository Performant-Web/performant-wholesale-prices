import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';

test.describe( 'Site Health', () => {
	test( 'lists a product whose wholesale price is above the regular price', async ( { admin, page } ) => {
		wpCli( 'role create wholesale Wholesale' );
		wpCli( 'option update perfwhole_roles \'["wholesale"]\' --format=json' );
		const id = wpCli(
			'post create --post_type=product --post_status=publish --post_title="Health spec product" --porcelain'
		).trim();
		wpCli( `post meta update ${ id } _regular_price 100` );
		wpCli( `post meta update ${ id } _price 100` );
		wpCli(
			`eval 'use Performant\\WholesalePrices\\Prices\\Store; Store::save_prices( ${ id }, array( "wholesale" => "150" ) );'`
		);

		await admin.visitAdminPage( 'site-health.php' );
		await expect(
			page.getByText( 'Some products have wholesale prices that do not apply as entered' )
		).toBeVisible( { timeout: 30000 } );
		await page.getByRole( 'button', { name: /Some products have wholesale prices/ } ).click();
		await expect( page.getByRole( 'link', { name: 'Health spec product' } ).first() ).toBeVisible();
	} );
} );
