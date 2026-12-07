/**
 * Videas media library picker (modal).
 *
 * A folder sidebar, type filter chips with counts, a grid of cards (thumbnail,
 * type, duration, status), and a footer previewing the selection with an
 * « Insert » button.
 *
 * It asks the plugin's REST proxy (/videas/v1/*), never the Videas API
 * directly — except to send an uploaded file's bytes (see ../upload).
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { useState, useEffect, useRef } from '@wordpress/element';
import { useSelect } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';
import { addQueryArgs } from '@wordpress/url';
import { Modal, Button, Spinner, SearchControl, Notice } from '@wordpress/components';

import { getShared } from '../api';
import { formatDuration } from '../format';
import uploadFile from '../upload';
import { EMBED, UPLOAD, holds, missingMessage } from '../permissions';
import { VideasMark } from '../brand';

const PAGE_SIZE = 24;

// How long the search waits for the typing to pause before asking Videas.
const SEARCH_DELAY_MS = 300;

const TYPES = [
	{ value: '', label: __( 'All', 'videas' ) },
	{ value: 'video', label: __( 'Videos', 'videas' ) },
	{ value: 'audio', label: __( 'Audio', 'videas' ) },
	{ value: 'image', label: __( 'Images', 'videas' ) },
	{ value: 'document', label: __( 'PDF and documents', 'videas' ) },
	{ value: 'collection', label: __( 'Collections', 'videas' ) },
];

// Labels per collection subtype (the API's `subtype`).
const COLLECTION_LABELS = {
	videos: __( 'Video collection', 'videas' ),
	audios: __( 'Audio collection', 'videas' ),
	images: __( 'Image collection', 'videas' ),
	documents: __( 'Document collection', 'videas' ),
	mixed: __( 'Mixed collection', 'videas' ),
};

const TYPE_META = {
	video: { cls: 't-video', icon: 'video-alt3', label: __( 'Video', 'videas' ) },
	audio: { cls: 't-audio', icon: 'format-audio', label: __( 'Audio', 'videas' ) },
	image: { cls: 't-image', icon: 'format-image', label: __( 'Image', 'videas' ) },
	document: { cls: 't-pdf', icon: 'media-document', label: __( 'Document', 'videas' ) },
	collection: { cls: 't-coll', icon: 'images-alt2', label: __( 'Collection', 'videas' ) },
};

/**
 * Collections are listed apart from assets and carry no `type`: they are given
 * one here so that the grid and the block handle every item alike.
 *
 * @param {Object} collection A collection from the API.
 * @return {Object} The item.
 */
const asCollectionItem = ( collection ) => ( { ...collection, type: 'collection' } );

/**
 * A card's subtitle: the type, refined for a collection by its subtype and its
 * item count (e.g. « Video collection · 4 items »).
 *
 * @param {Object} item Media returned by the API.
 * @param {Object} meta Type metadata (label, class, icon).
 * @return {string} The label.
 */
function subLabel( item, meta ) {
	if ( 'collection' !== item.type ) {
		return meta.label;
	}
	const parts = [ COLLECTION_LABELS[ item.subtype ] || meta.label ];
	if ( typeof item.item_count === 'number' ) {
		parts.push(
			sprintf(
				/* translators: %d: number of media in the collection. */
				_n( '%d item', '%d items', item.item_count, 'videas' ),
				item.item_count
			)
		);
	}
	return parts.join( ' · ' );
}

function typeMeta( type ) {
	return TYPE_META[ type ] || { cls: 't-generic', icon: 'media-default', label: type || '' };
}

function statusPill( status ) {
	// A ready media is the usual case: only what is not ready is flagged.
	if ( [ 'processing', 'uploading' ].includes( status ) ) {
		return { cls: 'is-warn', label: __( 'Processing', 'videas' ) };
	}
	if ( 'awaiting_credit' === status ) {
		return { cls: 'is-warn', label: __( 'Awaiting credit', 'videas' ) };
	}
	if ( 'error' === status ) {
		return { cls: 'is-bad', label: __( 'Error', 'videas' ) };
	}
	return null;
}

