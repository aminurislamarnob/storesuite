/**
 * EmptyState — centered illustration + heading + subtext, matching the
 * dashboard's shared "not found" empty state (templates/not-found.php).
 * The illustration, with the Inventory icon, is the markup of
 * templates/not-found-image.php, which the PHP enqueue provides.
 */

const ILLUSTRATION = ( window.StoreSuiteInventory || {} ).emptyImage || '';

export function EmptyState( { title, description } ) {
	return (
		<div className="ss:flex ss:flex-col ss:items-center ss:justify-center ss:py-16 ss:text-center">
			{ /* eslint-disable-next-line react/no-danger */ }
			<div
				className="ss:mb-[30px]"
				dangerouslySetInnerHTML={ { __html: ILLUSTRATION } }
			/>
			<div className="ss:mb-[10px] ss:text-[22px] ss:font-medium ss:capitalize ss:leading-tight ss:text-foreground">
				{ title }
			</div>
			{ description && (
				<div className="ss:text-sm ss:text-muted-foreground">
					{ description }
				</div>
			) }
		</div>
	);
}
