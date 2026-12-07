/**
 * Formatages partagés par le sélecteur de médiathèque et le bloc.
 */

/**
 * Met une durée en secondes sous forme lisible (« 3:07 », « 1:02:45 »).
 *
 * @param {number|null|undefined} seconds Durée en secondes.
 * @return {string} Durée formatée, ou chaîne vide si inconnue.
 */
export function formatDuration( seconds ) {
	if ( seconds === null || seconds === undefined ) {
		return '';
	}
	const total = Math.round( seconds );
	const hours = Math.floor( total / 3600 );
	const minutes = Math.floor( ( total % 3600 ) / 60 );
	const rest = total % 60;
	const pad = ( n ) => String( n ).padStart( 2, '0' );
	return hours > 0
		? `${ hours }:${ pad( minutes ) }:${ pad( rest ) }`
		: `${ minutes }:${ pad( rest ) }`;
}
