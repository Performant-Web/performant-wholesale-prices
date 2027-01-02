import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';

const PLUGIN = 'performant-wholesale-prices-for-woocommerce';

// Each run starts from no Dealer role and no listed roles, and leaves the same, so the main flow
// (empty state, the button, the checklist, save) runs every time, on this site or a rerun of it.
function resetRoles(): void {
	wpCli( 'role delete perfwhole_dealer' );
	wpCli( 'option delete perfwhole_roles' );
	wpCli( 'option delete perfwhole_global_percent' );
}

test.describe( 'Settings: dealer roles', () => {
	test.beforeEach( () => {
		resetRoles();
	} );

	test.afterEach( () => {
		resetRoles();
	} );

	test( 'add the Dealer role, tick another role, save', async ( { admin, page } ) => {
		wpCli( `plugin activate ${ PLUGIN }` );
		expect( wpCli( 'plugin list --status=active --field=name' ), 'the plugin is active' ).toContain( PLUGIN );

		await admin.visitAdminPage( 'admin.php', 'page=perfwhole-settings' );
		await expect( page.getByRole( 'heading', { name: 'Wholesale Prices' } ) ).toBeVisible();
		await expect( page.getByText( "No roles chosen. Prices are the store's own for everyone." ) ).toBeVisible();

		await page.getByRole( 'button', { name: 'Add a Dealer role' } ).click();
		await expect( page.getByText( 'The Dealer role was added and ticked.' ) ).toBeVisible();
		// The same role names also appear in the "Show prices to" checklist, so scope to the roles list.
		const roles = page.getByRole( 'group', { name: 'Dealer roles' } );
		await expect( roles.getByLabel( 'Dealer', { exact: true } ) ).toBeChecked();

		await roles.getByLabel( 'Customer', { exact: true } ).check();
		const percent = page.locator( '#perfwhole-percent-perfwhole_dealer' );
		await percent.fill( '10' );
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();

		await admin.visitAdminPage( 'admin.php', 'page=perfwhole-settings' );
		await expect( roles.getByLabel( 'Dealer', { exact: true } ) ).toBeChecked();
		await expect( roles.getByLabel( 'Customer', { exact: true } ) ).toBeChecked();
		await expect( page.locator( '#perfwhole-percent-perfwhole_dealer' ) ).toHaveValue( '10' );
	} );
} );
