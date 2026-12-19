import { __, sprintf } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';
import { useLocation, useSearchParams } from 'react-router-dom';
// eslint-disable-next-line import/no-unresolved -- webpack alias to src/Components.
import { settleAfterNavigation } from '@storesuite/components/InPlaceViews';
import useRoles from '../hooks/use-roles';
import { userCan } from '../permissions';
import RoleForm from './role-form';
import RoleManager from './role-manager';

function RoleEditor( { editor, onSave, onCancel } ) {
	const creating = editor === 'new';
	const allowed = userCan( 'roles', creating ? 'create' : 'edit' );
	const { roles, loading, error, reload } = useRoles( allowed && ! creating );
	const role = roles.find(
		( item ) => item.slug === editor && item.is_custom
	);
	let content;

	if ( ! allowed ) {
		content = __(
			'You do not have permission to change this role.',
			'storesuite'
		);
	} else if ( loading ) {
		content = <p role="status">{ __( 'Loading role…', 'storesuite' ) }</p>;
	} else if ( error ) {
		content = error;
	} else if ( creating || role ) {
		return (
			<section className="storesuite-team">
				<RoleForm
					role={ role }
					onSave={ onSave }
					onCancel={ onCancel }
				/>
			</section>
		);
	} else {
		content = __( 'This custom role is unavailable.', 'storesuite' );
	}

	return (
		<section className="storesuite-team" aria-busy={ loading }>
			{ loading ? (
				content
			) : (
				<Notice
					status="error"
					isDismissible={ false }
					actions={
						error
							? [
									{
										label: __( 'Retry', 'storesuite' ),
										onClick: reload,
									},
								]
							: []
					}
				>
					{ content }
				</Notice>
			) }
			<button
				type="button"
				className="my-storesuite-button my-storesuite-button-light"
				onClick={ onCancel }
			>
				{ __( 'Back to roles', 'storesuite' ) }
			</button>
		</section>
	);
}

/** The Roles list and its add/edit page share a dashboard endpoint. */
export default function Roles() {
	const [ search, setSearch ] = useSearchParams();
	const { state } = useLocation();
	const editor = search.get( 'role_editor' );
	const type = search.get( 'role_type' );
	const roleType = type === 'custom' || type === 'predefined' ? type : '';
	const listSearch = new URLSearchParams( search );
	listSearch.delete( 'role_editor' );

	function editorUrl( slug ) {
		const params = new URLSearchParams( listSearch );
		params.set( 'role_editor', slug );
		return `?${ params }`;
	}

	function changeFilter( value ) {
		if ( value ) {
			listSearch.set( 'role_type', value );
		} else {
			listSearch.delete( 'role_type' );
		}
		setSearch( listSearch, { replace: true } );
	}

	function returnToList( message = '' ) {
		if ( message && roleType === 'predefined' ) {
			listSearch.set( 'role_type', 'custom' );
		}
		settleAfterNavigation();
		setSearch( listSearch, {
			replace: true,
			state: { roleNotice: message },
		} );
	}

	function roleSaved( saved, created ) {
		const message = created
			? sprintf(
					/* translators: %s: role name. */
					__( 'The %s role was added.', 'storesuite' ),
					saved.label
				)
			: sprintf(
					/* translators: %s: role name. */
					__( 'The %s role was updated.', 'storesuite' ),
					saved.label
				);
		returnToList( message );
	}

	if ( editor ) {
		return (
			<RoleEditor
				key={ editor }
				editor={ editor }
				onCancel={ () => returnToList() }
				onSave={ roleSaved }
			/>
		);
	}

	return (
		<RoleManager
			roleType={ roleType }
			onFilter={ changeFilter }
			editorUrl={ editorUrl }
			savedNotice={ state?.roleNotice }
		/>
	);
}
