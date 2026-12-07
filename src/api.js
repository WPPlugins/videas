/**
 * Reads from the plugin's REST proxy, one request per path while it is in
 * flight.
 *
 * The block editor renders in React's StrictMode, which in a development
 * build — what WordPress loads under `SCRIPT_DEBUG` — mounts every component
 * twice, running each effect, its cleanup, then the effect again: every read
 * an effect starts on mount would leave twice. A second ask for a path whose
 * answer is still pending gets that answer instead, so the editor sends one
 * request either way; each effect still drops an answer it no longer wants.
 * Nothing is cached: once answered, the next ask is a new request.
 */
import apiFetch from '@wordpress/api-fetch';

const inFlight = new Map();

/**
 * A GET of the proxy, shared with any identical one still in flight.
 *
 * @param {string} path The proxy path, query included.
 * @return {Promise<*>} The decoded answer.
 */
export function getShared( path ) {
	let pending = inFlight.get( path );
	if ( ! pending ) {
		pending = apiFetch( { path } ).finally( () => inFlight.delete( path ) );
		inFlight.set( path, pending );
	}
	return pending;
}
