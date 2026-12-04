import { expect, test } from '../../utils/test';

test( 'respects dark color scheme on first paint and has no horizontal overflow', async ( {
	page,
} ) => {
	await page.emulateMedia( { colorScheme: 'dark' } );
	await page.setViewportSize( { width: 1440, height: 900 } );
	await page.goto( '/' );

	await expect( page.locator( 'html' ) ).toHaveAttribute(
		'data-theme',
		'dark'
	);
	await expect(
		page.getByRole( 'button', { name: 'Toggle dark mode' } )
	).toHaveAttribute( 'aria-pressed', 'true' );

	const overflows = await page.evaluate(
		() =>
			document.documentElement.scrollWidth >
			document.documentElement.clientWidth
	);
	expect( overflows ).toBe( false );
} );

test( 'opens row actions with the keyboard, supports Quick edit, and restores focus on Escape', async ( {
	page,
} ) => {
	await page.goto( '/' );
	const categories = page.getByRole( 'region', { name: 'Categories' } );
	const row = categories.getByRole( 'row', { name: /Drinkware/ } );
	const selectItem = row.getByRole( 'checkbox', { name: 'Select item' } );
	await selectItem.check();

	const trigger = row.getByRole( 'button', {
		name: 'Actions for Drinkware',
	} );
	await trigger.focus();
	await page.keyboard.press( 'Enter' );
	await expect( trigger ).toHaveAttribute( 'aria-expanded', 'true' );
	await page.keyboard.press( 'Tab' );
	await expect( row.getByRole( 'link', { name: 'Edit' } ) ).toBeFocused();
	await page.keyboard.press( 'Tab' );
	const quickEdit = row.getByRole( 'button', { name: 'Quick edit' } );
	await expect( quickEdit ).toBeFocused();
	await page.keyboard.press( 'Tab' );
	await expect(
		row.getByRole( 'button', { name: 'Preview' } )
	).toBeFocused();
	await page.keyboard.press( 'Shift+Tab' );
	await expect( quickEdit ).toBeFocused();
	await page.keyboard.press( 'Escape' );
	await expect( trigger ).toHaveAttribute( 'aria-expanded', 'false' );
	await expect( trigger ).toBeFocused();
	await expect( selectItem ).toBeChecked();

	await page.keyboard.press( 'Space' );
	await expect( trigger ).toHaveAttribute( 'aria-expanded', 'true' );
	await quickEdit.click();
	const modal = page.getByRole( 'dialog', { name: 'Quick edit' } );
	await expect( modal ).toBeVisible();
	await modal.getByLabel( 'Name' ).fill( 'Stoneware mugs' );
	await modal.getByRole( 'button', { name: 'Update' } ).click();
	const confirmation = page.getByRole( 'dialog', {
		name: 'Bulk action completed',
	} );
	await expect( confirmation ).toBeVisible();
	await confirmation.getByRole( 'button', { name: 'OK' } ).click();
	await expect(
		categories.getByRole( 'row', { name: /Stoneware mugs/ } )
	).toBeVisible();
} );

