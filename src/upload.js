/**
 * Sends a file to Videas straight from the browser.
 *
 * The plugin's server opens the upload (`POST /videas/v1/uploads`, which holds
 * the key) and answers an `upload_url` and a token scoped to that one upload;
 * the bytes then go from the browser to that address and never through PHP —
 * a large file would otherwise sit in the server's memory.
 *
 * A file up to `max_put_bytes` is one `PUT`; a larger one is sent in tus 1.0
 * chunks of at most that size, each sent again a few times when the network
 * or the server fails it, from where the server says it stands.
 *
 * Videas creates the asset when the upload opens, `uploading`. When the
 * transfer fails for good, the upload is given up through the plugin's server
 * (`DELETE /videas/v1/uploads/{id}`), so the asset ends `error` at once rather
 * than staying `uploading` until the upload expires. That call goes through
 * PHP, not `upload_url`, so it works when the upload address is what failed.
 */
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';

// tus chunks are capped at 50 MiB by the server, and by `max_put_bytes`.
const MAX_CHUNK = 50 * 1024 * 1024;

// A chunk the network or the server failed is sent again this many times —
// the count starting over once a chunk lands —, after these waits, or after
// the `Retry-After` the server gives, up to the last one. The upload address
// is cross-origin: the browser shows `Retry-After` only when the edge lists it
// in `Access-Control-Expose-Headers`, and these waits stand in otherwise.
const RETRY_WAITS_MS = [ 1000, 3000, 9000 ];
const MAX_WAIT_MS = 30 * 1000;

// Answers to a chunk that say to send it again: a chunk that took too long
// (408), an offset that is not the server's (409, which carries the right
// one), too many requests (429), and the server failing (5xx). Anything else
// — a token refused, an upload gone, a file too large, the credit spent — is
// final.
const RETRYABLE = [ 408, 409, 429, 500, 502, 503, 504 ];

/**
 * The error a refused request ends the upload on.
 *
 * @param {Response} response The failed answer.
 * @return {Error} The error.
 */
function refused( response ) {
	return new Error( `${ __( 'Upload failed.', 'videas' ) } (${ response.status })` );
}

/**
 * The error a request that got no answer ends the upload on.
 *
 * @return {Error} The error.
 */
function unreachable() {
	return new Error( __( 'Upload failed: the file could not be sent to Videas. Check the connection, then try again.', 'videas' ) );
}

/**
 * Sends a request to the upload address, answering null when the network
 * gives no answer — a dropped connection, or a refused CORS preflight.
 *
 * @param {string} url  The upload address.
 * @param {Object} init `fetch` options.
 * @return {Promise<?Response>} The answer, or null.
 */
async function send( url, init ) {
	try {
		return await fetch( url, init );
	} catch ( e ) {
		return null;
	}
}

/**
 * A count header — bytes or seconds —, or null when it is missing or not a
 * number.
 *
 * @param {?Response} response An answer.
 * @param {string}    name     The header.
 * @return {?number} The count.
 */
function countHeader( response, name ) {
	const value = response ? parseInt( response.headers.get( name ), 10 ) : NaN;
	return Number.isFinite( value ) && value >= 0 ? value : null;
}

/**
 * How long to wait before sending a failed chunk again.
 *
 * @param {?Response} response The failed answer, null when there was none.
 * @param {number}    attempt  How many times this chunk has failed, from 1.
 * @return {number} Milliseconds.
 */
function waitBefore( response, attempt ) {
	const seconds = countHeader( response, 'Retry-After' );
	const fallback = RETRY_WAITS_MS[ Math.min( attempt, RETRY_WAITS_MS.length ) - 1 ];
	return Math.min( MAX_WAIT_MS, null !== seconds ? seconds * 1000 : fallback );
}

const sleep = ( ms ) => new Promise( ( resolve ) => setTimeout( resolve, ms ) );

/**
 * Sends a file whole, in one `PUT`.
 *
 * @param {File}   file    The file.
 * @param {Object} upload  The opened upload.
 * @param {Object} headers The token header.
 */
