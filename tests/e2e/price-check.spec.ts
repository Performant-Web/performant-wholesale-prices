import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from './utils/debug-log';

const ROLES_OPTION = 'perfwhole_roles';

// Each test gets its own role, named from its testId, so this spec never deletes a role another spec made.
function roleSlugFor( testId: string ): string {
	return `pc_${ testId }`.toLowerCase().replace( /[^a-z0-9_]/g, '_' );
}

// Single-quotes a value for the shell that wp runs under; the value is JSON here.
function shellQuote( value: string ): string {
	return `'${ value.replace( /'/g, `'\\''` ) }'`;
}

// Read-backs go through testsCli, which throws on a non-zero exit, so a failed read fails the test.
function roleNames(): string[] {
	return JSON.parse( testsCli( 'wp role list --field=role --format=json' ) );
}

function optionCount(): number {
	return Number( testsCli( `wp option list --search=${ ROLES_OPTION } --format=count` ).trim() );
}

// F5's example: regular 100, sale 85, role price 80, break 72 from 12.
test.describe( 'Price check', () => {
	let role = '';
	let productId = '';
	// The option's JSON before this spec ran, or null when it did not exist.
	let savedRoles: string | null = null;

	test.beforeEach( ( {}, testInfo ) => {
		role = roleSlugFor( testInfo.testId );
	} );

	test.beforeAll( () => {
		savedRoles = optionCount() > 0 ? testsCli( `wp option get ${ ROLES_OPTION } --format=json` ).trim() : null;
	} );

	// The role, the option and the product are put back as they were, so later specs see the site as it was.
	test.afterAll( () => {
		if ( role ) {
			wpCli( `role delete ${ role }` );
		}
		if ( savedRoles === null ) {
			wpCli( `option delete ${ ROLES_OPTION }` );
		} else {
			wpCli( `option update ${ ROLES_OPTION } ${ shellQuote( savedRoles ) } --format=json` );
		}
		if ( productId ) {
			wpCli( `post delete ${ productId } --force` );
		}
		if ( role ) {
			expect( roleNames(), 'the role is gone' ).not.toContain( role );
		}
		if ( savedRoles === null ) {
			expect( optionCount(), 'the option is gone' ).toBe( 0 );
		} else {
			expect( JSON.parse( testsCli( `wp option get ${ ROLES_OPTION } --format=json` ) ), 'the option is restored' ).toEqual(
				JSON.parse( savedRoles )
			);
		}
	} );

	test( 'an administrator sees result 72 and its steps', async ( { admin, page } ) => {
		wpCli( `role create ${ role } ${ role }` );
		wpCli( `option update ${ ROLES_OPTION } '["${ role }"]' --format=json` );
		const id = wpCli(
			'post create --post_type=product --post_status=publish --post_title="Price check spec" --porcelain'
		).trim();
		productId = id;
		wpCli( `post meta update ${ id } _regular_price 100` );
		wpCli( `post meta update ${ id } _sale_price 85` );
		wpCli( `post meta update ${ id } _price 85` );

		wpCli(
			`eval 'use Performant\\WholesalePrices\\Prices\\Store; Store::save_prices( ${ id }, array( "${ role }" => "80" ) ); Store::save_breaks( ${ id }, array( "${ role }" => array( array( "qty" => 12, "price" => "72" ) ) ) );'`
		);

		await admin.visitAdminPage( 'admin.php', `page=perfwhole-price-check&product=${ id }&role=${ role }&quantity=12` );
		await expect( page.getByRole( 'heading', { name: 'Wholesale price check' } ) ).toBeVisible();
		await expect( page.getByRole( 'heading', { name: 'Steps' } ) ).toBeVisible();
		await expect( page.getByRole( 'row', { name: /^Result/ } ).first() ).toContainText( '72.00' );
		await expect( page.getByText( `Applied: a quantity break for ${ role }` ) ).toBeVisible();
		await expect( page.getByText( 'Applied: the store price is' ) ).toBeVisible();
	} );
} );