/**
 * Builds a workspace's folder tree from the flat list the API answers, each
 * folder naming its `parent_id`.
 *
 * @param {Array} folders Flat folders.
 * @return {Array} Root nodes, each with `children`.
 */
function folderTree( folders ) {
	const nodes = new Map( folders.map( ( f ) => [ f.id, { ...f, children: [] } ] ) );
	const roots = [];
	nodes.forEach( ( node ) => {
		const parentNode = node.parent_id && nodes.get( node.parent_id );
		( parentNode ? parentNode.children : roots ).push( node );
	} );
	const byName = ( a, b ) => String( a.name ).localeCompare( String( b.name ) );
	const sort = ( list ) => {
		list.sort( byName ).forEach( ( n ) => sort( n.children ) );
		return list;
	};
	return sort( roots );
}

/**
 * A search the API accepts: a text with no word would match everything, and
 * is refused.
 *
 * @param {string} text Typed text.
 * @return {string} The text to send, or an empty string.
 */
function searchable( text ) {
	const trimmed = ( text || '' ).trim().slice( 0, 200 );
	return /[\p{L}\p{N}]/u.test( trimmed ) ? trimmed : '';
}

/** Renders a folder and its children, one indentation step per level. */
function FolderNode( { node, parent, onPick, depth = 0 } ) {
	if ( ! node || ! node.id ) {
		return null;
	}
	return (
		<>
			<button
				type="button"
				className={ `videas-folder${ parent === node.id ? ' is-active' : '' }` }
				style={ { paddingLeft: `${ 10 + depth * 14 }px` } }
				onClick={ () => onPick( node ) }
			>
				<span className="dashicons dashicons-portfolio"></span>
				<span className="videas-folder__name">{ node.name }</span>
			</button>
			{ node.children.map( ( child ) => (
				<FolderNode key={ child.id } node={ child } parent={ parent } onPick={ onPick } depth={ depth + 1 } />
			) ) }
		</>
	);
}

/**
 * Media library picker.
 *
 * @param {Object}   props             Properties.
 * @param {Function} props.onSelect    Receives the chosen media, or the array
 *                                     of chosen media in multiple selection.
 * @param {Function} props.onClose     Closes the modal.
 * @param {boolean}  props.isResolving An insertion is in progress.
 * @param {boolean}  props.multiple    Multiple selection (widget).
 * @param {string}   props.lockedType  Imposed type: the others are hidden and
 *                                     the filter can no longer be changed.
 * @param {?Array}   props.permissions What the site's key holds (null: unknown).
 */
