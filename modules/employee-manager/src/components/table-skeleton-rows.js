/**
 * Placeholder rows while a table loads.
 *
 * @param {Object}   props
 * @param {string[]} props.headings Column labels.
 * @param {number}   props.count    Number of rows.
 */
export default function TableSkeletonRows( { headings, count } ) {
	return Array.from( { length: count }, ( _, index ) => (
		<tr
			aria-hidden="true"
			key={ index }
			className="storesuite-list-row storesuite-team-placeholder"
		>
			{ headings.map( ( label ) => (
				<td key={ label } data-title={ label }>
					<span className="storesuite-skeleton" />
				</td>
			) ) }
		</tr>
	) );
}
