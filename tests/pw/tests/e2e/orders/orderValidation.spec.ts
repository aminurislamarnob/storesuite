import { test, expect } from '../../../utils/test';
import { MANAGER_STATE } from '../../../utils/authStates';
import { dashboardPath } from '../../../utils/testData';

test.use( { storageState: MANAGER_STATE } );

test( 'order save flags each invalid time field and focuses the first', async ( {
	page,
} ) => {
	await page.goto( `${ dashboardPath }/add-new-order/` );

	const hour = page.getByRole( 'spinbutton', { name: 'Order hour' } );
	const minute = page.getByRole( 'spinbutton', { name: 'Order minute' } );
	const save = page.getByRole( 'button', { name: 'Save', exact: true } );
	const startingHour = await hour.inputValue();
	const startingMinute = await minute.inputValue();
	await hour.fill( '24' );
	await minute.fill( '60' );
	await save.click();

	await expect( hour ).toBeFocused();
	await expect( hour ).toHaveAttribute( 'aria-invalid', 'true' );
	await expect( hour ).toHaveAccessibleDescription(
		'Enter an hour from 0 to 23.'
	);
	await expect( minute ).toHaveAccessibleDescription(
		'Enter a minute from 0 to 59.'
	);

	await hour.fill( '23' );
	await expect( hour ).not.toHaveAttribute( 'aria-invalid' );
	await expect( minute ).toHaveAttribute( 'aria-invalid', 'true' );

	await hour.press( 'Enter' );
	await expect( minute ).toBeFocused();
	await minute.fill( '59' );
	await expect( minute ).not.toHaveAttribute( 'aria-invalid' );

	await hour.fill( '24' );
	await minute.fill( '60' );
	await save.click();
	await expect( hour ).toHaveAttribute( 'aria-invalid', 'true' );
	await page.getByRole( 'button', { name: 'Discard' } ).click();
	await expect( hour ).toHaveValue( startingHour );
	await expect( minute ).toHaveValue( startingMinute );
	await expect( hour ).not.toHaveAttribute( 'aria-invalid' );
	await expect( minute ).not.toHaveAttribute( 'aria-invalid' );
	await expect( page.getByText( 'Enter an hour from 0 to 23.' ) ).toHaveCount( 0 );
} );