export default function MediaBrowser( {
	onSelect,
	onClose,
	isResolving,
	multiple = false,
	lockedType = '',
	permissions = null,
} ) {
	const [ items, setItems ] = useState( [] );
	// The total of a search; without one, the chip's count is the total.
	const [ searchCount, setSearchCount ] = useState( 0 );
	const [ counts, setCounts ] = useState( {} );
	const [ type, setType ] = useState( lockedType );
	// What the search box holds, and what was searched: the second follows
	// the first once the typing pauses.
	const [ search, setSearch ] = useState( '' );
	const [ searched, setSearched ] = useState( '' );
	// The folder filter, and the workspace one; a folder also names its workspace.
	const [ parent, setParent ] = useState( '' );
	const [ workspace, setWorkspace ] = useState( '' );
	// The page being read: '' for the first, else the previous page's `next`.
	const [ after, setAfter ] = useState( '' );
	const [ next, setNext ] = useState( null );
	const [ loading, setLoading ] = useState( false );
	const [ error, setError ] = useState( '' );
	// Always an array, even in single selection: one code path.
	const [ selection, setSelection ] = useState( [] );

	// The tree: one group per workspace, each with its folders.
	const [ wsTree, setWsTree ] = useState( [] );

	// Upload. Only for users who may upload files (`upload_files`), as the
	// proxy's /uploads route requires, and only when the site's key holds the
	// upload permission: otherwise the button stays, disabled, beside why.
	const mayUpload = useSelect( ( select ) => select( coreStore ).canUser( 'create', 'media' ), [] );
	const keyUploads = holds( permissions, UPLOAD );
	// Inserting gets the media's default embed.
	const mayInsert = holds( permissions, EMBED );
	const [ uploading, setUploading ] = useState( false );
	const [ progress, setProgress ] = useState( 0 );
	const [ uploadError, setUploadError ] = useState( '' );
	const [ reloadKey, setReloadKey ] = useState( 0 );
	const fileInput = useRef( null );

	const isCollections = 'collection' === type;
	const query = searchable( searched );
	// Collections take no filter, so a search does not apply to them.
	const searching = !! query && ! isCollections;

	// The search box is read once the typing pauses, and starts over from the
	// first page then: one count and one list per pause, not per key.
	useEffect( () => {
		if ( search === searched ) {
			return undefined;
		}
		const timer = setTimeout( () => {
			setAfter( '' );
			setSearched( search );
		}, SEARCH_DELAY_MS );
		return () => clearTimeout( timer );
	}, [ search, searched ] );

	// Where the picker looks: a folder, a workspace, or everything.
	const locationFilters = () => {
		const f = {};
		if ( parent ) { f.parent = parent; }
		if ( workspace ) { f.workspace_id = workspace; }
		return f;
	};

	// The filters, shared by the list and its count. Collections take none.
	const filters = () => {
		if ( isCollections ) {
			return {};
		}
		const f = locationFilters();
		if ( type ) { f.type = type; }
		if ( query ) { f.search = query; }
		return f;
	};

	// A count's answer: the number, or null when there is none to show.
	const countOf = ( path ) =>
		getShared( path )
			.then( ( r ) => ( r && typeof r.count === 'number' ? r.count : null ) )
			.catch( () => null );

	// Counts per media type where the picker looks, again after an upload —
	// only the imposed type's when there is one.
	useEffect( () => {
		let cancelled = false;
		const shown = TYPES.filter(
			( t ) => 'collection' !== t.value && ( ! lockedType || t.value === lockedType )
		);
		Promise.all(
			shown.map( ( t ) =>
				countOf( addQueryArgs( '/videas/v1/assets/count', { ...locationFilters(), ...( t.value ? { type: t.value } : {} ) } ) )
					.then( ( count ) => [ t.value, count ] )
			)
		).then( ( pairs ) => {
			if ( cancelled ) {
				return;
			}
			setCounts( ( prev ) => ( { ...prev, ...Object.fromEntries( pairs ) } ) );
		} );
		return () => { cancelled = true; };
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ lockedType, parent, workspace, reloadKey ] );

	// Collections are counted across the library, as they are listed: the
	// Videas API neither lists nor counts them by workspace or folder. Where
	// the picker looks does not change their count, nor does an upload.
	useEffect( () => {
		if ( lockedType && 'collection' !== lockedType ) {
			return undefined;
		}
		let cancelled = false;
		countOf( '/videas/v1/collections/count' ).then( ( count ) => {
			if ( ! cancelled ) {
				setCounts( ( prev ) => ( { ...prev, collection: count } ) );
			}
		} );
		return () => { cancelled = true; };
	}, [ lockedType ] );

	// Every workspace and its folders (once).
	useEffect( () => {
		let cancelled = false;
		getShared( '/videas/v1/workspaces' )
			.then( async ( ws ) => {
				if ( cancelled ) { return; }
				const tree = await Promise.all(
					( Array.isArray( ws ) ? ws : [] ).map( ( w ) =>
						getShared( `/videas/v1/workspaces/${ w.id }/folders` )
							.then( ( f ) => ( { id: w.id, name: w.name, folders: folderTree( Array.isArray( f ) ? f : [] ) } ) )
							.catch( () => ( { id: w.id, name: w.name, folders: [] } ) )
					)
				);
				if ( ! cancelled ) { setWsTree( tree ); }
			} )
			.catch( () => {} );
		return () => { cancelled = true; };
	}, [] );

	// The total of a search. Without one, the type's chip already counts it.
	useEffect( () => {
		if ( ! searching ) {
			return undefined;
		}
		let cancelled = false;
		getShared( addQueryArgs( '/videas/v1/assets/count', filters() ) )
			.then( ( r ) => { if ( ! cancelled ) { setSearchCount( r && typeof r.count === 'number' ? r.count : 0 ); } } )
			.catch( () => {} );
		return () => { cancelled = true; };
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ searching, type, query, parent, workspace, reloadKey ] );

	const count = searching ? searchCount : counts[ type ] || 0;

	// A chip's count, or null when it has none to show. Inside a workspace or a
	// folder, every other chip counts what is there; the collections' count is
	// the library's, and beside the others it would read as the folder's.
	const chipCount = ( value ) => {
		if ( 'collection' === value && ( parent || workspace ) ) {
			return null;
		}
		return typeof counts[ value ] === 'number' ? counts[ value ] : null;
	};

	// One page of media. An answer to filters that changed meanwhile is
	// dropped: only the last one asked for is shown.
	useEffect( () => {
		let cancelled = false;
		setLoading( true );
		setError( '' );
		const page = { limit: PAGE_SIZE, order: 'desc', ...filters() };
		if ( after ) { page.after = after; }

		getShared( addQueryArgs( isCollections ? '/videas/v1/collections' : '/videas/v1/assets', page ) )
			.then( ( res ) => {
				if ( cancelled ) { return; }
				const data = ( res && Array.isArray( res.data ) ? res.data : [] ).map(
					isCollections ? asCollectionItem : ( a ) => a
				);
				setItems( ( prev ) => ( after ? prev.concat( data ) : data ) );
				setNext( ( res && res.next ) || null );
			} )
			.catch( ( e ) => {
				if ( ! cancelled ) {
					setError(
						e && e.message
							? e.message
							: __( 'Could not load the media library. Check the connection in the Videas settings.', 'videas' )
					);
				}
			} )
			.finally( () => { if ( ! cancelled ) { setLoading( false ); } } );
		return () => { cancelled = true; };
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ type, query, parent, workspace, after, reloadKey ] );

	// Every filter change starts over from the first page.
	const refilter = ( fn ) => {
		setAfter( '' );
		fn();
	};

	// An upload lands at a workspace's root: the selected workspace, the
	// selected folder's workspace, otherwise the first one.
	const uploadWorkspace = () => {
		if ( workspace ) {
			return workspace;
		}
		if ( parent ) {
			const owner = wsTree.find( ( ws ) => {
				const has = ( nodes ) => nodes.some( ( n ) => n.id === parent || has( n.children ) );
				return has( ws.folders );
			} );
			if ( owner ) {
				return owner.id;
			}
		}
		return ( wsTree[ 0 ] && wsTree[ 0 ].id ) || '';
	};

	const canUpload = wsTree.length > 0;

	const doUpload = async ( event ) => {
		const file = event.target.files && event.target.files[ 0 ];
		if ( ! file ) {
			return;
		}
		const target = uploadWorkspace();
		if ( ! target ) {
			setUploadError( __( 'No workspace available for the upload.', 'videas' ) );
			return;
		}
		setUploading( true );
		setProgress( 0 );
		setUploadError( '' );
		try {
			await uploadFile( file, target, setProgress );
			// Show the workspace's media: the new one is there, often still
			// « processing ».
			setType( lockedType );
			setSearch( '' );
			setSearched( '' );
			setParent( '' );
			setWorkspace( target );
			setAfter( '' );
			setReloadKey( ( k ) => k + 1 );
		} catch ( e ) {
			setUploadError(
				e && e.message ? e.message : __( 'Upload failed.', 'videas' )
			);
		} finally {
			setUploading( false );
			if ( fileInput.current ) {
				fileInput.current.value = '';
			}
		}
	};

	const isPicked = ( item ) => selection.some( ( s ) => s.id === item.id );

	const toggle = ( item ) => {
		if ( ! multiple ) {
			setSelection( [ item ] );
			return;
		}
		// Click order is kept: it is the rendered widget's order.
		setSelection( ( prev ) =>
			prev.some( ( s ) => s.id === item.id )
				? prev.filter( ( s ) => s.id !== item.id )
				: [ ...prev, item ]
		);
	};

	const insert = () => {
		if ( ! selection.length || ! mayInsert ) {
			return;
		}
		onSelect( multiple ? selection : selection[ 0 ] );
	};

	return (
		<Modal
			title={ __( 'Choose Videas media', 'videas' ) }
			icon={ <VideasMark size={ 28 } /> }
			onRequestClose={ onClose }
			className="videas-media-browser"
			shouldCloseOnClickOutside={ false }
		>
			<div className="videas-mb-shell">
			<div className="videas-mb">
				{ /* Sidebar: every workspace and its folders */ }
				<aside className="videas-mb__side">
					<button
						type="button"
						className={ `videas-folder${ '' === parent && '' === workspace ? ' is-active' : '' }` }
						onClick={ () => refilter( () => { setParent( '' ); setWorkspace( '' ); } ) }
					>
						<span className="dashicons dashicons-portfolio"></span>
						<span className="videas-folder__name">{ __( 'All media', 'videas' ) }</span>
					</button>
					{ wsTree.map( ( ws ) => (
						<div className="videas-mb__wsgroup" key={ ws.id }>
							<button
								type="button"
								className={ `videas-folder videas-folder--ws${ workspace === ws.id && '' === parent ? ' is-active' : '' }` }
								onClick={ () => refilter( () => { setParent( '' ); setWorkspace( ws.id ); } ) }
							>
								<span className="dashicons dashicons-category"></span>
								<span className="videas-folder__name">{ ws.name }</span>
							</button>
							{ ws.folders.map( ( node ) => (
								<FolderNode
									key={ node.id }
									node={ node }
									parent={ parent }
									onPick={ ( folder ) => refilter( () => { setWorkspace( '' ); setParent( folder.id ); } ) }
								/>
							) ) }
						</div>
					) ) }
				</aside>

				{ /* Main area */ }
				<div className="videas-mb__main">
					<div className="videas-mb__toolbar">
						<div className="videas-mb__chips">
							{ /* Imposed type (widget): only that one is shown,
							     read-only — a widget mixing types would have no
							     consistent layout. */ }
							{ ( lockedType ? TYPES.filter( ( t ) => t.value === lockedType ) : TYPES ).map( ( t ) => (
								<button
									key={ t.value }
									type="button"
									className={ `videas-chip${ type === t.value ? ' is-active' : '' }` }
									disabled={ !! lockedType }
									onClick={ () => refilter( () => setType( t.value ) ) }
								>
									{ t.label }
									{ null !== chipCount( t.value ) && (
										<span className="videas-chip__count">{ chipCount( t.value ) }</span>
									) }
								</button>
							) ) }
						</div>
						{ mayUpload && (
							<>
								<Button
									className="videas-mb__upload"
									variant="secondary"
									icon="upload"
									onClick={ () => fileInput.current && fileInput.current.click() }
									disabled={ uploading || ! canUpload || ! keyUploads }
								>
									{ uploading ? __( 'Uploading…', 'videas' ) : __( 'Upload', 'videas' ) }
								</Button>
								<input
									ref={ fileInput }
									type="file"
									style={ { display: 'none' } }
									onChange={ doUpload }
								/>
							</>
						) }
						<div className="videas-mb__search">
							<SearchControl
								value={ search }
								onChange={ setSearch }
								placeholder={ __( 'Search…', 'videas' ) }
								disabled={ isCollections }
								__nextHasNoMarginBottom
							/>
						</div>
					</div>
					{ mayUpload && ! keyUploads && (
						<Notice status="info" isDismissible={ false } className="videas-mb__notice">
							{ missingMessage( UPLOAD ) }
						</Notice>
					) }
					{ ! mayInsert && (
						<Notice status="warning" isDismissible={ false } className="videas-mb__notice">
							{ missingMessage( EMBED ) }
						</Notice>
					) }
					{ ( uploadError || uploading ) && (
						<Notice
							status={ uploadError ? 'error' : 'info' }
							isDismissible={ false }
							className="videas-mb__notice"
						>
							{ uploadError
								? uploadError
								: sprintf(
										/* translators: %d: percentage of the file sent. */
										__( 'Upload in progress… %d%%', 'videas' ),
										Math.round( progress * 100 )
								  ) }
						</Notice>
					) }

					{ error && (
						<Notice status="error" isDismissible={ false } className="videas-mb__notice">
							{ error }
						</Notice>
					) }

					<div className="videas-mb__grid">
						{ items.map( ( item ) => {
							const meta = typeMeta( item.type );
							const dur = formatDuration( typeof item.duration_ms === 'number' ? item.duration_ms / 1000 : null );
							const pill = statusPill( item.status );
							const isSel = isPicked( item );
							return (
								<button
									type="button"
									key={ item.id }
									className={ `videas-card${ isSel ? ' is-selected' : '' }` }
									onClick={ () => toggle( item ) }
									onDoubleClick={ () => mayInsert && onSelect( multiple ? [ item ] : item ) }
									disabled={ isResolving }
								>
									<span className={ `videas-card__thumb ${ meta.cls }` }>
										{ item.thumbnail_url ? (
											<img src={ item.thumbnail_url } alt={ item.name } loading="lazy" />
										) : (
											<span className={ `dashicons dashicons-${ meta.icon } videas-card__glyph` }></span>
										) }
										{ isSel && (
											<span className="videas-card__check dashicons dashicons-yes"></span>
										) }
										{ pill && (
											<span className={ `videas-card__status ${ pill.cls }` }>{ pill.label }</span>
										) }
										{ dur && <span className="videas-card__badge">{ dur }</span> }
									</span>
									<span className="videas-card__meta">
										<span className="videas-card__name">{ item.name }</span>
										<span className="videas-card__sub">{ subLabel( item, meta ) }</span>
									</span>
								</button>
							);
						} ) }
					</div>

					{ loading && (
						<div className="videas-mb__center"><Spinner /></div>
					) }
					{ ! loading && 0 === items.length && ! error && (
						<div className="videas-mb__empty">
							<VideasMark size={ 48 } />
							<p>{ __( 'No media found.', 'videas' ) }</p>
						</div>
					) }
					{ next && ! loading && (
						<div className="videas-mb__center">
							<Button variant="secondary" onClick={ () => setAfter( next ) }>
								{ __( 'Load more', 'videas' ) }
							</Button>
						</div>
					) }
				</div>
			</div>

			{ /* Footer: selection and insert */ }
			<div className="videas-mb__footer">
				<div className="videas-mb__selection">
					{ selection.length ? (
						<>
							{ selection.slice( 0, 4 ).map( ( item ) => (
								<span
									key={ item.id }
									className={ `videas-mb__mini ${ typeMeta( item.type ).cls }` }
								>
									{ item.thumbnail_url && <img src={ item.thumbnail_url } alt="" /> }
								</span>
							) ) }
							<span className="videas-mb__selname">
								{ multiple
									? sprintf(
											/* translators: %d: number of selected media. */
											_n(
												'%d media selected',
												'%d media selected',
												selection.length,
												'videas'
											),
											selection.length
									  )
									: selection[ 0 ].name }
							</span>
						</>
					) : (
						<span className="videas-mb__hint">
							{ multiple
								? __( 'Pick the media for your widget', 'videas' )
								: __( 'Select a media item', 'videas' ) }
						</span>
					) }
				</div>
				<div className="videas-mb__actions">
					<span className="videas-mb__count">
						{ sprintf(
							/* translators: 1: number of media loaded, 2: total number of media. */
							__( '%1$d of %2$d', 'videas' ),
							items.length,
							Math.max( count, items.length )
						) }
					</span>
					<Button variant="tertiary" onClick={ onClose }>{ __( 'Cancel', 'videas' ) }</Button>
					<Button
						variant="primary"
						onClick={ insert }
						disabled={ ! selection.length || isResolving || ! mayInsert }
					>
						{ isResolving ? (
							<Spinner />
						) : multiple ? (
							__( 'Create the widget', 'videas' )
						) : (
							__( 'Insert media', 'videas' )
						) }
					</Button>
				</div>
			</div>
			</div>
		</Modal>
	);
}
