/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import AISettings from './AISettings';
import ColorsSettings from './ColorsSettings';
import GeneralSettings from './GeneralSettings';
import NotificationsSettings from './NotificationsSettings';
import PaginationSettings from './PaginationSettings';
import {
	BellIcon,
	CodeBracketSquareIcon,
	GearIcon,
	PaletteIcon,
	SparklesIcon,
} from './icons';

/**
 * The built-in Settings sections, in sidebar order. The sidebar, the
 * `#/settings/{slug}` routes and the redirects from the old addresses
 * (`legacyPath`) are all built from this list.
 */
const CORE_SECTIONS = [
	{
		slug: 'general',
		label: __( 'General', 'storesuite' ),
		icon: GearIcon,
		Screen: GeneralSettings,
	},
	{
		slug: 'appearance',
		label: __( 'Appearance', 'storesuite' ),
		icon: PaletteIcon,
		Screen: ColorsSettings,
		legacyPath: 'appearance-settings',
	},
	{
		slug: 'pagination',
		label: __( 'Pagination', 'storesuite' ),
		icon: CodeBracketSquareIcon,
		Screen: PaginationSettings,
		legacyPath: 'pagination-settings',
	},
	{
		slug: 'ai',
		label: __( 'AI', 'storesuite' ),
		icon: SparklesIcon,
		Screen: AISettings,
		legacyPath: 'ai-settings',
	},
	{
		slug: 'notifications',
		label: __( 'Notifications', 'storesuite' ),
		icon: BellIcon,
		Screen: NotificationsSettings,
		legacyPath: 'notifications-settings',
	},
];

export default CORE_SECTIONS;