test( 'places Add category responsively, gates bulk Apply, and distinguishes empty from no-match states', async ( {
	page,
} ) => {
	const categories = page.getByRole( 'region', { name: 'Categories' } );
	const heading = categories.getByRole( 'heading', {
		name: 'Categories',
		exact: true,
	} );
	const add = categories.getByRole( 'link', { name: 'Add category' } );

	for ( const [ width, height ] of [
		[ 320, 720 ],
		[ 390, 844 ],
		[ 834, 900 ],
		[ 1440, 900 ],
	] ) {
		await page.setViewportSize( { width, height } );
		await page.goto( '/' );
		await expect( add ).toBeInViewport( { ratio: 1 } );
		const headingBox = ( await heading.boundingBox() )!;
		const addBox = ( await add.boundingBox() )!;
		if ( width <= 1024 ) {
			expect( addBox.x ).toBeGreaterThanOrEqual(
				headingBox.x + headingBox.width
			);
			expect( addBox.y ).toBeLessThan( headingBox.y + headingBox.height );
		} else {
			expect( addBox.y ).toBeGreaterThan(
				headingBox.y + headingBox.height
			);
		}
	}

	const apply = categories.getByRole( 'button', {
		name: 'Apply',
		exact: true,
	} );
	const bulkAction = categories.getByRole( 'combobox', {
		name: 'Bulk actions',
	} );
	const firstCheckbox = categories
		.getByRole( 'checkbox', { name: 'Select item' } )
		.first();

	await expect( apply ).toBeDisabled();
	await firstCheckbox.check();
	await expect( apply ).toBeDisabled();
	await bulkAction.selectOption( 'delete' );
	await expect( apply ).toBeEnabled();
	await firstCheckbox.uncheck();
	await expect( apply ).toBeDisabled();
	await categories.getByRole( 'checkbox', { name: 'Select all' } ).check();
	await expect( apply ).toBeEnabled();
	await bulkAction.selectOption( '-1' );
	await expect( apply ).toBeDisabled();

	const search = categories.getByRole( 'textbox', {
		name: 'Search categories',
	} );
	const readWrapperStyle = () =>
		search.evaluate( ( input ) => {
			const wrapper = input.parentElement!;
			const { borderColor, boxShadow } = getComputedStyle( wrapper );
			return { borderColor, boxShadow };
		} );
	const restingLight = await readWrapperStyle();
	await bulkAction.focus();
	await page.keyboard.press( 'Tab' );
	await expect( search ).toBeFocused();
	await expect
		.poll( async () => {
			const focused = await readWrapperStyle();
			return (
				focused.borderColor !== restingLight.borderColor &&
				focused.boxShadow !== 'none'
			);
		} )
		.toBe( true );

	await page.getByRole( 'button', { name: 'Toggle dark mode' } ).click();
	const restingDark = await readWrapperStyle();
	await search.focus();
	await expect
		.poll( async () => {
			const focused = await readWrapperStyle();
			return (
				focused.borderColor !== restingDark.borderColor &&
				focused.boxShadow !== 'none'
			);
		} )
		.toBe( true );

	await categories.getByLabel( 'Next list response' ).selectOption( 'empty' );
	await categories.getByRole( 'button', { name: 'Run search' } ).click();
	await expect(
		categories.getByRole( 'heading', { name: 'No categories yet.' } )
	).toBeVisible();
	await expect(
		categories.getByRole( 'heading', { name: 'No matching categories.' } )
	).toBeHidden();

	await categories.getByLabel( 'Next list response' ).selectOption( 'ready' );
	await search.fill( 'missing-category' );
	await search.press( 'Enter' );
	await expect(
		categories.getByRole( 'heading', { name: 'No matching categories.' } )
	).toBeVisible();
	await expect(
		categories.getByRole( 'heading', { name: 'No categories yet.' } )
	).toBeHidden();

	await search.fill( 'kitchen' );
	await search.press( 'Enter' );
	await expect(
		categories.getByRole( 'row', { name: /Kitchen linens/ } )
	).toBeVisible();
	await categories.getByRole( 'checkbox', { name: 'Select all' } ).check();
	await bulkAction.selectOption( 'delete' );
	await expect( apply ).toBeEnabled();
	await apply.click();
	await page
		.getByRole( 'dialog', {
			name: 'Delete the selected sample categories?',
		} )
		.getByRole( 'button', { name: 'Delete samples' } )
		.click();
	await expect(
		page.getByText( 'Demo delete applied to 1 sample categories.' )
	).toBeVisible();
} );

