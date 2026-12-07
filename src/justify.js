/**
 * The justified gallery's rows, shared by the page (view.js) and the editor's
 * preview (edit.js).
 *
 * Each picture's ratio is its item's `--videas-tile-own-ratio` (« 1280 / 853 »),
 * which the picture writes once it has loaded; until then, 4:3. A row takes
 * pictures until, stretched to the container's width, it would be no taller
 * than the target height; its height is then the one that fills the width
 * exactly, so every picture of a row has the same height. The last row keeps
 * the target height rather than stretching a lone picture.
 *
 * Without a script, the stylesheet's flex rules give an approximation.
 */

const FALLBACK_RATIO = 4 / 3;

/**
 * Reads an item's picture ratio.
 *
 * @param {HTMLElement} item The gallery's item.
 * @return {number} Width over height.
 */
function ratioOf( item ) {
	const raw = item.style.getPropertyValue( '--videas-tile-own-ratio' );
	const parts = raw.split( '/' ).map( ( n ) => parseFloat( n ) );
	if ( 2 === parts.length && parts[ 0 ] > 0 && parts[ 1 ] > 0 ) {
		return parts[ 0 ] / parts[ 1 ];
	}
	return FALLBACK_RATIO;
}

/**
 * Sizes a justified gallery's items in rows of equal height.
 *
 * @param {HTMLElement} root The gallery (`.videas-widget--justified`).
 */
export function justify( root ) {
	const items = Array.from( root.children ).filter( ( el ) => el.classList.contains( 'videas-widget__item' ) );
	const style = window.getComputedStyle( root );
	const width = root.clientWidth - parseFloat( style.paddingLeft || 0 ) - parseFloat( style.paddingRight || 0 );
	const gap = parseFloat( style.columnGap ) || 0;
	const target = parseFloat( style.getPropertyValue( '--videas-row-height' ) ) || 220;
	if ( ! items.length || width <= 0 ) {
		return;
	}

	const place = ( row, height ) => {
		row.forEach( ( { item, ratio } ) => {
			// A hair under the exact width, or rounding wraps the last one.
			const w = Math.max( 1, ratio * height - 0.02 );
			item.style.flexGrow = '0';
			item.style.flexShrink = '0';
			item.style.flexBasis = w + 'px';
		} );
	};

	let row = [];
	let sum = 0;
	items.forEach( ( item ) => {
		const ratio = ratioOf( item );
		row.push( { item, ratio } );
		sum += ratio;
		const height = ( width - gap * ( row.length - 1 ) ) / sum;
		if ( height <= target ) {
			place( row, height );
			row = [];
			sum = 0;
		}
	} );
	if ( row.length ) {
		place( row, target );
	}
}
