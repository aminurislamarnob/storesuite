import { test, expect } from '../../../utils/test';
import { MANAGER_STATE } from '../../../utils/authStates';
import { dashboardPath, seed } from '../../../utils/testData';

test.use( { storageState: MANAGER_STATE } );

const viewports = {
	desktop: { width: 1440, height: 900 },
	tablet: { width: 834, height: 900 },
	phone: { width: 320, height: 720 },
};

for ( const [ device, viewport ] of Object.entries( viewports ) ) {
	test( `product row actions work by keyboard on ${ device }`, async ( { page } ) => {
		await page.setViewportSize( viewport );
		const productName = seed.products.hoodie.name;
		await page.goto( `${ dashboardPath }/products/?search_by=${ encodeURIComponent( productName ) }` );
		const listUrl = page.url();
		const row = page.getByRole( 'row' ).filter( {
			has: page.getByRole( 'link', { name: productName, exact: true } ),
		} );
		const selectItem = row.getByRole( 'checkbox', { name: 'Select item' } );
		const trigger = row.getByRole( 'button', { name: `Actions for ${ productName }`, exact: true } );
		const view = row.getByRole( 'link', { name: 'View', exact: true } );
		const edit = row.getByRole( 'link', { name: 'Edit', exact: true } );
		const quickEdit = row.getByRole( 'button', { name: 'Quick edit' } );
		const duplicate = row.getByRole( 'button', { name: 'Duplicate', exact: true } );
		const deleteItem = row.getByRole( 'button', { name: 'Delete', exact: true } );

		await selectItem.check();
		// Leave and come back by keyboard: what precedes the trigger depends on
		// which cells of the row can be edited in place.
		await trigger.focus();
		await page.keyboard.press( 'Shift+Tab' );
		await expect( trigger ).not.toBeFocused();
		await page.keyboard.press( 'Tab' );
		await expect( trigger ).toBeFocused();
		await expect( trigger ).toBeInViewport( { ratio: 1 } );
		await expect( trigger ).toHaveCSS( 'outline-style', 'solid' );
		await expect( trigger ).toHaveAttribute( 'aria-expanded', 'false' );
		await expect( view ).toBeHidden();

		await page.keyboard.press( 'Enter' );
		await expect( trigger ).toHaveAttribute( 'aria-expanded', 'true' );
		for ( const action of [ view, edit, quickEdit, duplicate, deleteItem ] ) {
			await page.keyboard.press( 'Tab' );
			await expect( action ).toBeFocused();
			await expect( action ).toBeInViewport( { ratio: 1 } );
		}
		await page.keyboard.press( 'Shift+Tab' );
		await expect( duplicate ).toBeFocused();
		await page.keyboard.press( 'Escape' );
		await expect( trigger ).toBeFocused();
		await expect( trigger ).toHaveAttribute( 'aria-expanded', 'false' );
		await expect( duplicate ).toBeHidden();

		await page.keyboard.press( 'Space' );
		await expect( trigger ).toHaveAttribute( 'aria-expanded', 'true' );
		await page.keyboard.press( 'Escape' );
		await expect( trigger ).toBeFocused();
		await expect( trigger ).toHaveAttribute( 'aria-expanded', 'false' );
		await expect( selectItem ).toBeChecked();
		await expect( row ).toBeVisible();
		await expect( page ).toHaveURL( listUrl );
	} );

	test( `order row actions work by keyboard on ${ device }`, async ( { page } ) => {
		await page.setViewportSize( viewport );
		await page.goto( `${ dashboardPath }/orders/?order_status=processing` );
		const listUrl = page.url();
		if ( device === 'desktop' ) {
			const themeToggle = page.getByRole( 'button', { name: 'Toggle dark mode' } );
			await themeToggle.click();
			await expect( themeToggle ).toHaveAttribute( 'aria-pressed', 'true' );
		}

		const row = page.getByRole( 'row' ).filter( { hasText: seed.orderCustomer } );
		const orderLink = row.getByRole( 'link', { name: /^#\d+$/ } );
		const orderNumber = await orderLink.innerText();
		const selectItem = row.getByRole( 'checkbox' );
		const trigger = row.getByRole( 'button', { name: `Actions for order ${ orderNumber }`, exact: true } );
		const view = row.getByRole( 'link', { name: 'View', exact: true } );
		const edit = row.getByRole( 'link', { name: 'Edit', exact: true } );

		await selectItem.check();
		await row.getByRole( 'link' ).last().focus();
		await page.keyboard.press( 'Tab' );
		await expect( trigger ).toBeFocused();
		await expect( trigger ).toBeInViewport( { ratio: 1 } );
		await expect( trigger ).toHaveCSS( 'outline-style', 'solid' );
		await expect( trigger ).toHaveAttribute( 'aria-expanded', 'false' );

		await page.keyboard.press( 'Space' );
		await expect( trigger ).toHaveAttribute( 'aria-expanded', 'true' );
		await page.keyboard.press( 'Tab' );
		await expect( view ).toBeFocused();
		await expect( view ).toBeInViewport( { ratio: 1 } );
		await page.keyboard.press( 'Tab' );
		await expect( edit ).toBeFocused();
		await expect( edit ).toBeInViewport( { ratio: 1 } );
		await page.keyboard.press( 'Shift+Tab' );
		await expect( view ).toBeFocused();
		await page.keyboard.press( 'Escape' );
		await expect( trigger ).toBeFocused();
		await expect( trigger ).toHaveAttribute( 'aria-expanded', 'false' );
		await expect( view ).toBeHidden();

		await page.keyboard.press( 'Enter' );
		await expect( trigger ).toHaveAttribute( 'aria-expanded', 'true' );
		await page.keyboard.press( 'Escape' );
		await expect( trigger ).toBeFocused();
		await expect( trigger ).toHaveAttribute( 'aria-expanded', 'false' );
		await expect( selectItem ).toBeChecked();
		await expect( row ).toBeVisible();
		await expect( page ).toHaveURL( listUrl );
	} );
}
