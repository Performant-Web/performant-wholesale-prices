import { test, expect } from '@wordpress/e2e-test-utils-playwright';

test.describe( 'Settings: dealer roles', () => {
	test( 'add the Dealer role, tick another role, save', async ( { admin, page, requestUtils } ) => {
		await requestUtils.activatePlugin( 'performant-wholesale-prices-for-woocommerce' ).catch( () => {} );
		await admin.visitAdminPage( 'admin.php', 'page=perfwhole-settings' );
		await expect( page.getByRole( 'heading', { name: 'Wholesale Prices' } ) ).toBeVisible();

		const dealer = page.getByLabel( 'Dealer', { exact: true } );
		if ( ! ( await dealer.count() ) ) {
			await expect( page.getByText( "No roles chosen. Prices are the store's own for everyone." ) ).toBeVisible();
			await page.getByRole( 'button', { name: 'Add a Dealer role' } ).click();
			await expect( page.getByText( 'The Dealer role was added and ticked.' ) ).toBeVisible();
		}
		await expect( dealer ).toBeChecked();

		await page.getByLabel( 'Customer', { exact: true } ).check();
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();

		await admin.visitAdminPage( 'admin.php', 'page=perfwhole-settings' );
		await expect( page.getByLabel( 'Dealer', { exact: true } ) ).toBeChecked();
		await expect( page.getByLabel( 'Customer', { exact: true } ) ).toBeChecked();
	} );
} );
