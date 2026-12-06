/**
 * Internal dependencies
 */
import {
	ArchiveBoxIcon,
	DocumentTextIcon,
	PuzzlePieceIcon,
	StarIcon,
	UserGroupIcon,
	UsersIcon,
} from './icons';

/**
 * Icon keys a module names in `Module::get_icon()` (its Modules card and
 * Settings section) or an integration names in its Settings section
 * metadata, mapped to heroicons. Add a key here (and its icon to
 * `icons.js`) when a module needs a new one.
 */
const SECTION_ICONS = {
	puzzle: PuzzlePieceIcon,
	users: UsersIcon,
	team: UserGroupIcon,
	inventory: ArchiveBoxIcon,
	archive: ArchiveBoxIcon,
	document: DocumentTextIcon,
	reviews: StarIcon,
};

/**
 * Heroicon component for a section icon key; unknown keys get the puzzle.
 *
 * @param {string} key Icon key.
 * @return {Function} Icon component.
 */
export const getSectionIcon = ( key ) =>
	SECTION_ICONS[ key ] ?? PuzzlePieceIcon;
