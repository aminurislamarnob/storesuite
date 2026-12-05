/**
 * The dashboard's empty-state block, spanning a table row.
 *
 * @param {Object} props
 * @param {string} props.title       Heading.
 * @param {string} props.description One-line explanation.
 * @param {number} props.colSpan     Columns in the table.
 */
export default function EmptyState( { title, description, colSpan } ) {
	return (
		<tr>
			<td colSpan={ colSpan }>
				<div className="storesuite-no-data-found storesuite-team-empty">
					<h2>{ title }</h2>
					<p>{ description }</p>
				</div>
			</td>
		</tr>
	);
}
