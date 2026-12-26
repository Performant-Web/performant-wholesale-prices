import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';

// F5's example: regular 100, sale 85, Wholesale role price 80, break 72 from 12.
test.describe( 'Price check', () => {
	let productId = '';

	// The role, the option and the product are deleted, so later specs see the site as it was.
	test.afterAll( () => {
		wpCli( 'role delete wholesale' );
		wpCli( 'option delete perfwhole_roles' );
		if ( productId ) {
			wpCli( `post delete ${ productId } --force` );
		}
		expect( wpCli( 'role list --field=role' ), 'the role is gone' ).not.toContain( 'wholesale' );
		expect( wpCli( 'option get perfwhole_roles' ), 'the option is gone' ).not.toContain( 'wholesale' );
	} );

	test( 'an administrator sees result 72 and its steps', async ( { admin, page } ) => {
		wpCli( 'role create wholesale Wholesale' );
		wpCli( 'option update perfwhole_roles \'["wholesale"]\' --format=json' );
		const id = wpCli(
			'post create --post_type=product --post_status=publish --post_title="Price check spec" --porcelain'
		).trim();
		productId = id;
		wpCli( `post meta update ${ id } _regular_price 100` );
		wpCli( `post meta update ${ id } _sale_price 85` );
		wpCli( `post meta update ${ id } _price 85` );

		wpCli(
			`eval 'use Performant\\WholesalePrices\\Prices\\Store; Store::save_prices( ${ id }, array( "wholesale" => "80" ) ); Store::save_breaks( ${ id }, array( "wholesale" => array( array( "qty" => 12, "price" => "72" ) ) ) );'`
		);

		await admin.visitAdminPage( 'admin.php', `page=perfwhole-price-check&product=${ id }&role=wholesale&quantity=12` );
		await expect( page.getByRole( 'heading', { name: 'Wholesale price check' } ) ).toBeVisible();
		await expect( page.getByRole( 'heading', { name: 'Steps' } ) ).toBeVisible();
		await expect( page.getByRole( 'row', { name: /^Result/ } ).first() ).toContainText( '72.00' );
		await expect( page.getByText( 'Applied: a quantity break for wholesale' ) ).toBeVisible();
		await expect( page.getByText( 'Applied: the store price is' ) ).toBeVisible();
	} );
} );
