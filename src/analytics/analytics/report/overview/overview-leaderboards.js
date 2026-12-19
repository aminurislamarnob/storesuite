import { Fragment, useState } from '@wordpress/element';
import { Component } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { compose } from '@wordpress/compose';
import { withSelect } from '@wordpress/data';
import { Card, CardBody, CardHeader, SelectControl } from '@wordpress/components';
import { EllipsisMenu, EmptyTable, MenuItem, MenuTitle, TableCard } from '@woocommerce/components';
import { getLeaderboard } from '@woocommerce/data';
import { getHistory, getPersistedQuery } from '@woocommerce/navigation';
import PropTypes from 'prop-types';

import { getAdminSetting } from '../../../utils/admin-settings';
import { getDefaultDateRange } from '../../../utils/date';
import { mapToDashboardRoute } from '../../../utils/helper';
import ReportError from '../../components/report-error';

const HIDDEN_LEADERBOARDS_KEY = 'storesuite_analytics_hidden_leaderboards';
const LEADERBOARD_ROWS_KEY    = 'storesuite_analytics_leaderboard_rows';

function lsGet( key, fallback ) {
	try { return localStorage.getItem( key ) || fallback; } catch { return fallback; }
}

function lsSet( key, value ) {
	try { localStorage.setItem( key, value ); } catch {}
}

function lsParsed( key ) {
	try { return JSON.parse( localStorage.getItem( key ) ) || []; } catch { return []; }
}

function rewriteLeaderboardLinks( html ) {
	if ( ! html || ! html.includes( 'admin.php' ) ) {
		return html;
	}
	const template = document.createElement( 'template' );
	template.innerHTML = html;
	template.content.querySelectorAll( 'a[href]' ).forEach( ( a ) => {
		try {
			const absolute = new URL( a.getAttribute( 'href' ), window.location.href ).href;
			a.setAttribute( 'href', mapToDashboardRoute( absolute ) );
		} catch {}
	} );
	return template.innerHTML;
}

function handleLeaderboardLinkClick( e ) {
	const anchor = e.target.closest( 'a' );
	if ( anchor ) {
		e.preventDefault();
		getHistory().push( anchor.getAttribute( 'href' ) );
	}
}

class LeaderboardTable extends Component {
	getFormattedHeaders() {
		return ( this.props.headers || [] ).map( ( header, i ) => ( {
			isLeftAligned:  i === 0,
			hiddenByDefault: false,
			isSortable:     false,
			key:            header.label,
			label:          header.label,
		} ) );
	}

	getFormattedRows() {
		return ( this.props.rows || [] ).map( ( row ) =>
			row.map( ( column ) => ( {
				display: (
					<span
						dangerouslySetInnerHTML={ { __html: rewriteLeaderboardLinks( column.display ) } }
						onClick={ handleLeaderboardLinkClick }
					/>
				),
				value: column.value,
			} ) )
		);
	}

	render() {
		const { isRequesting, isError, totalRows, title } = this.props;
		const classes = 'storesuite-leaderboard';

		if ( isError ) {
			return <ReportError className={ classes } />;
		}

		const rows = this.getFormattedRows();

		if ( ! isRequesting && rows.length === 0 ) {
			return (
				<Card className={ classes }>
					<CardHeader>
						<h3 className="storesuite-leaderboard__title">{ title }</h3>
					</CardHeader>
					<CardBody>
						<EmptyTable>
							{ __( 'No data recorded for the selected time period.', 'storesuite' ) }
						</EmptyTable>
					</CardBody>
				</Card>
			);
		}

		return (
			<TableCard
				className={ classes }
				headers={ this.getFormattedHeaders() }
				isLoading={ isRequesting }
				rows={ rows }
				rowsPerPage={ totalRows }
				showMenu={ false }
				title={ title }
				totalRows={ totalRows }
			/>
		);
	}
}

LeaderboardTable.defaultProps = {
	headers:      [],
	rows:         [],
	isError:      false,
	isRequesting: false,
};

