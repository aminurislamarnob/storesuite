/**
 * Internal dependencies
 */
import {
	ArchiveBoxIcon,
	DocumentTextIcon,
	PuzzlePieceIcon,
	UsersIcon,
} from './icons';

/**
 * Icon keys a module or integration can name in its Settings section
 * metadata (`Module::get_settings_section()`), mapped to heroicons. Add a
 * key here (and its icon to `icons.js`) when a section needs a new one.
 */
const SECTION_ICONS = {
	puzzle: PuzzlePieceIcon,
	users: UsersIcon,
	inventory: ArchiveBoxIcon,
	archive: ArchiveBoxIcon,
	document: DocumentTextIcon,
};

/**
 * Heroicon component for a section icon key; unknown keys get the puzzle.
 *
 * @param {string} key Icon key.
 * @return {Function} Icon component.
 */
export const getSectionIcon = ( key ) =>
	SECTION_ICONS[ key ] ?? PuzzlePieceIcon;
