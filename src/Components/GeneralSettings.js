import { useState, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	Button,
	Card,
	CardBody,
	Spinner,
	SelectControl,
	ToggleControl,
} from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';

import { useSettings } from '../context/SettingsContext';
import { useInjectedFields } from '../hooks/useModuleFields';
import { SchemaFields } from './SchemaField';
import DashboardSidebarImageControl from './DashboardSidebarImageControl';

// Only offered when Advanced Custom Fields is active on the site.
const ACF_ACTIVE = window.storeSuiteAdmin?.acfActive ?? false;

// The dashboard SEO editors to choose from ({ value, label }, the default
// first). Only offered when Yoast SEO and Rank Math SEO are both active;
// otherwise the sole active plugin is used automatically.
const SEO_PROVIDERS = window.storeSuiteAdmin?.seoProviders ?? [];
const SHOW_SEO_PROVIDER = SEO_PROVIDERS.length > 1;

const isYes = ( value ) => value === 'yes' || value === true;

const GeneralSettings = () => {
	const { settings, isSaving } = useSettings();
	const injected = useInjectedFields( 'general' );

	// The first choice (Yoast) stays the editor until an administrator picks another.
	const [ seoProvider, setSeoProvider ] = useState(
		SEO_PROVIDERS.some(
			( provider ) => provider.value === settings.storesuite_seo_provider
		)
			? settings.storesuite_seo_provider
			: SEO_PROVIDERS[ 0 ]?.value
	);
	const [ pages, setPages ] = useState( [] );
	const [ dashboardPage, setDashboardPage ] = useState(
		settings.storesuite_dashboard_page_id ?? ''
	);
	const [ preventAdminAccess, setPreventAdminAccess ] = useState(
		isYes( settings.storesuite_prevent_admin_access )
	);
	// Defaults to off so reinstalling StoreSuite never wipes store data.
	const [ deleteDataOnUninstall, setDeleteDataOnUninstall ] = useState(
		isYes( settings.storesuite_delete_data_on_uninstall )
	);
	// Defaults to on: an unset value means the integration is enabled.
	const [ acfProductFields, setAcfProductFields ] = useState(
		settings.storesuite_acf_product_fields !== 'no'
	);
	const [ sidebarLogoId, setSidebarLogoId ] = useState(
		parseInt( settings.storesuite_dashboard_sidebar_logo_id, 10 ) || 0
	);
	const [ sidebarIconId, setSidebarIconId ] = useState(
		parseInt( settings.storesuite_dashboard_sidebar_icon_id, 10 ) || 0
	);
	const [ sidebarLogoDarkId, setSidebarLogoDarkId ] = useState(
		parseInt( settings.storesuite_dashboard_sidebar_logo_dark_id, 10 ) || 0
	);
	const [ sidebarIconDarkId, setSidebarIconDarkId ] = useState(
		parseInt( settings.storesuite_dashboard_sidebar_icon_dark_id, 10 ) || 0
	);

	useEffect( () => {
		apiFetch( { path: '/wp/v2/pages?per_page=100&page=1' } )
			.then( ( wpPages ) => {
				setPages( [
					{
						value: '',
						label: __( 'Select dashboard page', 'storesuite' ),
						disabled: true,
					},
					...wpPages.map( ( page ) => ( {
						label: page.title.rendered,
						value: page.id,
					} ) ),
				] );
			} )
			.catch( () => {} );
	}, [] );

	const handleSubmit = async ( event ) => {
		event.preventDefault();
		const data = {
			storesuite_dashboard_page_id: dashboardPage,
			storesuite_prevent_admin_access: preventAdminAccess ? 'yes' : 'no',
			storesuite_delete_data_on_uninstall: deleteDataOnUninstall
				? 'yes'
				: 'no',
			...( SHOW_SEO_PROVIDER && {
				storesuite_seo_provider: seoProvider,
			} ),
			...( ACF_ACTIVE && {
				storesuite_acf_product_fields: acfProductFields ? 'yes' : 'no',
			} ),
			storesuite_dashboard_sidebar_logo_id: sidebarLogoId,
			storesuite_dashboard_sidebar_icon_id: sidebarIconId,
			storesuite_dashboard_sidebar_logo_dark_id: sidebarLogoDarkId,
			storesuite_dashboard_sidebar_icon_dark_id: sidebarIconDarkId,
		};

		await injected.save( data );
	};

	return (
		<div
			className="storesuite-section storesuite-section--narrow"
			id="storesuite-general-settings"
		>
			<form onSubmit={ handleSubmit }>
				<Card className="storesuite-form-header-card">
					<CardBody className="storesuite-form-section-header">
						<h3 className="storesuite-section-title">
							{ __( 'General Settings', 'storesuite' ) }
						</h3>
						<p className="storesuite-section-description">
							{ __(
								'Configure your dashboard page, sidebar branding, and admin area access.',
								'storesuite'
							) }
						</p>
					</CardBody>
				</Card>
				<Card>
					<CardBody className="storesuite-form-section-body">
						<div className="storesuite-settings-group">
							<SelectControl
								label={ __(
									'Select Dashboard Page',
									'storesuite'
								) }
								value={ dashboardPage }
								options={ pages }
								onChange={ setDashboardPage }
								__next40pxDefaultSize
								__nextHasNoMarginBottom
							/>
						</div>
						<DashboardSidebarImageControl
							label={ __(
								'Dashboard sidebar logo',
								'storesuite'
							) }
							help={ __(
								'Shown in the expanded sidebar. If set, the site title is visually hidden but kept for screen readers.',
								'storesuite'
							) }
							darkHelp={ __(
								'Used when the dashboard is in dark mode. If empty, the light mode logo is used.',
								'storesuite'
							) }
							attachmentId={ sidebarLogoId }
							darkAttachmentId={ sidebarLogoDarkId }
							onChange={ setSidebarLogoId }
							onDarkChange={ setSidebarLogoDarkId }
						/>
						<DashboardSidebarImageControl
							label={ __(
								'Dashboard sidebar icon',
								'storesuite'
							) }
							help={ __(
								'Shown in the collapsed (icon-only) sidebar. If empty, the logo is used when collapsed when a logo is set.',
								'storesuite'
							) }
							darkHelp={ __(
								'Used when the dashboard is in dark mode. If empty, the light mode icon is used.',
								'storesuite'
							) }
							attachmentId={ sidebarIconId }
							darkAttachmentId={ sidebarIconDarkId }
							onChange={ setSidebarIconId }
							onDarkChange={ setSidebarIconDarkId }
						/>
						<div className="storesuite-settings-group admin-area-access">
							<ToggleControl
								label={ __(
									'Restrict Admin Area Access',
									'storesuite'
								) }
								help={ __(
									'Prevent shop manager from accessing the wp-admin dashboard area.',
									'storesuite'
								) }
								checked={ preventAdminAccess }
								onChange={ setPreventAdminAccess }
							/>
						</div>
						{ SHOW_SEO_PROVIDER && (
							<div className="storesuite-settings-group seo-provider">
								<SelectControl
									label={ __(
										'Dashboard SEO editor',
										'storesuite'
									) }
									help={ __(
										'Both Yoast SEO and Rank Math SEO are active. Choose whose fields the dashboard product and taxonomy forms edit. Each plugin keeps its own saved values.',
										'storesuite'
									) }
									value={ seoProvider }
									options={ SEO_PROVIDERS }
									onChange={ setSeoProvider }
									__next40pxDefaultSize
									__nextHasNoMarginBottom
								/>
							</div>
						) }
						{ ACF_ACTIVE && (
							<div className="storesuite-settings-group acf-product-fields">
								<ToggleControl
									label={ __(
										'ACF fields on the product form',
										'storesuite'
									) }
									help={ __(
										'Show Advanced Custom Fields field groups assigned to products on the frontend add/edit product form.',
										'storesuite'
									) }
									checked={ acfProductFields }
									onChange={ setAcfProductFields }
								/>
							</div>
						) }
						<SchemaFields fields={ injected } />
						<div className="storesuite-settings-group delete-data-on-uninstall">
							<ToggleControl
								label={ __(
									'Delete all data on uninstall',
									'storesuite'
								) }
								help={ __(
									'Remove StoreSuite tables, module data, staff roles, and settings when the plugin is deleted from WordPress. Leave off to keep your data if you reinstall later.',
									'storesuite'
								) }
								checked={ deleteDataOnUninstall }
								onChange={ setDeleteDataOnUninstall }
							/>
						</div>
						<Button
							variant="primary"
							type="submit"
							isBusy={ isSaving }
							disabled={ isSaving }
						>
							{ isSaving && <Spinner /> }
							{ __( 'Save Changes', 'storesuite' ) }
						</Button>
					</CardBody>
				</Card>
			</form>
		</div>
	);
};

export default GeneralSettings;
