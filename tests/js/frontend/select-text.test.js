/**
 * Labels of the dashboard's search boxes.
 */
describe( 'search box labels', () => {
	let SelectText;

	beforeAll( () => {
		require( '../../../assets/frontend/select-text.js' );
		SelectText = window.StoreSuiteSelectText;
	} );

	it( 'shows the characters of HTML entities', () => {
		expect( SelectText.toText( 'Ada (#7 &ndash; ada@example.test)' ) ).toBe(
			'Ada (#7 – ada@example.test)'
		);
		expect( SelectText.escapeMarkup( 'Salt &amp; Pepper' ) ).toBe(
			'Salt &amp; Pepper'
		);
		expect( SelectText.escapeMarkup( 'Salt & Pepper' ) ).toBe(
			'Salt &amp; Pepper'
		);
	} );

	it( 'never returns markup', () => {
		for ( const label of [
			'Mug <img src="x" onerror="1">',
			'Mug &lt;img src="x" onerror="1"&gt;',
			'Mug </template><script>1</script>',
		] ) {
			const box = document.createElement( 'div' );
			box.innerHTML = SelectText.escapeMarkup( label );
			expect( box.children ).toHaveLength( 0 );
			expect( box.textContent ).toContain( 'Mug' );
		}
	} );

	it( 'leaves elements SelectWoo built alone', () => {
		const element = document.createElement( 'span' );
		expect( SelectText.escapeMarkup( element ) ).toBe( element );
	} );

	it( 'puts a chosen product in a table cell as text', () => {
		const cell = SelectText.createCell( '12', 'Mug &lt;b&gt; (#12)' );
		expect( cell.dataset.id ).toBe( '12' );
		expect( cell.textContent ).toBe( 'Mug <b> (#12)' );
		expect( cell.children ).toHaveLength( 0 );
	} );
} );
