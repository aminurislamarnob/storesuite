export default function TableSkeletonRows( { headings, count, rowClass } ) {
	return Array.from( { length: count }, ( _, index ) => (
		<tr
			aria-hidden="true"
			key={ index }
			className={ `storesuite-list-row storesuite-crm-table-placeholder ${ rowClass }` }
		>
			{ headings.map( ( label ) => (
				<td key={ label } data-title={ label }>
					<span className="storesuite-skeleton" />
				</td>
			) ) }
		</tr>
	) );
}
