import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';

// Each run starts from no Dealer role and no listed roles (as settings.spec.ts does): the fields appear
// only for a listed role, and the Add a Dealer role button lists it.
function resetRoles(): void {
	wpCli( 'role delete perfwhole_dealer' );
	wpCli( 'option delete perfwhole_roles' );
}

test.describe( 'Product fields: role price and breaks', () => {
	test.beforeEach( resetRoles );
	test.afterEach( resetRoles );

	test( 'save a price and a break, reload, then a bad price shows a message', async ( { admin, page, requestUtils } ) => {
		await requestUtils.activatePlugin( 'performant-wholesale-prices-for-woocommerce' ).catch( () => {} );
		await admin.visitAdminPage( 'admin.php', 'page=perfwhole-settings' );
		await page.getByRole( 'button', { name: 'Add a Dealer role' } ).click();
		await expect( page.getByText( 'The Dealer role was added and ticked.' ) ).toBeVisible();

		await admin.visitAdminPage( 'post-new.php', 'post_type=product' );
		await page.getByLabel( 'Product name' ).fill( 'Fields spec product' );
		await page.getByLabel( 'Regular price' ).fill( '100' );
		await page.getByLabel( /^Dealer price/ ).fill( '80' );
		await page.getByText( 'Quantity breaks for Dealer' ).click();
		await page.getByLabel( 'From quantity, row 1' ).first().fill( '12' );
		await page.getByLabel( 'Price, row 1' ).first().fill( '72' );
		await page.getByRole( 'button', { name: 'Publish', exact: true } ).click();
		await expect( page.getByText( 'Product published.' ) ).toBeVisible();

		await page.reload();
		await expect( page.getByLabel( /^Dealer price/ ) ).toHaveValue( '80' );
		await page.getByText( 'Quantity breaks for Dealer' ).click();
		await expect( page.getByLabel( 'From quantity, row 1' ).first() ).toHaveValue( '12' );

		await page.getByLabel( /^Dealer price/ ).fill( 'abc' );
		await page.getByRole( 'button', { name: 'Update', exact: true } ).click();
		await expect( page.getByText( 'Dealer price was not saved' ) ).toBeVisible();
	} );
} );
