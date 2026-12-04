import { test, expect } from '../../../utils/test';
import { MANAGER_STATE } from '../../../utils/authStates';
import {
	adminAuth,
	apiContext,
	createOrderViaApi,
} from '../../../utils/apiUtils';
import { dashboardPath, seed, users } from '../../../utils/testData';

test.use( { storageState: MANAGER_STATE } );

test( 'a shop manager can discard and create an order on a phone without losing added items', async ( {
	page,
} ) => {
	await page.setViewportSize( { width: 390, height: 844 } );
	await page.goto( `${ dashboardPath }/add-new-order/` );

	const create = page.getByRole( 'button', { name: 'Create Order' } );
	const actions = page.getByRole( 'group', { name: 'Unsaved changes' } );
	const discard = actions.getByRole( 'button', { name: 'Discard' } );
	const save = actions.getByRole( 'button', { name: 'Save' } );
	const status = page.getByRole( 'combobox', { name: 'Status', exact: true } );
	await expect( create ).toBeVisible();
	await expect( actions ).toBeHidden();
	await expect( status ).toHaveValue( 'wc-pending' );
	await status.selectOption( 'wc-on-hold' );
	await expect( save ).toBeInViewport( { ratio: 1 } );
	await status.selectOption( 'wc-pending' );
	await expect( actions ).toBeHidden();

	await page.getByRole( 'combobox' ).filter( { hasText: /search for a product/i } ).click();
	await page.locator( 'input.select2-search__field:focus' ).fill( seed.products.scarf.name );
	await page.getByRole( 'option', { name: new RegExp( seed.products.scarf.name ) } ).click();
	await page.getByRole( 'button', { name: 'Add To Order' } ).click();
	const item = page.getByRole( 'link', { name: seed.products.scarf.name } );
	await expect( item ).toBeVisible();
	await expect( actions ).toBeHidden();

	await expect( status ).toHaveValue( 'wc-pending' );
	await status.selectOption( 'wc-on-hold' );
	await expect( discard ).toBeInViewport( { ratio: 1 } );
	await expect( save ).toBeInViewport( { ratio: 1 } );
	await discard.click();
	await expect( status ).toHaveValue( 'wc-pending' );
	await expect( item ).toBeVisible();
	await expect( actions ).toBeHidden();

	await status.selectOption( 'wc-on-hold' );
	await save.click();
	const dialog = page.getByRole( 'dialog' );
	await expect( dialog ).toContainText( 'Order created successfully!' );
	await dialog.getByRole( 'button', { name: 'OK' } ).click();
	await expect( page ).toHaveURL( /\/edit-order\/\d+/ );
	await expect( status ).toHaveValue( 'wc-on-hold' );
	await expect( item ).toBeVisible();
	await expect( actions ).toBeHidden();
} );

test( 'a shop manager can discard and save billing address edits on desktop', async ( {
	page,
} ) => {
	await page.setViewportSize( { width: 1440, height: 900 } );
	const orderId = await createOrderViaApi( 'on-hold' );
	await page.goto( `${ dashboardPath }/edit-order/${ orderId }` );

	const update = page.getByRole( 'button', { name: 'Update Order' } );
	const actions = page.getByRole( 'group', { name: 'Unsaved changes' } );
	const status = page.getByRole( 'combobox', { name: 'Status', exact: true } );
	const editBilling = page.getByRole( 'button', { name: 'Edit billing address' } );
	const firstName = page.getByRole( 'textbox', { name: 'First Name', exact: true } );
	await expect( update ).toBeVisible();
	await expect( actions ).toBeHidden();

	await status.selectOption( 'wc-pending' );
	await expect( actions ).toBeVisible();
	await editBilling.click();
	await expect( firstName ).toHaveValue( 'Api' );
	await firstName.fill( 'Discarded' );
	await actions.getByRole( 'button', { name: 'Discard' } ).click();

	await expect( status ).toHaveValue( 'wc-on-hold' );
	await expect( actions ).toBeHidden();
	await editBilling.click();
	await expect( firstName ).toHaveValue( 'Api' );
	await firstName.fill( 'Updated' );
	await actions.getByRole( 'button', { name: 'Save' } ).click();

	const dialog = page.getByRole( 'dialog' );
	await expect( dialog ).toContainText( 'Order updated successfully!' );
	await dialog.getByRole( 'button', { name: 'OK' } ).click();
	await expect( actions ).toBeHidden();
	await page.reload();
	await editBilling.click();
	await expect( firstName ).toHaveValue( 'Updated' );
} );

test( 'an address loaded after submission remains unsaved', async ( {
	page,
} ) => {
	const orderId = await createOrderViaApi( 'on-hold' );
	let deliverAddress!: () => void;
	let completeSave!: () => void;
	const pendingAddress = new Promise< void >( ( resolve ) => {
		deliverAddress = resolve;
	} );
	const pendingSave = new Promise< void >( ( resolve ) => {
		completeSave = resolve;
	} );
	await page.route( '**/wp-admin/admin-ajax.php', async ( route ) => {
		const data = new URLSearchParams( route.request().postData() || '' );
		switch ( data.get( 'action' ) ) {
			case 'woocommerce_get_customer_details':
				await pendingAddress;
				await route.fulfill( {
					json: { billing: { first_name: 'Loaded address' } },
				} );
				break;
			case 'storesuite_create_order':
				await pendingSave;
				await route.fulfill( {
					json: {
						success: true,
						data: {
							context: 'edit',
							message: 'Order updated successfully!',
							is_order_editable: true,
						},
					},
				} );
				break;
			default:
				await route.continue();
		}
	} );

	try {
		await page.goto( `${ dashboardPath }/edit-order/${ orderId }/` );
		await page
			.locator( '#customer_user + .select2 .select2-selection' )
			.click();
		await page
			.locator( 'input.select2-search__field:focus' )
			.fill( users.customer.username );
		await page
			.getByRole( 'listbox' )
			.getByRole( 'option', {
				name: new RegExp( users.customer.username, 'i' ),
			} )
			.click();
		const actions = page.getByRole( 'group', { name: 'Unsaved changes' } );
		const submitted = page.waitForRequest(
			( request ) =>
				request
					.postData()
					?.includes( 'action=storesuite_create_order' ) ?? false
		);
		await actions.getByRole( 'button', { name: 'Save' } ).click();
		expect(
			new URLSearchParams( ( await submitted ).postData() || '' ).get(
				'_billing_first_name'
			)
		).toBe( 'Api' );
		deliverAddress();
		await expect( page.locator( '#_billing_first_name' ) ).toHaveValue(
			'Loaded address'
		);
		completeSave();
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'OK' } )
			.click();
		await expect( actions ).toBeVisible();
	} finally {
		deliverAddress();
		completeSave();
		const api = await apiContext( adminAuth() );
		await api.delete( `/wp-json/wc/v3/orders/${ orderId }?force=true` );
		await api.dispose();
	}
} );
