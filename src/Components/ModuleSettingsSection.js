/**
 * WordPress dependencies
 */
import { __, sprintf } from '@wordpress/i18n';
import { Button, Card, CardBody, Spinner } from '@wordpress/components';
import { createInterpolateElement } from '@wordpress/element';

/**
 * External dependencies
 */
import { Navigate, useParams } from 'react-router-dom';

/**
 * Internal dependencies
 */
import { useSettings } from '../context/SettingsContext';
import { useModuleFields } from '../hooks/useModuleFields';
import { SchemaFields } from './SchemaField';

/**
 * Header card + body card, the frame every Settings section uses. With
 * `onSubmit` both cards sit inside a form.
 *
 * @param {Object}   props
 * @param {string}   props.id          Section element ID.
 * @param {string}   props.title       Header heading.
 * @param {Element}  props.description Header subtitle.
 * @param {Function} [props.onSubmit]  Form submit handler.
 * @param {Element}  props.children    Body content.
 */
const SectionFrame = ( { id, title, description, onSubmit, children } ) => {
	const cards = (
		<>
			<Card className="storesuite-form-header-card">
				<CardBody className="storesuite-form-section-header">
					<h3 className="storesuite-section-title">{ title }</h3>
					{ !! description && (
						<p className="storesuite-section-description">
							{ description }
						</p>
					) }
				</CardBody>
			</Card>
			<Card>
				<CardBody className="storesuite-form-section-body">
					{ children }
				</CardBody>
			</Card>
		</>
	);

	return (
		<div
			className="storesuite-section storesuite-section--narrow"
			id={ id }
		>
			{ onSubmit ? <form onSubmit={ onSubmit }>{ cards }</form> : cards }
		</div>
	);
};

/**
 * The form of a module or integration section, rendered from the field
 * schema the registry sends. Values save through the module's own storage.
 *
 * @param {Object} props
 * @param {Object} props.section Section from `module_sections`.
 */
const SectionForm = ( { section } ) => {
	const { isSaving } = useSettings();
	const fields = useModuleFields( section.fields );

	const handleSubmit = ( event ) => {
		event.preventDefault();
		fields.save();
	};

	return (
		<SectionFrame
			id={ `storesuite-module-settings-${ section.slug }` }
			title={ section.title }
			description={ section.description }
			onSubmit={ handleSubmit }
		>
			<SchemaFields fields={ fields } />
			<Button
				variant="primary"
				type="submit"
				isBusy={ isSaving }
				disabled={ isSaving }
			>
				{ isSaving && <Spinner /> }
				{ __( 'Save Changes', 'storesuite' ) }
			</Button>
		</SectionFrame>
	);
};

/**
 * Shown for a known module with settings that is turned off or missing a
 * required plugin. Its saved settings stay in the database meanwhile.
 *
 * @param {Object} props
 * @param {Object} props.module Module from `/storesuite/v1/modules`.
 */
const InactiveModule = ( { module } ) => {
	const missing = module.missing_requirements ?? [];

	return (
		<SectionFrame
			id="storesuite-module-settings-inactive"
			title={ sprintf(
				/* translators: %s: module name */
				__( '%s is not active', 'storesuite' ),
				module.name
			) }
			description={ __(
				'Its settings appear here once the module is active. Settings you saved before are kept.',
				'storesuite'
			) }
		>
			<p>
				{ missing.length > 0
					? sprintf(
							/* translators: 1: module name, 2: comma-separated list of required plugins */
							__(
								'%1$s needs these plugins to be active: %2$s. Activate them, then turn the module on in Modules.',
								'storesuite'
							),
							module.name,
							missing.join( ', ' )
					  )
					: sprintf(
							/* translators: %s: module name */
							__(
								'Turn on %s in Modules to edit its settings.',
								'storesuite'
							),
							module.name
					  ) }
			</p>
			<Button variant="primary" href="#/modules">
				{ __( 'Go to Modules', 'storesuite' ) }
			</Button>
		</SectionFrame>
	);
};

/**
 * Shown for a slug no module or integration registers settings under.
 *
 * @param {Object} props
 * @param {string} props.slug Requested section slug.
 */
const SectionNotFound = ( { slug } ) => (
	<SectionFrame
		id="storesuite-module-settings-not-found"
		title={ __( 'Settings section not found', 'storesuite' ) }
		description={ __(
			'No module or integration has settings at this address.',
			'storesuite'
		) }
	>
		<p>
			{ createInterpolateElement(
				__(
					'There is nothing to configure at <path />. Check the address, or find the module on the Modules screen.',
					'storesuite'
				),
				{ path: <code>{ `/settings/${ slug }` }</code> }
			) }
		</p>
		<div className="storesuite-button-row">
			<Button variant="primary" href="#/settings/general">
				{ __( 'General settings', 'storesuite' ) }
			</Button>
			<Button variant="secondary" href="#/modules">
				{ __( 'Go to Modules', 'storesuite' ) }
			</Button>
		</div>
	</SectionFrame>
);

/**
 * `#/settings/:slug` — a module or integration section from the settings
 * registry, or the reason it is unavailable.
 */
const ModuleSettingsSection = () => {
	const { slug } = useParams();
	const { registry, modules, isLoading } = useSettings();

	if ( isLoading ) {
		return (
			<div className="storesuite-loading">
				<Spinner />
			</div>
		);
	}

	const section = registry.module_sections.find(
		( item ) => item.slug === slug
	);

	if ( section ) {
		return <SectionForm key={ section.slug } section={ section } />;
	}

	const module = modules.find( ( item ) => item.slug === slug );

	if ( module?.has_settings ) {
		const isRunnable =
			module.active && ( module.missing_requirements ?? [] ).length === 0;

		if ( ! isRunnable ) {
			return <InactiveModule module={ module } />;
		}

		// A module whose fields all live in a built-in section.
		if (
			module.settings_route &&
			module.settings_route !== `/settings/${ slug }`
		) {
			return <Navigate to={ module.settings_route } replace />;
		}
	}

	return <SectionNotFound slug={ slug } />;
};

export default ModuleSettingsSection;