const ConnectedLeaderboardTable = compose(
	withSelect( ( select, props ) => {
		const { id, query, totalRows } = props;
		const defaultDateRange = getDefaultDateRange( select );

		const leaderboardQuery = {
			id,
			per_page:        totalRows,
			persisted_query: getPersistedQuery( query ),
			query,
			select,
			defaultDateRange: defaultDateRange || 'period=month&compare=previous_year',
		};

		return getLeaderboard( leaderboardQuery );
	} )
)( LeaderboardTable );

export default function OverviewLeaderboards( { query } ) {
	const allLeaderboards = getAdminSetting( 'dataEndpoints', { leaderboards: [] } ).leaderboards || [];

	const [ hiddenLeaderboards, setHiddenLeaderboards ] = useState( () => lsParsed( HIDDEN_LEADERBOARDS_KEY ) );
	const [ rowsPerTable,       setRowsPerTableState   ] = useState( () => parseInt( lsGet( LEADERBOARD_ROWS_KEY, '5' ), 10 ) );

	if ( ! allLeaderboards.length ) {
		return null;
	}

	const toggleLeaderboard = ( id ) => {
		const next = hiddenLeaderboards.includes( id )
			? hiddenLeaderboards.filter( ( l ) => l !== id )
			: [ ...hiddenLeaderboards, id ];
		setHiddenLeaderboards( next );
		lsSet( HIDDEN_LEADERBOARDS_KEY, JSON.stringify( next ) );
	};

	const handleRowsChange = ( value ) => {
		const rows = parseInt( value, 10 );
		setRowsPerTableState( rows );
		lsSet( LEADERBOARD_ROWS_KEY, String( rows ) );
	};

	const visibleLeaderboards = allLeaderboards.filter( ( l ) => ! hiddenLeaderboards.includes( l.id ) );

	return (
		<Fragment>
			<div className="storesuite-overview-section-header">
				<h3>{ __( 'Leaderboards', 'storesuite' ) }</h3>
				<EllipsisMenu
					label={ __( 'Choose which leaderboards to display', 'storesuite' ) }
					renderContent={ () => (
						<Fragment>
							<MenuTitle>{ __( 'Leaderboards', 'storesuite' ) }</MenuTitle>
							{ allLeaderboards.map( ( leaderboard ) => (
								<MenuItem
									key={ leaderboard.id }
									checked={ ! hiddenLeaderboards.includes( leaderboard.id ) }
									isCheckbox
									isClickable
									onInvoke={ () => toggleLeaderboard( leaderboard.id ) }
								>
									{ leaderboard.label }
								</MenuItem>
							) ) }
							<MenuItem>
								<SelectControl
									label={ __( 'Rows per table', 'storesuite' ) }
									value={ String( rowsPerTable ) }
									options={ [ 5, 10, 15, 20, 25 ].map( ( n ) => ( { value: String( n ), label: String( n ) } ) ) }
									onChange={ handleRowsChange }
									__next40pxDefaultSize
									__nextHasNoMarginBottom
								/>
							</MenuItem>
						</Fragment>
					) }
				/>
			</div>

			{ visibleLeaderboards.length > 0 ? (
				<div className="storesuite-overview-leaderboards-grid">
					{ visibleLeaderboards.map( ( leaderboard ) => (
						<ConnectedLeaderboardTable
							key={ leaderboard.id }
							id={ leaderboard.id }
							title={ leaderboard.label }
							headers={ leaderboard.headers }
							query={ query }
							totalRows={ rowsPerTable }
						/>
					) ) }
				</div>
			) : (
				<p className="storesuite-overview-empty-notice">
					{ __( 'No leaderboards selected. Use the menu above to choose which leaderboards to display.', 'storesuite' ) }
				</p>
			) }
		</Fragment>
	);
}

OverviewLeaderboards.propTypes = {
	query: PropTypes.object.isRequired,
};