test( 'supports the Orders Search By toolbar, icon row actions with disabled state, and bulk status updates at 390 px', async ( {
	page,
} ) => {
	await page.setViewportSize( { width: 390, height: 844 } );
	await page.goto( '/' );

	const orders = page.getByRole( 'region', { name: 'Orders' } );
	await orders
		.getByRole( 'heading', { name: 'Orders', exact: true } )
		.scrollIntoViewIfNeeded();
	await expect(
		orders.getByRole( 'link', { name: 'Add order' } )
	).toBeInViewport( { ratio: 1 } );
	const searchForm = orders.getByRole( 'search' );
	const searchInput = searchForm.getByRole( 'textbox', {
		name: 'Search orders',
	} );
	const searchBy = searchForm.getByRole( 'combobox', { name: 'Search By' } );
	const searchSubmit = searchForm.getByRole( 'button', {
		name: 'Search',
		exact: true,
	} );
	await expect( searchInput ).toBeInViewport( { ratio: 1 } );
	await expect( searchBy ).toBeInViewport( { ratio: 1 } );
	await expect( searchSubmit ).toBeInViewport( { ratio: 1 } );

	await searchInput.fill( 'alice@example.com' );
	await searchBy.selectOption( 'customer_email' );
	await searchSubmit.click();
	await expect( orders.getByRole( 'row', { name: /#1042/ } ) ).toBeVisible();
	await expect( orders.getByRole( 'row', { name: /#1043/ } ) ).toBeHidden();

	await searchBy.selectOption( 'order_id' );
	await searchSubmit.click();
	await expect(
		orders.getByRole( 'heading', { name: 'No matching orders.' } )
	).toBeVisible();

	await searchInput.fill( '' );
	await searchBy.selectOption( 'all' );
	await searchSubmit.click();

	const refundedRow = orders.getByRole( 'row', { name: /#1043/ } );
	const refundedTrigger = refundedRow.getByRole( 'button', {
		name: 'Actions for order #1043',
	} );
	await refundedTrigger.focus();
	await page.keyboard.press( 'Enter' );
	await expect(
		refundedRow.getByRole( 'button', { name: 'Refund issued' } )
	).toBeDisabled();
	await page.keyboard.press( 'Tab' );
	await expect(
		refundedRow.getByRole( 'link', { name: 'View' } )
	).toBeFocused();
	await page.keyboard.press( 'Tab' );
	await expect(
		refundedRow.getByRole( 'link', { name: 'Edit' } )
	).toBeFocused();
	await page.keyboard.press( 'Escape' );
	await expect( refundedTrigger ).toBeFocused();

	const bulkApply = orders.getByRole( 'button', {
		name: 'Apply',
		exact: true,
	} );
	const bulkSelect = orders.getByRole( 'combobox', {
		name: 'Bulk order actions',
	} );
	const aliceRow = orders.getByRole( 'row', { name: /#1042/ } );
	await expect( bulkApply ).toBeDisabled();
	await aliceRow.getByRole( 'checkbox', { name: 'Select item' } ).check();
	await expect( bulkApply ).toBeDisabled();
	await bulkSelect.selectOption( 'completed' );
	await expect( bulkApply ).toBeEnabled();
	await bulkApply.click();
	await expect( aliceRow ).toContainText( 'Completed' );
	await expect( bulkApply ).toBeDisabled();
} );

test( 'uses the toolbar and recovers a failed read on a narrow screen in dark mode', async ( {
	page,
} ) => {
	await page.setViewportSize( { width: 320, height: 720 } );
	await page.goto( '/' );
	await page.getByRole( 'button', { name: 'Toggle dark mode' } ).click();
	await expect( page.locator( 'html' ) ).toHaveAttribute(
		'data-theme',
		'dark'
	);

	const filter = page.getByRole( 'button', { name: 'Filter categories' } );
	await filter.focus();
	await page.keyboard.press( 'Enter' );
	const drawer = page.getByRole( 'dialog', { name: 'Filter categories' } );
	await expect(
		drawer.getByRole( 'button', { name: 'Close' } )
	).toBeFocused();
	await page.keyboard.press( 'Escape' );
	await expect( filter ).toBeFocused();

	const search = page.getByRole( 'textbox', { name: 'Search categories' } );
	await search.fill( 'kitchen' );
	await page.getByLabel( 'Next list response' ).selectOption( 'fail' );
	await search.press( 'Enter' );
	await expect(
		page.getByRole( 'region', { name: 'Category results' } )
	).toHaveAttribute( 'aria-busy', 'true' );
	await expect(
		page.getByText( 'Could not load categories.' )
	).toBeVisible();
	await page.getByRole( 'button', { name: 'Retry' } ).click();
	await expect(
		page.getByRole( 'row', { name: /Kitchen linens/ } )
	).toBeVisible();
	await expect( page.getByRole( 'row', { name: /Drinkware/ } ) ).toBeHidden();
	await expect( search ).toHaveValue( 'kitchen' );
	await expect(
		page.getByRole( 'link', { name: 'Add category' } )
	).toBeInViewport();
} );

test( 'discards edits and retains them when a save fails', async ( {
	page,
} ) => {
	await page.goto( '/' );
	const name = page.getByRole( 'textbox', { name: 'Category name' } );
	const sticky = page.getByRole( 'group', { name: 'Unsaved changes' } );
	await expect( sticky ).toBeHidden();
	await name.fill( 'Mugs' );
	await sticky.getByRole( 'button', { name: 'Discard' } ).click();
	await expect( name ).toHaveValue( 'Drinkware' );
	await expect( sticky ).toBeHidden();

	await name.fill( 'Cups' );
	await page.getByLabel( 'Next save response' ).selectOption( 'fail' );
	const save = sticky.getByRole( 'button', { name: 'Save', exact: true } );
	await save.click();
	await expect( save ).toBeDisabled();
	await expect(
		sticky.getByRole( 'button', { name: 'Discard' } )
	).toBeDisabled();
	await expect(
		page.getByText( 'Could not save the sample category.' )
	).toBeVisible();
	await expect( name ).toHaveValue( 'Cups' );
	await save.click();
	await expect(
		page.getByText( 'Saved sample category “Cups”.' )
	).toBeVisible();
	await expect( sticky ).toBeHidden();
} );

test( 'validates long and short forms with associated errors and keeps short-form actions at the bottom', async ( {
	page,
} ) => {
	await page.setViewportSize( { width: 1280, height: 800 } );
	await page.goto( '/' );

	const longSection = page.getByRole( 'region', {
		name: 'Long form with sticky actions',
	} );
	const name = longSection.getByRole( 'textbox', { name: 'Category name' } );
	const sticky = page.getByRole( 'group', { name: 'Unsaved changes' } );

	await name.fill( '' );
	await expect( sticky ).toBeVisible();

	const blocksBesideBar = await sticky.evaluate( ( group ) => {
		const box = group.getBoundingClientRect();
		const hit = document.elementFromPoint(
			box.right + 8,
			box.top + box.height / 2
		);
		return hit === group.parentElement || group.contains( hit );
	} );
	expect( blocksBesideBar ).toBe( false );

	await sticky.getByRole( 'button', { name: 'Save', exact: true } ).click();
	await expect( name ).toBeFocused();
	await expect( name ).toHaveAttribute( 'aria-invalid', 'true' );
	await expect( name ).toHaveAccessibleDescription(
		/Shown in storefront navigation\..*Please enter a category name\./
	);

	await name.fill( 'Bakeware' );
	await expect( name ).not.toHaveAttribute( 'aria-invalid', 'true' );
	await expect(
		longSection.getByText( 'Please enter a category name.' )
	).toBeHidden();
	await sticky.getByRole( 'button', { name: 'Discard' } ).click();
	await expect( name ).toHaveValue( 'Drinkware' );
	await expect( sticky ).toBeHidden();

	const shortSection = page.getByRole( 'region', {
		name: 'Short form with actions at the bottom',
	} );
	const note = shortSection.getByRole( 'textbox', { name: 'Internal note' } );
	await shortSection.getByRole( 'button', { name: 'Save note' } ).click();
	await expect( note ).toBeFocused();
	await expect( note ).toHaveAttribute( 'aria-invalid', 'true' );
	await expect( note ).toHaveAccessibleDescription(
		/Please enter an internal note\./
	);

	await note.fill( 'Wrap fragile items individually' );
	await expect( sticky ).toBeHidden();
	await expect( note ).not.toHaveAttribute( 'aria-invalid', 'true' );
	await shortSection.getByRole( 'button', { name: 'Save note' } ).click();
	await expect(
		shortSection.getByText( 'Sample note saved.' )
	).toBeVisible();
	await shortSection.getByRole( 'button', { name: 'Clear' } ).click();
	await expect( note ).toHaveValue( '' );
	await expect( shortSection.getByText( 'Sample note saved.' ) ).toBeHidden();
} );
