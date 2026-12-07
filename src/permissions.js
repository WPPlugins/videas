/**
 * The permissions of the site's Videas key, and what the editor says when an
 * action needs one the key does not hold.
 *
 * The human approving the connection may leave a permission out; the plugin
 * stores what the key holds and `/videas/v1/settings` answers it. An action
 * whose permission is missing is not offered, and the proxy words Videas' own
 * refusal with the same sentences (`Videas_Settings::missing_permission_message`).
 */
import { __, sprintf } from '@wordpress/i18n';

/** Browsing the library. */
export const READ = 'assets.library.read';
/** Inserting a media: what is inserted is its default embed. */
export const EMBED = 'assets.library.embed';
/** Uploading from the editor. */
export const UPLOAD = 'assets.library.upload';

/**
 * Whether the key holds a permission. Anything but a list is a scope the
 * editor does not know yet, which holds everything: Videas still refuses what
 * the key lacks, and the proxy words that refusal.
 *
 * @param {?Array<string>} permissions What the key holds.
 * @param {string}         permission  The permission an action needs.
 * @return {boolean} Whether to offer the action.
 */
export function holds( permissions, permission ) {
	return ! Array.isArray( permissions ) || permissions.includes( permission );
}

/**
 * The sentence for an action whose permission the key lacks: which action,
 * and how an administrator grants it.
 *
 * @param {string} permission One of the three permissions above.
 * @return {string} The sentence; empty for any other permission.
 */
export function missingMessage( permission ) {
	switch ( permission ) {
		case READ:
			return sprintf(
				/* translators: %s: the permission's key, assets.library.read. */
				__( 'This site’s Videas connection does not allow browsing the media library (%s). An administrator can grant it: disconnect in the Videas settings, then connect again and keep that permission checked.', 'videas' ),
				permission
			);
		case EMBED:
			return sprintf(
				/* translators: %s: the permission's key, assets.library.embed. */
				__( 'This site’s Videas connection does not allow inserting media (%s). An administrator can grant it: disconnect in the Videas settings, then connect again and keep that permission checked.', 'videas' ),
				permission
			);
		case UPLOAD:
			return sprintf(
				/* translators: %s: the permission's key, assets.library.upload. */
				__( 'This site’s Videas connection does not allow uploading media (%s). An administrator can grant it: disconnect in the Videas settings, then connect again and keep that permission checked.', 'videas' ),
				permission
			);
		default:
			return '';
	}
}
