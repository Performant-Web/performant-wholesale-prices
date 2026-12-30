import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { submitLoginForm } from './utils/login';

// SPEC §11: the break table block, placed in the single-product template, shows a dealer one table, not two.
test.describe( 'Break table block', () => {
	let productId: number | null = null;
	let userId: number | null = null;
	let templateId: string | null = null;

	test.afterAll( async ( { requestUtils } ) => {
		if ( templateId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/templates/${ templateId }`, params: { force: true } } ).catch( () => undefined );
		}
		if ( productId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/products/${ productId }`, params: { force: true } } );
		}
		if ( userId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/users/${ userId }`, params: { force: true, reassign: 1 } } );
		}
	} );

	test( 'one table for a dealer in a block template, none for a visitor', async ( { admin, page, requestUtils, browser } ) => {
		await requestUtils.activatePlugin( 'performant-wholesale-prices-for-woocommerce' );
		await requestUtils.activateTheme( 'twentytwentyfive' ).catch( () => undefined );
		await admin.visitAdminPage( 'admin.php', 'page=perfwhole-settings' );
		if ( ! ( await page.getByLabel( 'Dealer', { exact: true } ).count() ) ) {
			await page.getByRole( 'button', { name: 'Add a Dealer role' } ).click();
		}
		await requestUtils.rest( { method: 'PUT', path: '/wc-admin/options', data: { woocommerce_coming_soon: 'no' } } );

		const stamp = `${ test.info().testId }-${ test.info().repeatEachIndex }`;
		const parent: any = await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/products',
			data: {
				name: `Block spec shirt ${ stamp }`,
				type: 'variable',
				status: 'publish',
				attributes: [ { name: 'Size', visible: true, variation: true, options: [ 'Small', 'Large' ] } ],
			},
		} );
		productId = parent.id;
		for ( const [ size, qty, price ] of [ [ 'Small', 12, '72' ], [ 'Large', 24, '55' ] ] as const ) {
			await requestUtils.rest( {
				method: 'POST',
				path: `/wc/v3/products/${ parent.id }/variations`,
				data: {
					regular_price: '100',
					attributes: [ { name: 'Size', option: size } ],
					meta_data: [ { key: '_perfwhole_breaks', value: { perfwhole_dealer: [ { qty, price } ] } } ],
				},
			} );
		}

		// A user-level copy of the single-product template that holds the block.
		const tpl: any = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/templates',
			data: {
				slug: 'single-product',
				theme: 'twentytwentyfive',
				status: 'publish',
				title: 'Single Product',
				content: '<!-- wp:post-title /--><!-- wp:woocommerce/add-to-cart-form /--><!-- wp:performant-wholesale/break-table /-->',
			},
		} );
		templateId = tpl.id;

		const login = `blockdealer${ stamp }`.replace( /[^a-z0-9]/gi, '' );
		const user: any = await requestUtils.createUser( { username: login, email: `${ login }@example.com`, password: 'Dealer-pass-1', roles: [ 'perfwhole_dealer' ] } );
		userId = user.id;

		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const shopper = await context.newPage();
		await submitLoginForm( shopper, login, 'Dealer-pass-1' );
		await shopper.goto( parent.permalink );
		await shopper.getByLabel( 'Size' ).selectOption( 'Small' );
		await expect( shopper.locator( '.perfwhole-breaks' ) ).toHaveCount( 1 );
		await expect( shopper.locator( '.perfwhole-breaks' ) ).toContainText( 'From 12' );
		await shopper.getByLabel( 'Size' ).selectOption( 'Large' );
		await expect( shopper.locator( '.perfwhole-breaks' ) ).toContainText( 'From 24' );
		await expect( shopper.locator( '.perfwhole-breaks-slot' ) ).toHaveCount( 1 );
		await context.close();

		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const guest = await visitor.newPage();
		await guest.goto( parent.permalink );
		await expect( guest.locator( '.perfwhole-breaks, .perfwhole-breaks-slot' ) ).toHaveCount( 0 );
		await visitor.close();
	} );
} );
