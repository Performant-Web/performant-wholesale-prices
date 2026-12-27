import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, ourLogLines, readDebugLog, testsCli, wpCli } from '../utils/debug-log';
import { mainFlow, OUR_SCREEN, setPluginStatus } from '../utils/main-flow';

// Org pain suite, lifecycle (QUALITY §3 and §3.1, SPEC §14): activate → the main flow → deactivate →
// uninstall, with nothing of ours in debug.log and, after uninstall, nothing with our prefix left
// (tests/e2e/fixtures/leftovers.php). Uninstall runs uninstall.php through WP-CLI with --skip-delete:
// the plugin's folder is this checkout, which deleting would remove. A second run ticks "Keep data on
// uninstall" first: then only that box's own option goes. It runs first, so the full run sweeps up after it.
function leftovers(): string[] {
	return JSON.parse( testsCli( 'wp eval-file wp-content/plugins/performant-wholesale-prices-for-woocommerce/tests/e2e/fixtures/leftovers.php' ) );
}

test.describe( 'Org pain suite: lifecycle', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.afterAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		await requestUtils.deleteAllPages();
	} );

	test( 'with Keep data on uninstall ticked, uninstall keeps our options and meta', async ( { page, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		clearDebugLog();
		const product = wpCli( 'post create --post_type=product --post_title="Lifecycle keep" --post_status=publish --porcelain' ).trim();
		wpCli( `post meta update ${ product } _perfwhole_list_price 25` );
		// A value other than the default: saving the form stores nothing for a setting left at its default.
		wpCli( 'option update perfwhole_dealer_coupons no' );

		await page.goto( OUR_SCREEN ?? '' );
		await page.getByRole( 'checkbox', { name: 'Keep data on uninstall' } ).check();
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();
		await expect( page.getByRole( 'checkbox', { name: 'Keep data on uninstall' } ) ).toBeChecked();

		await setPluginStatus( requestUtils, 'inactive' );
		expect( wpCli( 'plugin uninstall performant-wholesale-prices-for-woocommerce --skip-delete' ) ).toContain( 'Success' );

		const left = leftovers();
		expect( ourLogLines( readDebugLog() ), 'debug.log lines from our files' ).toEqual( [] );
		expect( left, 'our settings and meta are kept' ).toEqual( expect.arrayContaining( [ 'option:perfwhole_dealer_coupons', 'postmeta:_perfwhole_list_price' ] ) );
		expect( left, 'the box itself is removed' ).not.toContain( 'option:perfwhole_keep_data' );
		wpCli( `post delete ${ product } --force` );
	} );

	test( 'activate, use, deactivate and uninstall leaves nothing behind', async ( { browser, page, admin, editor, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		clearDebugLog();
		await mainFlow( { browser, page, admin, editor, requestUtils } );

		await setPluginStatus( requestUtils, 'inactive' );
		expect( wpCli( 'plugin uninstall performant-wholesale-prices-for-woocommerce --skip-delete' ) ).toContain( 'Success' );

		expect( ourLogLines( readDebugLog() ), 'debug.log lines from our files' ).toEqual( [] );
		expect( leftovers(), 'nothing with our prefix after uninstall (QUALITY §3.1)' ).toEqual( [] );
	} );
} );
