import { readFileSync } from 'fs';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from './utils/debug-log';

const ROLES_OPTION = 'perfwhole_roles';
const ROLE = 'ie_dealer';

function shellQuote( value: string ): string {
	return `'${ value.replace( /'/g, `'\\''` ) }'`;
}

function optionCount(): number {
	return Number( testsCli( `wp option list --search=${ ROLES_OPTION } --format=count` ).trim() );
}

// The screen's main flow: download, edit one price, upload, see one change, import, see the new price.
test.describe( 'Wholesale import and export', () => {
	let productId = '';
	let savedRoles: string | null = null;

	test.afterAll( () => {
		wpCli( `role delete ${ ROLE }` );
		if ( savedRoles === null ) {
			wpCli( `option delete ${ ROLES_OPTION }` );
		} else {
			wpCli( `option update ${ ROLES_OPTION } ${ shellQuote( savedRoles ) } --format=json` );
		}
		if ( productId ) {
			wpCli( `post delete ${ productId } --force` );
		}
	} );

	test( 'download, edit one price, check the file and import it', async ( { admin, page } ) => {
		savedRoles = optionCount() > 0 ? testsCli( `wp option get ${ ROLES_OPTION } --format=json` ).trim() : null;
		wpCli( `role create ${ ROLE } ${ ROLE }` );
		wpCli( `option update ${ ROLES_OPTION } '["${ ROLE }"]' --format=json` );
		productId = wpCli( 'post create --post_type=product --post_status=publish --post_title="Import export spec" --porcelain' ).trim();
		wpCli( `post meta update ${ productId } _regular_price 100` );
		wpCli( `post meta update ${ productId } _price 100` );
		wpCli( `eval 'use Performant\\WholesalePrices\\Prices\\Store; Store::save_prices( ${ productId }, array( "${ ROLE }" => "80" ) );'` );

		await admin.visitAdminPage( 'admin.php', 'page=perfwhole-transfer' );
		await expect( page.getByText( 'Nothing changes until you confirm.' ) ).toBeVisible();

		const [ download ] = await Promise.all( [ page.waitForEvent( 'download' ), page.getByRole( 'button', { name: 'Download CSV' } ).click() ] );
		expect( download.suggestedFilename() ).toMatch( /^wholesale-prices-\d{4}-\d{2}-\d{2}\.csv$/ );
		const csv = readFileSync( ( await download.path() ) as string, 'utf8' );
		const lines = csv.replace( /^﻿/, '' ).trim().split( '\n' );
		const mine = lines.filter( ( line ) => line.startsWith( `${ productId },` ) );
		expect( mine, 'one row for the product and the role' ).toHaveLength( 1 );

		const edited = [ lines[ 0 ], mine[ 0 ].replace( ',80,', ',70,' ) ].join( '\n' ) + '\n';
		await page.setInputFiles( '#perfwhole_file', { name: 'prices.csv', mimeType: 'text/csv', buffer: Buffer.from( edited ) } );
		await page.getByRole( 'button', { name: 'Check file' } ).click();

		await expect( page.getByText( '1 rows: 1 changes, 0 unchanged, 0 errors.' ) ).toBeVisible();
		expect( wpCli( `post meta get ${ productId } _perfwhole_prices` ), 'the check wrote nothing' ).toContain( '80' );

		await page.getByRole( 'button', { name: 'Import 1 change' } ).click();
		await expect( page.getByText( 'Imported 1 change.' ) ).toBeVisible();
		expect( wpCli( `eval 'echo wp_json_encode( Performant\\WholesalePrices\\Prices\\Store::prices( ${ productId } ) );'` ) ).toContain( '70' );
	} );
} );
