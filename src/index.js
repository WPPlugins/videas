/**
 * Enregistrement du bloc « Videas » (bloc dynamique : rendu public côté PHP).
 */
import { registerBlockType } from '@wordpress/blocks';

import metadata from './block.json';
import Edit from './edit';
import { VideasGlyph } from './brand';
import './style.scss';
import './editor.scss';

registerBlockType( metadata.name, {
	// Videas' « v. » in place of block.json's dashicon, which only names a fallback.
	icon: <VideasGlyph />,
	edit: Edit,
	// Rendu dynamique côté serveur (Videas_Render::render_block) → save vide.
	save: () => null,
} );
