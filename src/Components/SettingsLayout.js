/**
 * WordPress dependencies
 */
import { SelectControl } from '@wordpress/components';
import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * External dependencies
 */
import { NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom';

/**
 * Internal dependencies
 */
import { useSettings } from '../context/SettingsContext';
import CORE_SECTIONS from './coreSections';
import { getSectionIcon } from './sectionIcons';

/**
 * Two-column Settings shell: a vertical section menu (>= 782px) or a section
 * dropdown (< 782px) next to the active section's form. Active modules'
 * sections follow the built-in ones in a single list.
 */
const SettingsLayout = () => {
	const { registry } = useSettings();
	const { pathname } = useLocation();
	const navigate = useNavigate();
	const currentPath = pathname.replace( /\/+$/, '' );

	const sections = useMemo(
		() => [
			...CORE_SECTIONS.map( ( { slug, label, icon } ) => ( {
				to: `/settings/${ slug }`,
				label,
				icon,
			} ) ),
			...registry.module_sections.map( ( section ) => ( {
				to: `/settings/${ section.slug }`,
				label: section.label,
				icon: getSectionIcon( section.icon ),
			} ) ),
		],
		[ registry.module_sections ]
	);

	const options = sections.map( ( { to, label } ) => ( {
		value: to,
		label,
	} ) );

	if ( ! options.some( ( { value } ) => value === currentPath ) ) {
		options.unshift( {
			value: currentPath,
			label: __( 'Select a settings section', 'storesuite' ),
			disabled: true,
		} );
	}

	return (
		<div className="storesuite-settings-layout">
			<nav
				className="storesuite-settings-nav"
				aria-label={ __( 'StoreSuite settings', 'storesuite' ) }
			>
				{ sections.map( ( { to, label, icon: Icon } ) => (
					<NavLink key={ to } to={ to } end>
						<Icon aria-hidden="true" focusable="false" />
						<span>{ label }</span>
					</NavLink>
				) ) }
			</nav>
			<div className="storesuite-settings-switcher">
				<SelectControl
					label={ __( 'Settings section', 'storesuite' ) }
					value={ currentPath }
					options={ options }
					onChange={ ( to ) => navigate( to ) }
					__next40pxDefaultSize
					__nextHasNoMarginBottom
				/>
			</div>
			<div className="storesuite-settings-content">
				<Outlet />
			</div>
		</div>
	);
};

export default SettingsLayout;
