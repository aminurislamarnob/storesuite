import { __ } from '@wordpress/i18n';
import { useMemo } from '@wordpress/element';
import {
	Button,
	Spinner,
	Card,
	CardBody,
	SnackbarList,
} from '@wordpress/components';
import { NavLink, Outlet } from 'react-router-dom';
import { useSelect, useDispatch } from '@wordpress/data';
import { store as noticesStore } from '@wordpress/notices';

import { useSettings } from '../context/SettingsContext';
import { ClockIcon, GearIcon, PuzzlePieceIcon, Squares2X2Icon } from './icons';
import SettingsHeader from './SettingsHeader';

const SKELETON_WIDTHS = [ 96, 88, 104 ];

const Layout = () => {
	const { isLoading, modules } = useSettings();

	const notices = useSelect( ( select ) =>
		select( noticesStore ).getNotices()
	);
	const { removeNotice } = useDispatch( noticesStore );
	const snackbarNotices = notices.filter(
		( notice ) => notice.type === 'snackbar'
	);

	// Custom React screens of active modules get their own top-level tab;
	// blocked modules report no tabs.
	const moduleTabs = useMemo(
		() =>
			modules
				.filter(
					( module ) =>
						module.active && Array.isArray( module.admin_tabs )
				)
				.flatMap( ( module ) =>
					module.admin_tabs.map( ( tab ) => ( {
						to: tab.to,
						label: tab.label,
						icon: PuzzlePieceIcon,
					} ) )
				),
		[ modules ]
	);

	const tabs = [
		{
			to: '/settings',
			icon: GearIcon,
			label: __( 'Settings', 'storesuite' ),
		},
		...moduleTabs,
		{
			to: '/modules',
			icon: PuzzlePieceIcon,
			label: __( 'Modules', 'storesuite' ),
		},
		{
			to: '/changelog',
			icon: ClockIcon,
			label: __( 'Changelog', 'storesuite' ),
		},
	];

	return (
		<div className="storesuite-admin-app">
			<SettingsHeader
				icon={ Squares2X2Icon }
				logo={ window.storeSuiteAdmin?.logoUrl }
				title={ __( 'StoreSuite', 'storesuite' ) }
				subTitle={ __(
					'Configure your frontend dashboard pages, appearance, and pagination.',
					'storesuite'
				) }
				actions={
					<>
						<Button
							variant="secondary"
							href="https://storesuite.dev/docs/"
							target="_blank"
							rel="noreferrer"
						>
							{ __( 'Documentation', 'storesuite' ) }
						</Button>
						<Button
							variant="primary"
							href="https://buymeacoffee.com/aiarnob"
							target="_blank"
							rel="noreferrer"
						>
							{ __( 'Support Me', 'storesuite' ) }
						</Button>
					</>
				}
			/>

			<main className="storesuite-main-content storesuite-setting-wrapper">
				<div className="storesuite-content-body">
					{ isLoading ? (
						<>
							<div
								className="storesuite-hash-nav"
								aria-hidden="true"
							>
								{ SKELETON_WIDTHS.map( ( width ) => (
									<div
										key={ width }
										className="storesuite-skeleton-tab"
										style={ { width: `${ width }px` } }
									/>
								) ) }
							</div>
							<div className="storesuite-section">
								<Card>
									<CardBody className="storesuite-form-section-body">
										<div className="storesuite-loading">
											<Spinner />
										</div>
									</CardBody>
								</Card>
							</div>
						</>
					) : (
						<>
							<nav
								className="storesuite-hash-nav"
								aria-label={ __( 'StoreSuite', 'storesuite' ) }
							>
								{ tabs.map( ( { to, icon: Icon, label } ) => (
									<NavLink
										key={ to }
										to={ to }
										className={ ( { isActive } ) =>
											isActive ? 'is-active' : ''
										}
									>
										<Icon
											aria-hidden="true"
											focusable="false"
										/>
										{ label }
									</NavLink>
								) ) }
							</nav>
							<Outlet />
						</>
					) }
				</div>
			</main>

			<SnackbarList
				notices={ snackbarNotices }
				className="components-editor-notices__snackbar"
				onRemove={ removeNotice }
			/>
		</div>
	);
};

export default Layout;
