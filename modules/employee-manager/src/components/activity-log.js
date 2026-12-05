import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';
import { fetchActivity } from '../api';
import config from '../config';
import usePagedList from '../hooks/use-paged-list';
import EmptyState from './empty-state';
import Pagination from './pagination';
import TableSkeletonRows from './table-skeleton-rows';

const headings = [
	__( 'When', 'storesuite' ),
	__( 'Employee', 'storesuite' ),
	__( 'Action', 'storesuite' ),
	__( 'Details', 'storesuite' ),
];

/**
 * What the team did, newest first.
 */
export default function ActivityLog() {
	const [ page, setPage ] = useState( 1 );
	const list = usePagedList( {
		load: fetchActivity,
		query: { page },
		perPage: config.logPerPage,
		onPageOutOfRange: setPage,
		failure: __( 'The activity log could not be loaded.', 'storesuite' ),
	} );
	const showRows = list.loaded && ! list.error;

	return (
		<section className="storesuite-team">
			{ ! config.activityLogEnabled && (
				<Notice status="info" isDismissible={ false }>
					{ __(
						'The activity log is turned off, so new actions are not recorded. An administrator can turn it on in StoreSuite → Settings → Team.',
						'storesuite'
					) }
				</Notice>
			) }
			{ list.error && (
				<Notice
					status="error"
					isDismissible={ false }
					actions={ [
						{
							label: __( 'Retry', 'storesuite' ),
							onClick: list.reload,
						},
					] }
				>
					{ list.error }
				</Notice>
			) }
			<div
				className="storesuite-table-responsive"
				aria-busy={ list.loading }
			>
				<table className="my-storesuite-tbl storesuite-list-table">
					<thead>
						<tr>
							{ headings.map( ( label ) => (
								<th key={ label } scope="col">
									{ label }
								</th>
							) ) }
						</tr>
					</thead>
					<tbody>
						{ ! list.loaded && (
							<TableSkeletonRows
								headings={ headings }
								count={ 5 }
							/>
						) }
						{ showRows &&
							list.items.map( ( entry ) => (
								<tr
									key={ entry.id }
									className="storesuite-list-row"
								>
									<td data-title={ headings[ 0 ] }>
										{ entry.created_display }
									</td>
									<td data-title={ headings[ 1 ] }>
										{ entry.user_name }
									</td>
									<td data-title={ headings[ 2 ] }>
										<span className="storesuite-badge">
											{ entry.action_label }
										</span>
									</td>
									<td data-title={ headings[ 3 ] }>
										{ entry.summary }
									</td>
								</tr>
							) ) }
						{ showRows && ! list.loading && ! list.items.length && (
							<EmptyState
								colSpan={ headings.length }
								title={ __( 'No activity yet', 'storesuite' ) }
								description={ __(
									'Product, order and sign-in actions by your team appear here.',
									'storesuite'
								) }
							/>
						) }
					</tbody>
				</table>
			</div>
			{ ! list.error && (
				<Pagination
					loading={ list.loading }
					page={ page }
					perPage={ config.logPerPage }
					total={ list.total }
					onChange={ setPage }
					label={ __( 'Activity log pages', 'storesuite' ) }
					summary={
						! list.loading &&
						sprintf(
							/* translators: %d: number of log entries. */
							_n(
								'%d entry',
								'%d entries',
								list.total,
								'storesuite'
							),
							list.total
						)
					}
				/>
			) }
		</section>
	);
}
