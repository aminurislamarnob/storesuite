/**
 * WordPress dependencies
 */
import { useState, useEffect, useCallback } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	Card,
	CardBody,
	Flex,
	Modal,
	Spinner,
	ToggleControl,
} from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import { useDispatch } from '@wordpress/data';
import { store as noticesStore } from '@wordpress/notices';

/**
 * Internal dependencies
 */
import {
	BookOpenIcon,
	CheckBadgeIcon,
	ExclamationCircleIcon,
	GearIcon,
	PlayCircleIcon,
} from './icons';
import { getSectionIcon } from './sectionIcons';
import {
	MODULES_CHANGED_EVENT,
	MODULES_PATH,
} from '../context/SettingsContext';

const ModulesSettings = () => {
	const [ modules, setModules ] = useState( [] );
	const [ isLoading, setIsLoading ] = useState( true );
	const [ busySlug, setBusySlug ] = useState( null );
	const [ moduleToDeactivate, setModuleToDeactivate ] = useState( null );
	const { createSuccessNotice, createErrorNotice } =
		useDispatch( noticesStore );

	useEffect( () => {
		let cancelled = false;

		apiFetch( { path: MODULES_PATH } )
			.then( ( response ) => {
				if ( ! cancelled ) {
					setModules( Array.isArray( response ) ? response : [] );
				}
			} )
			.catch( ( err ) => {
				if ( ! cancelled ) {
					createErrorNotice( err.message, {
						type: 'snackbar',
						id: 'storesuite-modules-fetch-error',
					} );
				}
			} )
			.finally( () => {
				if ( ! cancelled ) {
					setIsLoading( false );
				}
			} );

		return () => {
			cancelled = true;
		};
	}, [ createErrorNotice ] );

	const toggle = useCallback(
		async ( module ) => {
			const nextActive = ! module.active;
			const action = nextActive ? 'activate' : 'deactivate';

			setBusySlug( module.slug );

			try {
				const updated = await apiFetch( {
					path: `${ MODULES_PATH }/${ module.slug }/${ action }`,
					method: 'POST',
				} );

				setModules( ( current ) =>
					current.map( ( item ) =>
						item.slug === module.slug
							? { ...item, ...updated }
							: item
					)
				);

				// Refresh the top navigation, the Settings sections and the
				// fields modules add to built-in sections, in place.
				window.dispatchEvent(
					new CustomEvent( MODULES_CHANGED_EVENT )
				);

				// Settings are rendered from PHP schemas, so they need no
				// reload. Module screens (`admin_tabs`) ship a script bundle
				// that PHP only enqueues on page load: reload after a brief
				// delay so the snackbar renders and the new tab's route
				// exists (or a removed one stops being linked).
				if ( ( module.admin_tabs?.length ?? 0 ) > 0 ) {
					window.setTimeout( () => window.location.reload(), 600 );
				}

				createSuccessNotice(
					nextActive
						? sprintf(
								// translators: %s is the module name.
								__( '%s activated.', 'storesuite' ),
								module.name
						  )
						: sprintf(
								// translators: %s is the module name.
								__( '%s deactivated.', 'storesuite' ),
								module.name
						  ),
					{
						type: 'snackbar',
						id: `storesuite-module-${ module.slug }`,
						isDismissible: false,
						icon: (
							<CheckBadgeIcon
								style={ {
									width: '24px',
									height: '24px',
									color: 'rgb(16 185 129)',
								} }
							/>
						),
					}
				);
			} catch ( err ) {
				createErrorNotice( err.message, {
					type: 'snackbar',
					id: `storesuite-module-error-${ module.slug }`,
					icon: (
						<ExclamationCircleIcon
							style={ {
								width: '24px',
								height: '24px',
								color: 'rgb(244 63 94)',
							} }
						/>
					),
				} );
			} finally {
				setBusySlug( null );
			}
		},
		[ createSuccessNotice, createErrorNotice ]
	);

	return (
		<div className="storesuite-section" id="storesuite-modules-settings">
			{ moduleToDeactivate && (
				<Modal
					title={ sprintf(
						// translators: %s is the module name.
						__( 'Deactivate %s?', 'storesuite' ),
						moduleToDeactivate.name
					) }
					onRequestClose={ () => setModuleToDeactivate( null ) }
					size="small"
				>
					<p>{ moduleToDeactivate.deactivation_warning }</p>
					<Flex justify="flex-end">
						<Button
							variant="tertiary"
							onClick={ () => setModuleToDeactivate( null ) }
						>
							{ __( 'Cancel', 'storesuite' ) }
						</Button>
						<Button
							variant="primary"
							isDestructive
							onClick={ () => {
								setModuleToDeactivate( null );
								toggle( moduleToDeactivate );
							} }
						>
							{ __( 'Deactivate', 'storesuite' ) }
						</Button>
					</Flex>
				</Modal>
			) }
			<Card className="storesuite-form-header-card">
				<CardBody className="storesuite-form-section-header">
					<h3 className="storesuite-section-title">
						{ __( 'Modules', 'storesuite' ) }
					</h3>
					<p className="storesuite-section-description">
						{ __(
							'Enable optional StoreSuite features. Each module can be turned on or off independently.',
							'storesuite'
						) }
					</p>
				</CardBody>
			</Card>

			{ isLoading && (
				<Card>
					<CardBody className="storesuite-form-section-body">
						<div className="storesuite-loading">
							<Spinner />
						</div>
					</CardBody>
				</Card>
			) }

			{ ! isLoading && modules.length === 0 && (
				<Card>
					<CardBody className="storesuite-form-section-body">
						<p>
							{ __(
								'No modules are installed yet.',
								'storesuite'
							) }
						</p>
					</CardBody>
				</Card>
			) }

			{ ! isLoading && modules.length > 0 && (
				<div className="storesuite-modules-grid">
					{ modules.map( ( module ) => {
						const isBusy = busySlug === module.slug;
						const missing = module.missing_requirements ?? [];
						const isBlocked = missing.length > 0;
						const help = isBlocked
							? sprintf(
									// translators: %s is a comma-separated list of required plugins.
									__(
										'Missing required plugins: %s',
										'storesuite'
									),
									missing.join( ', ' )
							  )
							: undefined;
						const ModuleIcon = getSectionIcon( module.icon );
						return (
							<Card
								key={ module.slug }
								className={ `storesuite-module-card${
									module.active ? ' is-active' : ''
								}` }
							>
								<CardBody className="storesuite-module-card__body">
									<div className="storesuite-module-card__head">
										<div className="storesuite-module-card__icon">
											<ModuleIcon
												aria-hidden="true"
												focusable="false"
											/>
										</div>
										<div className="storesuite-module-card__heading">
											<h4 className="storesuite-module-card__title">
												{ module.name }
											</h4>
											{ module.version && (
												<span className="storesuite-module-card__version">
													{ sprintf(
														// translators: %s is the module version.
														__(
															'v%s',
															'storesuite'
														),
														module.version
													) }
												</span>
											) }
										</div>
										{ ( module.video_url ||
											module.doc_url ) && (
											<div className="storesuite-module-card__resources">
												{ !! module.video_url && (
													<Button
														className="storesuite-module-card__resource-link storesuite-module-card__video-btn"
														href={
															module.video_url
														}
														target="_blank"
														rel="noopener noreferrer"
														icon={
															<PlayCircleIcon />
														}
														label={ sprintf(
															// translators: %s is the module name.
															__(
																'Watch %s video guide',
																'storesuite'
															),
															module.name
														) }
														showTooltip
													/>
												) }
												{ !! module.doc_url && (
													<Button
														className="storesuite-module-card__resource-link storesuite-module-card__doc-btn"
														href={ module.doc_url }
														target="_blank"
														rel="noopener noreferrer"
														icon={
															<BookOpenIcon />
														}
														label={ sprintf(
															// translators: %s is the module name.
															__(
																'Read %s documentation',
																'storesuite'
															),
															module.name
														) }
														showTooltip
													/>
												) }
											</div>
										) }
									</div>

									{ module.description && (
										<p className="storesuite-module-card__description">
											{ module.description }
										</p>
									) }

									<div className="storesuite-module-card__footer">
										<ToggleControl
											label={
												module.active
													? __(
															'Active',
															'storesuite'
													  )
													: __(
															'Inactive',
															'storesuite'
													  )
											}
											checked={ !! module.active }
											disabled={
												isBusy ||
												( isBlocked && ! module.active )
											}
											help={ help }
											onChange={ () => {
												if (
													module.active &&
													module.deactivation_warning
												) {
													setModuleToDeactivate(
														module
													);
												} else {
													toggle( module );
												}
											} }
											__nextHasNoMarginBottom
										/>
										<div className="storesuite-module-card__actions">
											{ isBusy && <Spinner /> }
											{ module.active &&
												module.has_settings &&
												! isBlocked &&
												!! module.settings_route && (
													<Button
														variant="secondary"
														href={ `#${ module.settings_route }` }
														icon={ <GearIcon /> }
														aria-label={ sprintf(
															// translators: %s is the module name.
															__(
																'%s settings',
																'storesuite'
															),
															module.name
														) }
													>
														{ __(
															'Settings',
															'storesuite'
														) }
													</Button>
												) }
										</div>
									</div>
								</CardBody>
							</Card>
						);
					} ) }
				</div>
			) }
		</div>
	);
};

export default ModulesSettings;