async function sendWhole( file, upload, headers ) {
	const response = await send( upload.upload_url, { method: 'PUT', headers, body: file } );
	if ( ! response ) {
		throw unreachable();
	}
	if ( ! response.ok ) {
		throw refused( response );
	}
}

/**
 * Sends a file in tus chunks, resuming a failed chunk from the server's
 * offset: the one a `409` carries, or the one a `HEAD` reads.
 *
 * @param {File}     file       The file.
 * @param {Object}   upload     The opened upload.
 * @param {Object}   headers    The token header.
 * @param {number}   chunk      The largest chunk.
 * @param {Function} onProgress Receives the fraction sent, 0 to 1.
 */
async function sendInChunks( file, upload, headers, chunk, onProgress ) {
	const tus = { ...headers, 'Tus-Resumable': '1.0.0' };
	let offset = 0;
	let failures = 0;
	while ( offset < file.size ) {
		const response = await send( upload.upload_url, {
			method: 'PATCH',
			headers: {
				...tus,
				'Upload-Offset': String( offset ),
				'Content-Type': 'application/offset+octet-stream',
			},
			body: file.slice( offset, offset + chunk ),
		} );

		if ( response && response.ok ) {
			const next = countHeader( response, 'Upload-Offset' );
			// The server says where it stands; without the header, assume the
			// whole chunk landed.
			offset = null !== next && next > offset ? next : Math.min( file.size, offset + chunk );
			failures = 0;
			onProgress( offset / file.size );
			continue;
		}
		if ( response && ! RETRYABLE.includes( response.status ) ) {
			throw refused( response );
		}

		failures += 1;
		if ( failures > RETRY_WAITS_MS.length ) {
			throw response ? refused( response ) : unreachable();
		}
		await sleep( waitBefore( response, failures ) );

		// Resume where the server stands: a 409 says it; otherwise ask. When
		// even that fails, send from the same offset — a wrong one is answered
		// 409 with the right one.
		let resumeAt = response && 409 === response.status ? countHeader( response, 'Upload-Offset' ) : null;
		if ( null === resumeAt ) {
			resumeAt = countHeader( await send( upload.upload_url, { method: 'HEAD', headers: tus } ), 'Upload-Offset' );
		}
		if ( null !== resumeAt ) {
			offset = Math.min( file.size, resumeAt );
			onProgress( offset / file.size );
		}
	}
}

/**
 * Gives the upload up, best effort: its asset ends `error`.
 *
 * @param {string} uploadId The upload's id.
 * @return {Promise} Settles once Videas answered, whatever it answered.
 */
function cancel( uploadId ) {
	if ( ! uploadId ) {
		return Promise.resolve();
	}
	return apiFetch( { path: `/videas/v1/uploads/${ uploadId }`, method: 'DELETE' } ).catch( () => {} );
}

/**
 * Uploads a file into a workspace's root.
 *
 * @param {File}     file        The file.
 * @param {string}   workspaceId Target workspace.
 * @param {Function} onProgress  Receives the fraction sent, 0 to 1.
 * @return {Promise<string>} The new asset's id.
 */
export default async function uploadFile( file, workspaceId, onProgress = () => {} ) {
	const upload = await apiFetch( {
		path: '/videas/v1/uploads',
		method: 'POST',
		data: {
			workspace_id: workspaceId,
			filename: file.name,
			size_bytes: file.size,
			content_type: file.type || undefined,
		},
	} );
	const headers = { 'X-Upload-Token': upload.upload_token };
	const maxPut = upload.max_put_bytes || MAX_CHUNK;

	try {
		if ( file.size <= maxPut ) {
			await sendWhole( file, upload, headers );
		} else {
			await sendInChunks( file, upload, headers, Math.min( MAX_CHUNK, maxPut ), onProgress );
		}
	} catch ( e ) {
		await cancel( upload.id );
		throw e;
	}
	onProgress( 1 );
	return upload.asset_id;
}
