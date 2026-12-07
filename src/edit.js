/**
 * Composant d'édition du bloc « Videas ».
 *
 * - Sans média : un bouton ouvre le sélecteur de médiathèque (MediaBrowser).
 * - Avec média : aperçu type « player » + panneau d'options (InspectorControls).
 */
import { __, _n, _x, sprintf } from '@wordpress/i18n';
import { useState, useEffect, useRef } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import {
	useBlockProps,
	InspectorControls,
	BlockControls,
} from '@wordpress/block-editor';
import {
	Placeholder,
	Button,
	Spinner,
	PanelBody,
	SelectControl,
	TextControl,
	ToggleControl,
	ToolbarGroup,
	ToolbarButton,
	ExternalLink,
	Notice,
	BaseControl,
	ColorPalette,
	RangeControl,
} from '@wordpress/components';

import MediaBrowser from './components/MediaBrowser';
import { getShared } from './api';
import { formatDuration } from './format';
import { READ, EMBED, holds, missingMessage } from './permissions';
import { VideasGlyph } from './brand';
import { justify } from './justify';

// How wide a 9:16 block at the default width may grow (Videas_Render::PORTRAIT_MAX_WIDTH).
const PORTRAIT_MAX_WIDTH = '400px';

/**
 * The popover button's label when the author left it blank, by media type:
 * mirror of Videas_Render::default_trigger_label(). Empty for a video, whose
 * button keeps the loader's own label.
 *
 * @param {string} assetType         The media's type.
 * @param {string} collectionSubtype A collection's subtype.
 * @return {string} The label, or ''.
 */
function defaultTriggerLabelOf( assetType, collectionSubtype ) {
	if ( 'audio' === assetType || ( 'collection' === assetType && 'audios' === collectionSubtype ) ) {
		return __( 'Listen', 'videas' );
	}
	if ( 'document' === assetType || ( 'collection' === assetType && 'documents' === collectionSubtype ) ) {
		return __( 'Open the document', 'videas' );
	}
	if ( 'collection' === assetType && 'images' === collectionSubtype ) {
		return __( 'View the images', 'videas' );
	}
	return '';
}

const RATIOS = [
	{ label: '16:9', value: '16:9' },
	{ label: '9:16', value: '9:16' },
	{ label: '1:1', value: '1:1' },
	{ label: '4:3', value: '4:3' },
];

// Couleurs proposées pour le déclencheur du mode fenêtre. Le sélecteur accepte
// aussi une couleur libre (« Custom »), donc la liste reste courte.
const TRIGGER_COLORS = [
	{ name: __( 'Videas violet', 'videas' ), color: '#884aff' },
	{ name: __( 'Deep violet', 'videas' ), color: '#6a3ce6' },
	{ name: __( 'Ink', 'videas' ), color: '#1c1830' },
	{ name: __( 'Teal', 'videas' ), color: '#1f9d97' },
	{ name: __( 'Coral', 'videas' ), color: '#e8613a' },
];

// Thèmes du player, avec un aperçu miniature : fond + accent, pour choisir à
// l'œil plutôt que dans une liste déroulante.
// Types possibles pour un widget. On impose un type unique : mélanger vidéo,
// audio et images dans une même grille ne donnerait pas de disposition
// cohérente (l'audio n'a pas de vignette, l'image n'a pas de durée).
const WIDGET_TYPES = [
	{ value: 'video', label: __( 'Videos', 'videas' ), layout: 'grid' },
	{ value: 'audio', label: __( 'Audio', 'videas' ), layout: 'playlist' },
	{ value: 'image', label: __( 'Images', 'videas' ), layout: 'slider' },
];

const WIDGET_LAYOUTS = [
	{
		value: 'grid',
		label: __( 'Grid', 'videas' ),
		help: __( 'Media laid out in rows and columns.', 'videas' ),
		frames: [
			{ x: 2, y: 2, w: 15, h: 9, solid: true },
			{ x: 19, y: 2, w: 15, h: 9, solid: true },
			{ x: 2, y: 13, w: 15, h: 9 },
			{ x: 19, y: 13, w: 15, h: 9 },
		],
	},
	{
		value: 'carousel',
		label: __( 'Carousel', 'videas' ),
		help: __( 'A single row the visitor scrolls sideways.', 'videas' ),
		frames: [
			{ x: 2, y: 5, w: 14, h: 14, solid: true },
			{ x: 18, y: 5, w: 14, h: 14 },
			{ x: 34, y: 5, w: 6, h: 14 },
		],
	},
	{
		value: 'slider',
		label: __( 'Slider', 'videas' ),
		help: __( 'One media at a time, with arrows and a progress bar.', 'videas' ),
		frames: [
			{ x: 7, y: 3, w: 22, h: 18, solid: true },
			{ x: 2, y: 10, w: 3, h: 4 },
			{ x: 31, y: 10, w: 3, h: 4 },
		],
	},
	{
		value: 'masonry',
		label: __( 'Mosaic', 'videas' ),
		help: __( 'Columns of pictures, each in its own format.', 'videas' ),
		frames: [
			{ x: 2, y: 2, w: 10, h: 12, solid: true },
			{ x: 2, y: 16, w: 10, h: 6 },
			{ x: 13, y: 2, w: 10, h: 7 },
			{ x: 13, y: 11, w: 10, h: 11, solid: true },
			{ x: 24, y: 2, w: 10, h: 10 },
			{ x: 24, y: 14, w: 10, h: 8 },
		],
	},
	{
		value: 'justified',
		label: __( 'Justified', 'videas' ),
		help: __( 'Rows of equal height that fill the width.', 'videas' ),
		frames: [
			{ x: 2, y: 3, w: 13, h: 8, solid: true },
			{ x: 16, y: 3, w: 7, h: 8 },
			{ x: 24, y: 3, w: 10, h: 8 },
			{ x: 2, y: 13, w: 8, h: 8 },
			{ x: 11, y: 13, w: 14, h: 8, solid: true },
			{ x: 26, y: 13, w: 8, h: 8 },
		],
	},
	{
		value: 'featured',
		label: __( 'Featured', 'videas' ),
		help: __( 'The first media large, with its description; the others beside it.', 'videas' ),
		frames: [
			{ x: 2, y: 3, w: 16, h: 18, solid: true },
			{ x: 20, y: 3, w: 6, h: 8 },
			{ x: 28, y: 3, w: 6, h: 8 },
			{ x: 20, y: 13, w: 6, h: 8 },
			{ x: 28, y: 13, w: 6, h: 8 },
		],
	},
	{
		value: 'playlist',
		label: __( 'List', 'videas' ),
		help: __( 'One media per row, thumbnail on the left.', 'videas' ),
		frames: [
			{ x: 2, y: 3, w: 11, h: 7, solid: true },
			{ x: 15, y: 5, w: 19, h: 3 },
			{ x: 2, y: 14, w: 11, h: 7, solid: true },
			{ x: 15, y: 16, w: 19, h: 3 },
		],
	},
];

// A widget's tiles: their format, and where the title goes.
const TILE_FORMATS = [
	{ label: '16:9', value: '16:9' },
	{ label: '4:3', value: '4:3' },
	{ label: '1:1', value: '1:1' },
	{ label: __( 'Original', 'videas' ), value: 'original' },
];
const CAPTIONS = [
	{ label: __( 'Below', 'videas' ), value: 'below' },
	{ label: __( 'Overlaid on hover', 'videas' ), value: 'hover' },
	{ label: __( 'Always overlaid', 'videas' ), value: 'overlay' },
	{ label: __( 'None', 'videas' ), value: 'none' },
];

// Preset styles: one click sets several of a widget's options, each of which
// stays editable afterwards. A preset shows as active while its options all
// hold.
const PRESETS = [
	{
		value: 'minimal',
		label: __( 'Minimal', 'videas' ),
		help: __( 'A grid, slightly rounded corners, the titles below.', 'videas' ),
		patch: { widgetLayout: 'grid', widgetRadius: 8, widgetCaption: 'below' },
		frames: [
			{ x: 2, y: 3, w: 15, h: 9, solid: true },
			{ x: 19, y: 3, w: 15, h: 9, solid: true },
			{ x: 2, y: 14, w: 11, h: 2 },
			{ x: 19, y: 14, w: 11, h: 2 },
		],
	},
	{
		value: 'catalogue',
		label: __( 'Catalogue', 'videas' ),
		help: __( 'A grid, the titles over the pictures, the durations shown.', 'videas' ),
		patch: { widgetLayout: 'grid', widgetCaption: 'overlay', widgetShowDuration: true },
		frames: [
			{ x: 2, y: 3, w: 15, h: 9, solid: true },
			{ x: 19, y: 3, w: 15, h: 9, solid: true },
			{ x: 2, y: 14, w: 15, h: 9 },
			{ x: 19, y: 14, w: 15, h: 9 },
		],
	},
	{
		value: 'gallery',
		label: __( 'Photo gallery', 'videas' ),
		help: __( 'A justified gallery, close together, with no captions.', 'videas' ),
		patch: { widgetLayout: 'justified', widgetGap: 6, widgetCaption: 'none' },
		frames: [
			{ x: 2, y: 3, w: 14, h: 9, solid: true },
			{ x: 17, y: 3, w: 8, h: 9 },
			{ x: 26, y: 3, w: 8, h: 9, solid: true },
			{ x: 2, y: 13, w: 9, h: 9 },
			{ x: 12, y: 13, w: 22, h: 9, solid: true },
		],
	},
	{
		value: 'cinema',
		label: __( 'Cinema', 'videas' ),
		help: __( 'The first media featured, on a dark background.', 'videas' ),
		patch: { widgetLayout: 'featured', theme: 'dark' },
		frames: [
			{ x: 2, y: 3, w: 16, h: 18, solid: true },
			{ x: 20, y: 3, w: 14, h: 8 },
			{ x: 20, y: 13, w: 14, h: 8 },
		],
	},
];

/**
 * A widget's tile format: mirror of Videas_Render::widget_format(). A widget
 * saved before the option keeps the ratio its author chose.
 *
 * @param {Object} attributes Block attributes.
 * @return {string} `16:9`, `4:3`, `1:1` or `original`.
 */
function widgetFormatOf( attributes ) {
	const { widgetFormat, aspectRatio, widgetType } = attributes;
	if ( TILE_FORMATS.some( ( f ) => f.value === widgetFormat ) ) {
		return widgetFormat;
	}
	if ( '4:3' === aspectRatio || '1:1' === aspectRatio ) {
		return aspectRatio;
	}
	if ( '9:16' === aspectRatio ) {
		return 'original';
	}
	return 'image' === widgetType ? '4:3' : '16:9';
}

/**
 * Where a widget's titles go: mirror of Videas_Render::widget_caption().
 *
 * @param {Object} attributes Block attributes.
 * @return {string} `below`, `hover`, `overlay` or `none`.
 */
function widgetCaptionOf( attributes ) {
	const { widgetCaption, widgetShowTitles } = attributes;
	if ( CAPTIONS.some( ( c ) => c.value === widgetCaption ) ) {
		return widgetCaption;
	}
	return false === widgetShowTitles ? 'none' : 'below';
}

/**
 * Ce que chaque contexte accepte réellement.
 *
 * Source : `PRESET_KEYS_BY_TYPE` côté application, c'est-à-dire les options que
 * le player expose par type de média. Deux écarts propres à ce plugin :
 * - une **image seule** sort en `<img>` sans player (choix assumé) : ni mode, ni
 *   ratio, ni lecture, ni thème n'ont d'effet — seules la largeur et
 *   l'alignement comptent ;
 * - un **widget** est une disposition dessinée par le plugin, il n'a donc pas de
 *   mode « fenêtre » au niveau du bloc ; ce sont ses cellules qui l'utilisent.
 *
 * Émettre une option qu'un type ignore n'est pas neutre : cela écrase le
 * préréglage d'embed configuré côté Videas. D'où ce filtrage.
 */
const CAPABILITIES = {
	video: { mode: true, ratio: true, playback: true, controls: true, captions: true, theme: true, accent: true },
	audio: { mode: true, ratio: false, playback: true, controls: false, captions: false, theme: true, accent: true },
	image: { mode: false, ratio: false, playback: false, controls: false, captions: false, theme: false, accent: false },
	document: { mode: true, ratio: true, playback: false, controls: false, captions: false, theme: false, accent: false },
	'collection:videos': { mode: true, ratio: true, playback: false, controls: false, captions: false, theme: true, accent: true },
	'collection:audios': { mode: true, ratio: false, playback: true, controls: false, captions: false, theme: true, accent: true },
	'collection:images': { mode: true, ratio: true, playback: false, controls: false, captions: true, theme: true, accent: true },
	'collection:documents': { mode: true, ratio: true, playback: false, controls: false, captions: false, theme: false, accent: false },
	'widget:video': { mode: false, ratio: true, playback: true, controls: true, captions: true, theme: true, accent: true },
	'widget:audio': { mode: false, ratio: false, playback: true, controls: false, captions: false, theme: true, accent: true },
	'widget:image': { mode: false, ratio: true, playback: false, controls: false, captions: false, theme: true, accent: true },
};

/** Tout autoriser : type inconnu, on préfère ne rien masquer à tort. */
const ALL_CAPABILITIES = {
	mode: true, ratio: true, playback: true, controls: true, captions: true, theme: true, accent: true,
};

/**
 * Capacités du bloc dans son état courant.
 *
 * @param {Object} attributes Attributs du bloc.
 * @return {Object} Drapeaux par groupe d'options.
 */
function capabilitiesOf( attributes ) {
	const { assetType, collectionSubtype, widgetType, widgetItems } = attributes;
	if ( Array.isArray( widgetItems ) && widgetItems.length > 0 ) {
		return CAPABILITIES[ `widget:${ widgetType }` ] || ALL_CAPABILITIES;
	}
	if ( 'collection' === assetType ) {
		// Sous-type inconnu (média inséré avant que l'API ne l'expose) : ne rien
		// masquer plutôt que de masquer à tort.
		return CAPABILITIES[ `collection:${ collectionSubtype }` ] || ALL_CAPABILITIES;
	}
	return CAPABILITIES[ assetType ] || ALL_CAPABILITIES;
}

const THEMES = [
	{ value: '', label: __( 'Default', 'videas' ), bg: 'linear-gradient(135deg,#1b1b1b 50%,#fff 50%)', fg: '#884aff' },
	{ value: 'light', label: __( 'Light', 'videas' ), bg: '#f6f7f7', fg: '#1e1e1e' },
	{ value: 'dark', label: __( 'Dark', 'videas' ), bg: '#121212', fg: '#f6f7f7' },
	{ value: 'colorful', label: __( 'Colourful', 'videas' ), bg: 'linear-gradient(135deg,#884aff,#3ec9c0)', fg: '#fff' },
];

// What the player does with an option the embed page's address leaves out, for
// the options the block offers: `EMBED_OPTION_META`'s defaults in Videas'
// `embedSrc.ts`, by query parameter. The loader writes into the frame's address
// only an option that differs from its default, so on the public page the
// embed's preset decides every other one; the preview leaves out the same ones,
// or it would show what the public page cannot. A collection's defaults in
// block.json are these, which is why Videas_Render::collection_map() and the
// loader leave out the same values.
const PLAYER_DEFAULTS = {
	auto_play: false,
	muted: false,
	loop: false,
	controls: true,
	show_captions: true,
	auto_play_next: true,
	shuffle: false,
	show_playlist: true,
	show_waveform: true,
	enable_slideshow: true,
	enable_zoom: true,
	enable_download: false,
	enable_fullscreen: true,
	collection_display_mode: 'drawer',
	slideshow_duration: 5,
};

// A collection's options, the query parameter of each, and the ones that apply
// to each subtype. Mirror of Videas_Render::collection_map().
const COLLECTION_PARAMS = {
	autoPlayNext: 'auto_play_next',
	shuffle: 'shuffle',
	showPlaylist: 'show_playlist',
	showWaveform: 'show_waveform',
	enableSlideshow: 'enable_slideshow',
	enableZoom: 'enable_zoom',
	enableDownload: 'enable_download',
	enableFullscreen: 'enable_fullscreen',
};

const COLLECTION_OPTION_KEYS = {
	videos: [ 'autoPlayNext', 'shuffle', 'showPlaylist', 'enableFullscreen' ],
	audios: [ 'shuffle', 'showPlaylist', 'showWaveform', 'enableFullscreen' ],
	images: [ 'enableSlideshow', 'enableZoom', 'enableDownload', 'enableFullscreen' ],
	documents: [ 'enableDownload', 'enableFullscreen' ],
};

/**
 * Dispositions d'une collection, par sous-type. Il n'y a qu'un mécanisme de
 * disposition par sous-type, et il dépend de ce que le player sait faire :
 * - vidéos : `collection_display_mode`, natif ;
 * - audios : la visibilité de la forme d'onde et de la liste de lecture ;
 * - images : le défilement automatique.
 *
 * Chaque entrée déclare les attributs qu'elle écrit, ce qui sert aussi à
 * déterminer laquelle est active. Aucune n'écrit le thème : c'est un choix
 * séparé, qui ne doit pas être réinitialisé dans le dos de l'utilisateur.
 */
const COLLECTION_LAYOUTS = {
	videos: [
		{
			label: __( 'Drawer', 'videas' ),
			help: __( 'The list opens over the player, from the control bar.', 'videas' ),
			attrs: { collectionLayout: 'drawer' },
			frames: [ { x: 2, y: 2, w: 32, h: 20, solid: true } ],
		},
		{
			label: __( 'Bottom bar', 'videas' ),
			help: __( 'A strip of items under the player.', 'videas' ),
			attrs: { collectionLayout: 'bottom-bar' },
			frames: [
				{ x: 2, y: 2, w: 32, h: 14, solid: true },
				{ x: 2, y: 18, w: 9, h: 4 },
				{ x: 13, y: 18, w: 9, h: 4 },
				{ x: 24, y: 18, w: 10, h: 4 },
			],
		},
		{
			label: __( 'Sidebar', 'videas' ),
			help: __( 'A list of items beside the player.', 'videas' ),
			attrs: { collectionLayout: 'sidebar' },
			frames: [
				{ x: 2, y: 2, w: 22, h: 20, solid: true },
				{ x: 26, y: 2, w: 8, h: 5 },
				{ x: 26, y: 9, w: 8, h: 5 },
				{ x: 26, y: 16, w: 8, h: 6 },
			],
		},
	],
	audios: [
		{
			label: __( 'Full', 'videas' ),
			help: __( 'Waveform and track list.', 'videas' ),
			attrs: { showWaveform: true, showPlaylist: true },
			frames: [
				{ x: 2, y: 2, w: 32, h: 9, solid: true },
				{ x: 2, y: 13, w: 32, h: 4 },
				{ x: 2, y: 18, w: 32, h: 4 },
			],
		},
		{
			label: __( 'Track list', 'videas' ),
			help: __( 'Track list, no waveform.', 'videas' ),
			attrs: { showWaveform: false, showPlaylist: true },
			frames: [
				{ x: 2, y: 3, w: 32, h: 6, solid: true },
				{ x: 2, y: 11, w: 32, h: 5 },
				{ x: 2, y: 17, w: 32, h: 5 },
			],
		},
		{
			label: __( 'Compact', 'videas' ),
			help: __( 'Controls only, no list.', 'videas' ),
			attrs: { showWaveform: false, showPlaylist: false },
			frames: [ { x: 2, y: 8, w: 32, h: 8, solid: true } ],
		},
	],
	images: [
		{
			label: __( 'Slideshow', 'videas' ),
			help: __( 'Advances on its own.', 'videas' ),
			attrs: { enableSlideshow: true },
			frames: [
				{ x: 2, y: 2, w: 32, h: 15, solid: true },
				{ x: 13, y: 19, w: 3, h: 3 },
				{ x: 17, y: 19, w: 3, h: 3 },
				{ x: 21, y: 19, w: 3, h: 3 },
			],
		},
		{
			label: __( 'Gallery', 'videas' ),
			help: __( 'The visitor moves through the images.', 'videas' ),
			attrs: { enableSlideshow: false },
			frames: [
				{ x: 7, y: 2, w: 22, h: 20, solid: true },
				{ x: 2, y: 10, w: 3, h: 4 },
				{ x: 31, y: 10, w: 3, h: 4 },
			],
		},
	],
};

/**
 * Pictogramme d'une disposition : le rectangle plein est le lecteur, les
 * rectangles vides les éléments de la collection.
 *
 * @param {Object} props        Propriétés.
 * @param {Array}  props.frames Rectangles à dessiner.
 */
function LayoutGlyph( { frames } ) {
	return (
		<svg className="videas-layout-glyph" viewBox="0 0 36 24" aria-hidden="true" focusable="false">
			{ frames.map( ( f, i ) => (
				<rect
					key={ i }
					x={ f.x }
					y={ f.y }
					width={ f.w }
					height={ f.h }
					rx="2"
					className={ f.solid ? 'is-player' : 'is-item' }
				/>
			) ) }
		</svg>
	);
}

/**
 * Aperçu du widget dans l'éditeur.
 *
 * On réutilise les classes du front (`style.scss`, chargée aussi dans
 * l'éditeur), donc la disposition est celle du rendu public. Seule la lecture
 * diffère : le front délègue au loader `/embed.js`, ici on se contente de la
 * vignette et d'une pastille de lecture — inutile d'instancier N players dans
 * l'éditeur.
 *
 * @param {Object} props Propriétés du widget.
 */
function WidgetPreview( {
	items,
	type,
	layout,
	columns,
	gap,
	accent,
	format,
	radius,
	caption,
	showDuration,
	showDescription,
	showList,
	showNumbers,
	playerTheme,
	previewSrc,
} ) {
	const style = {
		'--videas-widget-columns': columns,
		'--videas-widget-gap': `${ gap }px`,
	};
	if ( accent ) {
		style[ '--videas-widget-accent' ] = accent;
	}
	style[ '--videas-widget-radius' ] = `${ radius ?? 12 }px`;
	if ( 'original' !== format ) {
		style[ '--videas-tile-ratio' ] = ( format || '16:9' ).replace( ':', ' / ' );
	}
	// The same classes as the PHP render.
	const isFeatured = 'featured' === layout;
	// A justified gallery's rows, as view.js lays them out on the page: again
	// when the canvas resizes, a picture loads or a setting changes.
	const galleryRef = useRef( null );
	useEffect( () => {
		const root = galleryRef.current;
		if ( 'justified' !== layout || ! root ) {
			return undefined;
		}
		const view = root.ownerDocument.defaultView;
		const run = () => justify( root );
		run();
		root.addEventListener( 'load', run, true );
		let observer = null;
		if ( view && 'ResizeObserver' in view ) {
			observer = new view.ResizeObserver( run );
			observer.observe( root );
		}
		return () => {
			root.removeEventListener( 'load', run, true );
			if ( observer ) {
				observer.disconnect();
			}
		};
	} );
	const typeClass =
		( [ 'video', 'audio', 'image' ].includes( type ) ? ` videas-widget--type-${ type }` : '' ) +
		( 'original' === format || 'masonry' === layout || 'justified' === layout ? ' videas-widget--original' : '' ) +
		` videas-widget--caption-${ caption }` +
		( isFeatured && 'dark' === playerTheme ? ' videas-widget--dark' : '' );
	const isImage = 'image' === type;

	const cells = items.map( ( item, index ) => (
		<WidgetCell
			key={ `${ item.embedId }-${ index }` }
			item={ item }
			isLead={ isFeatured && 0 === index }
			isImage={ isImage }
			isList={ 'playlist' === layout }
			caption={ caption }
			showDuration={ showDuration }
			showDescription={ showDescription }
		/>
	) );

	if ( 'audio' === type ) {
		return (
			<div className={ `videas-audio${ 'dark' === playerTheme ? ' is-dark' : '' }` } style={ style }>
				<div className="videas-audio__player">
					{ previewSrc ? (
						<iframe src={ previewSrc } title={ items[ 0 ]?.title || 'Videas' } loading="lazy" />
					) : (
						<div className="videas-audio__blank"><Spinner /></div>
					) }
				</div>
				{ showList && items.length > 1 && (
					<div className="videas-audio__list">
						{ items.map( ( item, index ) => (
							<span
								key={ `${ item.embedId }-${ index }` }
								className={ `videas-audio__row${ 0 === index ? ' is-active' : '' }` }
							>
								{ showNumbers && (
									<span className="videas-audio__num">{ index + 1 }</span>
								) }
								<span className="videas-audio__name">{ item.title }</span>
								{ showDuration && item.duration && (
									<span className="videas-audio__time">{ item.duration }</span>
								) }
							</span>
						) ) }
					</div>
				) }
			</div>
		);
	}

	if ( 'carousel' === layout || 'slider' === layout ) {
		// Same structure as the PHP, or the shared stylesheet does not apply.
		// `data-videas-scroller` reveals the controls: in the editor they are
		// decorative, the public script does not run here.
		const fits = 'carousel' === layout && items.length <= columns ? ' videas-widget--fits' : '';
		return (
			<div
				className={ `videas-widget videas-widget--${ layout }${ typeClass }${ fits }` }
				style={ style }
				data-videas-scroller="on"
			>
				<div className="videas-widget__track">{ cells }</div>
				<div className="videas-widget__controls">
					<span className="videas-widget__progress" aria-hidden="true">
						<span
							className="videas-widget__progress-bar"
							style={ {
								'--videas-progress-size': `${ Math.min( 100, ( 100 * ( 'slider' === layout ? 1 : columns ) ) / Math.max( 1, items.length ) ) }%`,
							} }
						></span>
					</span>
					<span className="videas-widget__nav videas-widget__nav--prev">
						<Chevron direction="prev" />
					</span>
					<span className="videas-widget__nav videas-widget__nav--next">
						<Chevron direction="next" />
					</span>
				</div>
			</div>
		);
	}

	return (
		<div
			ref={ galleryRef }
			className={ `videas-widget videas-widget--${ layout }${ typeClass }` }
			style={ style }
		>
			{ isFeatured && cells.length > 1 ? (
				<>
					{ cells[ 0 ] }
					<div className="videas-widget__rest">{ cells.slice( 1 ) }</div>
				</>
			) : (
				cells
			) }
		</div>
	);
}

/**
 * Chevron des flèches du slider (SVG inline : pas de dashicons dans le canevas).
 *
 * @param {Object} props           Propriétés.
 * @param {string} props.direction `prev` ou `next`.
 */
function Chevron( { direction } ) {
	return (
		<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
			<path
				d={
					'prev' === direction
						? 'M15.4 7.4 14 6l-6 6 6 6 1.4-1.4L10.8 12z'
						: 'M8.6 16.6 10 18l6-6-6-6-1.4 1.4L13.2 12z'
				}
			/>
		</svg>
	);
}

/**
 * A music note, the cover of an audio card with no thumbnail.
 */
function MusicGlyph() {
	return (
		<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
			<path d="M12 3v10.55A4 4 0 1 0 14 17V7h4V3h-6z" />
		</svg>
	);
}

/**
 * The meta line of an audio card: mirror of Videas_Render::audio_card().
 *
 * @param {string} assetType The media's type.
 * @param {string} duration  An audio's duration (« 1:12 »), or ''.
 * @param {number} itemCount A collection's number of tracks, or 0.
 * @return {string} « Audio · 1:12 », « Collection audio · 3 pistes »…
 */
function audioCardMeta( assetType, duration, itemCount ) {
	if ( 'collection' === assetType ) {
		const kind = _x( 'Audio collection', 'audio card meta', 'videas' );
		return itemCount > 0
			? kind +
					' · ' +
					sprintf(
						/* translators: %d: number of tracks in an audio collection. */
						_n( '%d track', '%d tracks', itemCount, 'videas' ),
						itemCount
					)
			: kind;
	}
	const kind = __( 'Audio', 'videas' );
	return duration ? kind + ' · ' + duration : kind;
}

/**
 * The popover card of an audio, as Videas_Render::audio_card() draws it on the
 * page: the same classes, from style.scss, which the canvas loads too.
 *
 * @param {Object}  props              Props.
 * @param {string}  props.title        The media's title.
 * @param {string}  props.meta         What it is and how long it lasts.
 * @param {string}  props.thumbnailUrl Its cover, or ''.
 * @param {string}  props.accent       The author's trigger colour, or ''.
 * @param {boolean} props.dark         The block's dark theme.
 */
function AudioCard( { title, meta, thumbnailUrl, accent, dark } ) {
	const cls = [
		'videas-audio-card',
		thumbnailUrl ? '' : 'videas-audio-card--no-cover',
		dark ? 'videas-audio-card--dark' : '',
	]
		.filter( Boolean )
		.join( ' ' );
	return (
		<div className="videas-audio-card-wrap">
			<span
				className={ cls }
				style={ accent ? { '--videas-card-accent': accent } : undefined }
			>
				<span className="videas-audio-card__cover">
					{ thumbnailUrl ? <img src={ thumbnailUrl } alt="" /> : <MusicGlyph /> }
				</span>
				<span className="videas-audio-card__text">
					<span className="videas-audio-card__title">{ title }</span>
					<span className="videas-audio-card__meta">{ meta }</span>
				</span>
				<span className="videas-audio-card__play" aria-hidden="true">
					<svg viewBox="0 0 24 24" focusable="false">
						<path d="M8 5v14l11-7z" />
					</svg>
				</span>
			</span>
		</div>
	);
}

/**
 * Glyphe « lecture » en SVG inline : les dashicons ne sont pas injectées dans
 * l'iframe du canevas de l'éditeur, une icône de police y resterait vide.
 */
function PlayGlyph() {
	return (
		<svg className="videas-play-glyph" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
			<path d="M8 5v14l11-7z" />
		</svg>
	);
}

/**
 * A media's title as a caption: mirror of Videas_Render::display_title(),
 * which strips a file's extension from a title that is still a file name.
 *
 * @param {string} title The media's title.
 * @return {string} The caption.
 */
function displayTitle( title ) {
	const raw = ( title || '' ).trim();
	const clean = raw.replace(
		/\.(jpe?g|png|gif|webp|avif|heic|heif|tiff?|bmp|svg|mp4|mov|m4v|webm|mkv|avi|mp3|m4a|wav|aac|ogg|flac|pdf)$/i,
		''
	);
	return clean || raw;
}

const TILE_PATHS = {
	play: 'M8 5.5v13l10.5-6.5z',
	document:
		'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6zm2 16H8v-2h8v2zm0-4H8v-2h8v2zm-3-5V3.5L18.5 9H13z',
	expand: 'M4 4h6v2H6v4H4V4zm10 0h6v6h-2V6h-4V4zM4 14h2v4h4v2H4v-6zm14 0h2v6h-6v-2h4v-4z',
};

/**
 * A tile's glyph: mirror of Videas_Render::glyph().
 *
 * @param {Object} props      Props.
 * @param {string} props.kind `play`, `document` or `expand`.
 */
function TileGlyph( { kind } ) {
	return (
		<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
			<path d={ TILE_PATHS[ kind ] || TILE_PATHS.play } />
		</svg>
	);
}

/**
 * A widget's cell as Videas_Render::widget_cell() draws it on the page: the
 * same classes, from style.scss, with a <span> for the <button>, since a
 * click in the editor selects the block.
 *
 * @param {Object}  props                 Props.
 * @param {Object}  props.item            The media (`title`, `thumbnailUrl`, `duration`, `description`).
 * @param {boolean} props.isImage         An image widget's cell.
 * @param {boolean} props.isList          A list's row.
 * @param {boolean} props.isLead          The featured layout's first media.
 * @param {string}  props.caption         Where the title goes.
 * @param {boolean} props.showDuration    The duration chip.
 * @param {boolean} props.showDescription A list's row shows the description.
 */
function WidgetCell( { item, isImage, isList, isLead, caption, showDuration, showDescription } ) {
	const title = displayTitle( item.title );
	const overlaid = ! isList && ( isLead || 'hover' === caption || 'overlay' === caption ) && !! title;
	const showTitle = isList ? 'none' !== caption : 'below' === caption && ! isLead;
	const summary = isLead && showDescription ? item.description : '';
	const duration = showDuration && ! isImage ? item.duration : '';
	const description = isList && showDescription ? item.description : '';
	// A widget in the pictures' own format: the tile takes the picture's ratio
	// once it has loaded, as view.js does on the page.
	const [ ownRatio, setOwnRatio ] = useState( '' );
	const onLoad = ( event ) => {
		const { naturalWidth, naturalHeight } = event.currentTarget;
		if ( naturalWidth > 0 && naturalHeight > 0 ) {
			setOwnRatio( `${ naturalWidth } / ${ naturalHeight }` );
		}
	};
	return (
		<div
			className={ `videas-widget__item${ isLead ? ' videas-widget__item--lead' : '' }` }
			style={ ownRatio ? { '--videas-tile-own-ratio': ownRatio } : undefined }
		>
			<div className={ `videas-widget__media videas-tile videas-tile--${ isImage ? 'image' : 'video' }` }>
				<span className="videas-tile__open">
					{ item.thumbnailUrl && (
						<img className="videas-tile__img" src={ item.thumbnailUrl } alt="" onLoad={ onLoad } />
					) }
					<span className="videas-tile__shade" aria-hidden="true"></span>
					{ isImage && (
						<span className="videas-tile__expand" aria-hidden="true">
							<TileGlyph kind="expand" />
						</span>
					) }
					{ ( ! isImage || duration || overlaid || summary ) && (
						<span className="videas-tile__foot" aria-hidden="true">
							{ ! isImage && (
								<span className="videas-tile__pill">
									<TileGlyph kind="play" />
								</span>
							) }
							{ overlaid && <span className="videas-tile__caption">{ title }</span> }
							{ summary && <span className="videas-tile__summary">{ summary }</span> }
							{ duration && <span className="videas-tile__duration">{ duration }</span> }
						</span>
					) }
				</span>
			</div>
			{ ( ( showTitle && title ) || description ) && (
				<span className="videas-widget__meta">
					{ showTitle && title && <span className="videas-widget__title">{ title }</span> }
					{ description && <span className="videas-widget__description">{ description }</span> }
				</span>
			) }
			{ isList && (
				<span className="videas-widget__go" aria-hidden="true">
					<TileGlyph kind={ isImage ? 'expand' : 'play' } />
				</span>
			) }
		</div>
	);
}

/**
 * A single media's popover thumbnail as Videas_Render::single_tile() draws it.
 *
 * @param {Object}  props              Props.
 * @param {string}  props.title        The caption.
 * @param {string}  props.thumbnailUrl The picture.
 * @param {string}  props.duration     A video's duration, or ''.
 * @param {string}  props.ratio        The block's ratio (« 16:9 »).
 * @param {string}  props.accent       The author's colour, or ''.
 * @param {string}  props.kind         The pill's glyph.
 * @param {boolean} props.showTitle    The title at the bottom.
 * @param {boolean} props.showDuration The duration at the bottom.
 */
function SingleTile( { title, thumbnailUrl, duration, ratio, accent, kind, showTitle, showDuration } ) {
	const shownTitle = showTitle ? title : '';
	const shownDuration = showDuration && 'play' === kind ? duration : '';
	const hasFoot = !! ( shownTitle || shownDuration );
	const style = { aspectRatio: ( ratio || '16:9' ).replace( ':', ' / ' ) };
	if ( accent ) {
		style[ '--videas-tile-accent' ] = accent;
	}
	return (
		<div className={ `videas-tile videas-tile--single${ hasFoot ? ' has-foot' : '' }` } style={ style }>
			<span className="videas-tile__open">
				<img className="videas-tile__img" src={ thumbnailUrl } alt="" />
				<span className="videas-tile__shade" aria-hidden="true"></span>
				<span className="videas-tile__pill" aria-hidden="true">
					<TileGlyph kind={ kind } />
				</span>
				{ hasFoot && (
					<span className="videas-tile__foot" aria-hidden="true">
						{ shownTitle && <span className="videas-tile__caption">{ shownTitle }</span> }
						{ shownDuration && <span className="videas-tile__duration">{ shownDuration }</span> }
					</span>
				) }
			</span>
		</div>
	);
}

/**
 * A widget type's glyph, inline for the same reason as PlayGlyph: a dashicon
 * in the canvas' iframe stays blank.
 *
 * @param {Object} props      Props.
 * @param {string} props.type `video`, `audio` or `image`.
 */
function WidgetTypeGlyph( { type } ) {
	const paths = {
		video: 'M4 5h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2zm6 4v6l5-3z',
		audio: 'M12 3v10.6A4 4 0 1 0 14 17V7h4V3z',
		image: 'M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zm1 13h14l-4.5-6-3.5 4.5-2.5-3z',
	};
	return (
		<svg className="videas-widget-types__glyph" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
			<path d={ paths[ type ] } />
		</svg>
	);
}

const TYPE_LABELS = {
	video: __( 'Video', 'videas' ),
	audio: __( 'Audio', 'videas' ),
	image: __( 'Image', 'videas' ),
	document: __( 'Document', 'videas' ),
	collection: __( 'Collection', 'videas' ),
};
const TYPE_CLS = {
	video: 't-video',
	audio: 't-audio',
	image: 't-image',
	document: 't-pdf',
	collection: 't-coll',
};

/**
 * The media's default embed, created on Videas the first time it is asked
 * for (the call is idempotent).
 *
 * @param {Object} asset Media from the picker.
 * @return {Promise<Object>} The embed; rejects when it cannot be played.
 */
async function embedFor( asset ) {
	const kind = 'collection' === asset.type ? 'collections' : 'assets';
	const embed = await apiFetch( { path: `/videas/v1/${ kind }/${ asset.id }/embed`, method: 'POST' } );
	if ( ! embed || ! embed.id ) {
		throw new Error( __( 'Could not load the player for this media.', 'videas' ) );
	}
	if ( false === embed.active ) {
		throw new Error( __( 'This media’s embed is turned off on Videas.', 'videas' ) );
	}
	return embed;
}

export default function Edit( { attributes, setAttributes } ) {
	const {
		embedId,
		assetType,
		title,
		thumbnailUrl,
		duration,
		itemCount,
		popoverShowTitle,
		popoverShowDuration,
		mode,
		aspectRatio,
		width,
		autoplay,
		muted,
		loop,
		controls,
		subtitles,
		triggerLabel,
		triggerType,
		triggerColor,
		theme,
		collectionSubtype,
		collectionLayout,
		autoPlayNext,
		shuffle,
		showPlaylist,
		showWaveform,
		enableSlideshow,
		slideshowDuration,
		enableZoom,
		enableDownload,
		enableFullscreen,
		widgetType,
		widgetItems,
		widgetLayout,
		widgetColumns,
		widgetGap,
		widgetRadius,
		widgetShowDuration,
		widgetShowDescription,
		widgetAutoplay,
		widgetInterval,
		widgetShowList,
		widgetShowNumbers,
		widgetAutoNext,
	} = attributes;

	const previewFrame = useRef( null );
	// Hauteur signalée par le player audio (postMessage). Null = pas encore reçue.
	const [ audioHeight, setAudioHeight ] = useState( null );

	// Type retenu pour la sélection multiple en cours ; vide = pas en train de
	// créer un widget.
	const [ widgetPick, setWidgetPick ] = useState( '' );
	const [ isChoosingType, setChoosingType ] = useState( false );

	const [ isBrowsing, setBrowsing ] = useState( false );
	const [ isResolving, setResolving ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ playerUrl, setPlayerUrl ] = useState( '' );
	// What the site's key holds; unknown (null) until the settings answer.
	const [ permissions, setPermissions ] = useState( null );

	const align = attributes.align;
	const isWide = 'wide' === align || 'full' === align;
	// La largeur va sur le wrapper (comme sur le front) pour que l'alignement
	// fonctionne. `maxWidth` n'est posé que sur une largeur fixe : sur une
	// largeur relative il écraserait la largeur de contenu du thème et sortirait
	// le bloc de la colonne de texte (même raisonnement que Videas_Render).
	const blockWidth = width || '100%';
	// Miroir de Videas_Render::is_audio_like() : hauteur pilotée par le player,
	// pas de ratio.
	const isAudioLike =
		'audio' === assetType || ( 'collection' === assetType && 'audios' === collectionSubtype );
	// A media with no thumbnail is opened by the button (Videas_Render::embed_tag()),
	// but an audio's « thumbnail » trigger is its card, which needs none.
	const hasThumbnail = !! thumbnailUrl;
	const isButtonTrigger =
		'popover' === mode && ( 'thumbnail' !== triggerType || ( ! hasThumbnail && ! isAudioLike ) );
	const defaultTriggerLabel = defaultTriggerLabelOf( assetType, collectionSubtype );
	const blockProps = useBlockProps( { style: wrapperStyle() } );

	// Miroir de Videas_Render::render_block() : le déclencheur bouton ne porte
	// pas de largeur (l'enveloppe se rétracte quand le thème la fait flotter),
	// et `maxWidth` n'est posé que sur une largeur fixe.
	function wrapperStyle() {
		if ( isButtonTrigger ) {
			return 'center' === align ? { textAlign: 'center' } : undefined;
		}
		if ( isWide ) {
			return undefined;
		}
		// Mirror of Videas_Render::is_portrait_default(): a 9:16 frame left at
		// the default width stops at a phone's width, centred unless it floats.
		if ( '9:16' === aspectRatio && '100%' === blockWidth && ! ( Array.isArray( widgetItems ) && widgetItems.length ) ) {
			const centred = 'left' !== align && 'right' !== align;
			return {
				width: '100%',
				maxWidth: PORTRAIT_MAX_WIDTH,
				...( centred ? { marginLeft: 'auto', marginRight: 'auto' } : {} ),
			};
		}
		return blockWidth.includes( '%' )
			? { width: blockWidth }
			: { width: blockWidth, maxWidth: '100%' };
	}
	const typeCls = TYPE_CLS[ assetType ] || 't-generic';
	const typeLabel = TYPE_LABELS[ assetType ] || assetType || __( 'Media', 'videas' );

	// Hôte du player (aperçu et lien « Ouvrir dans Videas ») et défauts du
	// site, appliqués une seule fois à un bloc encore vierge — sans quoi les
	// réglages « par défaut » de la page d'administration ne serviraient à rien.
	useEffect( () => {
		let cancelled = false;
		getShared( '/videas/v1/settings' )
			.then( ( s ) => {
				if ( cancelled || ! s ) {
					return;
				}
				setPlayerUrl( s.player_url || '' );
				setPermissions( Array.isArray( s.permissions ) ? s.permissions : null );

				const d = s.defaults;
				// « Vierge » = aucun média et tous les réglages concernés encore
				// à la valeur de block.json : on ne réécrit jamais un choix.
				const untouched =
					! attributes.embedId &&
					! ( attributes.widgetItems || [] ).length &&
					'inline' === attributes.mode &&
					'16:9' === attributes.aspectRatio &&
					false === attributes.autoplay;
				if ( ! d || ! untouched ) {
					return;
				}
				const patch = {};
				if ( 'popover' === d.mode ) {
					patch.mode = 'popover';
				}
				if ( d.ratio && d.ratio !== attributes.aspectRatio ) {
					patch.ratio = undefined;
					patch.aspectRatio = d.ratio;
				}
				if ( d.autoplay ) {
					patch.autoplay = true;
				}
				delete patch.ratio;
				if ( Object.keys( patch ).length ) {
					setAttributes( patch );
				}
			} )
			.catch( () => {} );
		return () => { cancelled = true; };
	}, [] );

	/**
	 * Builds the widget from the multiple selection.
	 *
	 * Each media needs its embed id for the loader: the calls are resolved in
	 * parallel, and the ones that fail are dropped silently rather than losing
	 * the whole selection.
	 *
	 * @param {Array} assets Médias choisis, dans l'ordre de clic.
	 */
	const onSelectMany = async ( assets ) => {
		setResolving( true );
		setError( '' );
		try {
			// A refusal that concerns every media — the key lacking the embed
			// permission — is worth saying as Videas' proxy words it.
			let refusal = null;
			const resolved = await Promise.all(
				assets.map( ( asset ) =>
					embedFor( asset )
						.then( ( embed ) => ( {
							embedId: embed.id,
							title: asset.name || '',
							thumbnailUrl: asset.thumbnail_url || '',
							// What a list's row shows under the title.
							description: asset.description || '',
							// For the page's VideoObject description.
							uploadDate: asset.created_at || '',
							duration: formatDuration( typeof asset.duration_ms === 'number' ? asset.duration_ms / 1000 : null ),
						} ) )
						.catch( ( e ) => {
							if ( e && 'missing_permission' === e.code ) {
								refusal = e;
							}
							return null;
						} )
				)
			);
			const items = resolved.filter( ( item ) => item && item.embedId );
			if ( ! items.length ) {
				setError( refusal ? refusal.message : __( 'None of the selected media could be prepared.', 'videas' ) );
				return;
			}
			const picked = WIDGET_TYPES.find( ( t ) => t.value === widgetPick );
			setAttributes( {
				widgetType: widgetPick,
				widgetItems: items,
				// Disposition par défaut adaptée au type : l'audio n'a pas de
				// vignette exploitable en grille.
				widgetLayout: picked ? picked.layout : 'grid',
				// Un widget n'a pas de média unique : on nettoie l'autre chemin.
				embedId: '',
				assetType: '',
				title: '',
				thumbnailUrl: '',
				description: '',
				uploadDate: '',
			} );
			if ( items.length < assets.length ) {
				setError(
					sprintf(
						/* translators: %d: number of media that could not be added. */
						_n(
							'%d media could not be added.',
							'%d media could not be added.',
							assets.length - items.length,
							'videas'
						),
						assets.length - items.length
					)
				);
			}
			setBrowsing( false );
			setWidgetPick( '' );
		} finally {
			setResolving( false );
		}
	};

	const onSelect = async ( asset ) => {
		setResolving( true );
		setError( '' );
		try {
			const embed = await embedFor( asset );
			setAttributes( {
				// The embed's id is what /embed.js reads as `data-videas-embed`.
				embedId: embed.id,
				assetType: asset.type || '',
				// The subtype decides which options apply to a collection.
				collectionSubtype: asset.subtype || '',
				title: asset.name || '',
				thumbnailUrl: asset.thumbnail_url || '',
				// For the page's VideoObject description.
				description: asset.description || '',
				uploadDate: asset.created_at || '',
				// What an audio's popover card shows beside its cover.
				duration: formatDuration( typeof asset.duration_ms === 'number' ? asset.duration_ms / 1000 : null ),
				itemCount: typeof asset.item_count === 'number' ? asset.item_count : 0,
			} );
			setBrowsing( false );
		} catch ( e ) {
			setError(
				e && e.message
					? e.message
					: __( 'Could not load the player for this media.', 'videas' )
			);
		} finally {
			setResolving( false );
		}
	};

	// Choosing a media lists the library and inserts its default embed: the
	// first of the two permissions the key lacks says why it is not offered.
	const pickBlockedBy = [ READ, EMBED ].find( ( permission ) => ! holds( permissions, permission ) );

	const isWidget = Array.isArray( widgetItems ) && widgetItems.length > 0;
	// A preset is active while every option it sets still holds.
	const isPresetActive = ( preset ) =>
		Object.entries( preset.patch ).every( ( [ key, value ] ) =>
			'widgetCaption' === key ? widgetCaptionOf( attributes ) === value : attributes[ key ] === value
		);
	const caps = capabilitiesOf( attributes );
	// Le loader force la lecture automatique à l'ouverture d'une fenêtre : la
	// bascule n'aurait aucun effet, ni en mode fenêtre ni dans un widget (dont
	// les cellules sont des déclencheurs de fenêtre).
	const showAutoplay =
		caps.playback && 'popover' !== attributes.mode && ! isWidget;
	const isCollection = 'collection' === assetType;
	// Sans sous-type (média inséré avant que l'API ne l'expose), on montre tout
	// plutôt que de masquer des réglages qui s'appliquent peut-être.
	const knownSubtype = isCollection && !! collectionSubtype;
	const showFor = ( subtype ) =>
		isCollection && ( ! knownSubtype || collectionSubtype === subtype );
	const layouts = ( knownSubtype && COLLECTION_LAYOUTS[ collectionSubtype ] ) || [];
	// Une disposition est active quand tous les attributs qu'elle écrit
	// correspondent aux valeurs courantes. Un `collectionLayout` vide vaut
	// `drawer`, le défaut du player.
	const isLayoutActive = ( layout ) =>
		Object.entries( layout.attrs ).every( ( [ key, value ] ) => {
			const current =
				'collectionLayout' === key ? collectionLayout || 'drawer' : attributes[ key ];
			return current === value;
		} );
	const layoutHelp = layouts.find( isLayoutActive )?.help;

	const isPopover = 'popover' === mode;
	// L'aperçu place le bouton comme le fait `text-align` sur le front.
	const triggerJustify = 'center' === align ? 'center' : 'flex-start';

	// Aperçu du widget audio : la première piste, sans la liste du player
	// puisque la carte dessine la sienne. Miroir de Videas_Render::audio_widget().
	const audioPreviewSrc = ( () => {
		const first = Array.isArray( widgetItems ) ? widgetItems[ 0 ] : null;
		if ( ! playerUrl || 'audio' !== widgetType || ! first?.embedId ) {
			return '';
		}
		const q = new URLSearchParams( {
			show_playlist: '0',
			muted: muted ? '1' : '0',
			loop: loop ? '1' : '0',
		} );
		if ( undefined !== showWaveform ) {
			q.set( 'show_waveform', showWaveform ? '1' : '0' );
		}
		if ( theme ) {
			q.set( 'theme', theme );
		}
		if ( triggerColor ) {
			// Le player audio lit `icon_color` (avec le dièse), pas `primary_color`.
			q.set( 'icon_color', triggerColor );
		}
		return `${ playerUrl }/embed/${ first.embedId }/?${ q.toString() }`;
	} )();

	// The preview is the embed page at the address the loader gives the public
	// page's frame. The same options as Videas_Render::embed_tag() for
	// this type, and of them only those that differ from the player's default
	// (PLAYER_DEFAULTS), serialized as the loader does: booleans as 1/0,
	// `primary_color` without its « # », `icon_color` with it.
	const previewSrc = ( () => {
		if ( ! playerUrl || ! embedId ) {
			return '';
		}
		const q = new URLSearchParams();
		const put = ( name, value ) => {
			if ( value === PLAYER_DEFAULTS[ name ] ) {
				return;
			}
			if ( 'boolean' === typeof value ) {
				q.set( name, value ? '1' : '0' );
			} else {
				q.set( name, String( value ) );
			}
		};

		// Mirror of Videas_Render::allowed_playback(), which CAPABILITIES is too.
		if ( caps.playback ) {
			put( 'auto_play', autoplay );
			put( 'muted', muted );
			put( 'loop', loop );
		}
		if ( caps.controls ) {
			put( 'controls', controls );
		}
		if ( caps.captions ) {
			put( 'show_captions', subtitles );
		}

		if ( theme && caps.theme ) {
			q.set( 'theme', theme );
		}
		if ( triggerColor ) {
			q.set( 'primary_color', triggerColor.replace( '#', '' ) );
			if ( isAudioLike ) {
				// L'audio ignore `primary_color` et lit `icon_color`.
				q.set( 'icon_color', triggerColor );
			}
		}

		if ( isCollection ) {
			// The options that apply to the subtype, as in the PHP.
			const relevant = COLLECTION_OPTION_KEYS[ collectionSubtype ] || Object.keys( COLLECTION_PARAMS );
			const current = {
				autoPlayNext,
				shuffle,
				showPlaylist,
				showWaveform,
				enableSlideshow,
				enableZoom,
				enableDownload,
				enableFullscreen,
			};
			relevant.forEach( ( key ) => put( COLLECTION_PARAMS[ key ], current[ key ] ) );
			if ( ( 'videos' === collectionSubtype || ! collectionSubtype ) && collectionLayout ) {
				put( 'collection_display_mode', collectionLayout );
			}
			if ( ( 'images' === collectionSubtype || ! collectionSubtype ) && slideshowDuration ) {
				put( 'slideshow_duration', slideshowDuration );
			}
		}

		return `${ playerUrl }/embed/${ embedId }/?${ q.toString() }`;
	} )();

	// L'audio n'a pas de ratio : le player mesure sa hauteur et la signale par
	// `videas:embed:resize`. Le loader du front applique ce message ; l'aperçu
	// utilise une iframe brute, il faut donc l'écouter ici — sinon la forme
	// d'onde et la liste de lecture sont coupées par une hauteur figée.
	useEffect( () => {
		setAudioHeight( null );
		const iframe = previewFrame.current;
		if ( ! iframe || ! isAudioLike || ! previewSrc ) {
			return undefined;
		}
		// Le bloc s'exécute dans la fenêtre principale mais son DOM vit dans
		// l'iframe du canevas : c'est celle-ci qui reçoit le message.
		const view = iframe.ownerDocument?.defaultView;
		if ( ! view ) {
			return undefined;
		}
		let expectedOrigin = '';
		try {
			expectedOrigin = new URL( previewSrc ).origin;
		} catch ( e ) {
			expectedOrigin = '';
		}
		const onMessage = ( event ) => {
			const data = event.data;
			if ( ! data || 'videas:embed:resize' !== data.type ) {
				return;
			}
			// Mêmes garde-fous que le loader : le message doit venir de notre
			// iframe, sur l'origine attendue.
			if ( event.source !== iframe.contentWindow ) {
				return;
			}
			if ( expectedOrigin && event.origin !== expectedOrigin ) {
				return;
			}
			if ( 'number' === typeof data.height && data.height > 0 ) {
				setAudioHeight( data.height );
			}
		};
		view.addEventListener( 'message', onMessage );
		return () => view.removeEventListener( 'message', onMessage );
	}, [ isAudioLike, previewSrc ] );

	return (
		<div { ...blockProps }>
			{ embedId && (
				<BlockControls>
					<ToolbarGroup>
						<ToolbarButton
							icon="update"
							label={ __( 'Replace media', 'videas' ) }
							onClick={ () => setBrowsing( true ) }
							disabled={ !! pickBlockedBy }
						/>
					</ToolbarGroup>
				</BlockControls>
			) }

			<InspectorControls>
				{ embedId && (
					<PanelBody title={ __( 'Media', 'videas' ) }>
						<div className="videas-mediaref">
							<span className={ `videas-mediaref__thumb ${ typeCls }` }>
								{ thumbnailUrl && <img src={ thumbnailUrl } alt="" /> }
							</span>
							<div className="videas-mediaref__meta">
								<span className="videas-mediaref__name">{ title }</span>
								<span className="videas-mediaref__type">{ typeLabel }</span>
							</div>
						</div>
						<div className="videas-mediaref__actions">
							<Button variant="secondary" onClick={ () => setBrowsing( true ) } disabled={ !! pickBlockedBy }>
								{ __( 'Replace', 'videas' ) }
							</Button>
							{ playerUrl && (
								<ExternalLink href={ `${ playerUrl }/embed/${ embedId }/` }>
									{ __( 'Open in Videas', 'videas' ) }
								</ExternalLink>
							) }
						</div>
						{ pickBlockedBy && (
							<p className="videas-hint">{ missingMessage( pickBlockedBy ) }</p>
						) }
					</PanelBody>
				) }

				<PanelBody title={ __( 'Display', 'videas' ) }>
					{ caps.mode && (
						<SelectControl
							label={ __( 'Mode', 'videas' ) }
							value={ mode }
							options={ [
								{ label: __( 'Inline', 'videas' ), value: 'inline' },
								{ label: __( 'Popover', 'videas' ), value: 'popover' },
							] }
							onChange={ ( v ) => setAttributes( { mode: v } ) }
							__nextHasNoMarginBottom
						/>
					) }
					{ isPopover && (
						<>
							<SelectControl
								label={ __( 'Trigger', 'videas' ) }
								value={ isButtonTrigger ? 'button' : 'thumbnail' }
								options={ [
									{ label: __( 'Button', 'videas' ), value: 'button' },
									isAudioLike
										? { label: __( 'Card', 'videas' ), value: 'thumbnail' }
										: { label: __( 'Thumbnail', 'videas' ), value: 'thumbnail', disabled: ! hasThumbnail },
								] }
								onChange={ ( v ) => setAttributes( { triggerType: v } ) }
								help={
									hasThumbnail || isAudioLike
										? __( 'What visitors click to open the player.', 'videas' )
										: __( 'This media has no thumbnail on Videas: visitors open it with a button.', 'videas' )
								}
								__nextHasNoMarginBottom
							/>
							{ ! isButtonTrigger && ! isAudioLike && (
								<>
									<ToggleControl
										label={ __( 'Show the title on the thumbnail', 'videas' ) }
										checked={ popoverShowTitle }
										onChange={ ( v ) => setAttributes( { popoverShowTitle: v } ) }
										__nextHasNoMarginBottom
									/>
									<ToggleControl
										label={ __( 'Show the duration on the thumbnail', 'videas' ) }
										checked={ popoverShowDuration }
										onChange={ ( v ) => setAttributes( { popoverShowDuration: v } ) }
										__nextHasNoMarginBottom
									/>
								</>
							) }
							{ isButtonTrigger && (
								<TextControl
									label={ __( 'Button label', 'videas' ) }
									value={ triggerLabel }
									onChange={ ( v ) => setAttributes( { triggerLabel: v } ) }
									placeholder={ defaultTriggerLabel || __( 'Watch the video', 'videas' ) }
									__nextHasNoMarginBottom
								/>
							) }
						</>
					) }
					{ caps.ratio && (
						<SelectControl
							label={ isWidget ? __( 'Player ratio', 'videas' ) : __( 'Aspect ratio', 'videas' ) }
							value={ aspectRatio }
							options={ RATIOS }
							onChange={ ( v ) => setAttributes( { aspectRatio: v } ) }
							help={ isWidget ? __( 'The shape of the player that opens. The tiles take the thumbnail format.', 'videas' ) : undefined }
							__nextHasNoMarginBottom
						/>
					) }
					{ ! ( isPopover && isButtonTrigger ) && (
						<TextControl
							label={ __( 'Width', 'videas' ) }
							value={ width }
							onChange={ ( v ) => setAttributes( { width: v } ) }
							help={ __( 'For example 100% or 640px.', 'videas' ) }
							__nextHasNoMarginBottom
						/>
					) }
				</PanelBody>

				{ isCollection && (
					<PanelBody title={ __( 'Collection', 'videas' ) }>
							{ layouts.length > 0 && (
							<BaseControl
								__nextHasNoMarginBottom
								id="videas-collection-layout"
								label={ __( 'Layout', 'videas' ) }
								help={ layoutHelp }
							>
								<div className="videas-layouts" role="radiogroup">
									{ layouts.map( ( layout ) => {
										const isActive = isLayoutActive( layout );
										return (
											<button
												key={ layout.label }
												type="button"
												role="radio"
												aria-checked={ isActive }
												className={ `videas-layouts__btn${ isActive ? ' is-active' : '' }` }
												onClick={ () => setAttributes( layout.attrs ) }
											>
												<LayoutGlyph frames={ layout.frames } />
												<span>{ layout.label }</span>
											</button>
										);
									} ) }
								</div>
							</BaseControl>
						) }
						{ showFor( 'videos' ) && (
							<ToggleControl
								label={ __( 'Play the next item automatically', 'videas' ) }
								checked={ autoPlayNext }
								onChange={ ( v ) => setAttributes( { autoPlayNext: v } ) }
								__nextHasNoMarginBottom
							/>
						) }
						{ ( showFor( 'videos' ) || showFor( 'audios' ) ) && (
							<ToggleControl
								label={ __( 'Shuffle the order', 'videas' ) }
								checked={ shuffle }
								onChange={ ( v ) => setAttributes( { shuffle: v } ) }
								__nextHasNoMarginBottom
							/>
						) }
						{ showFor( 'audios' ) && (
							<>
								<ToggleControl
									label={ __( 'Show the playlist', 'videas' ) }
									checked={ showPlaylist }
									onChange={ ( v ) => setAttributes( { showPlaylist: v } ) }
									__nextHasNoMarginBottom
								/>
								<ToggleControl
									label={ __( 'Show the waveform', 'videas' ) }
									checked={ showWaveform }
									onChange={ ( v ) => setAttributes( { showWaveform: v } ) }
									__nextHasNoMarginBottom
								/>
							</>
						) }
						{ showFor( 'images' ) && (
							<>
								<ToggleControl
									label={ __( 'Slideshow', 'videas' ) }
									checked={ enableSlideshow }
									onChange={ ( v ) => setAttributes( { enableSlideshow: v } ) }
									__nextHasNoMarginBottom
								/>
								{ enableSlideshow && (
									<RangeControl
										label={ __( 'Seconds per image', 'videas' ) }
										value={ slideshowDuration }
										onChange={ ( v ) => setAttributes( { slideshowDuration: v ?? 5 } ) }
										min={ 1 }
										max={ 30 }
										__nextHasNoMarginBottom
									/>
								) }
								<ToggleControl
									label={ __( 'Allow zooming', 'videas' ) }
									checked={ enableZoom }
									onChange={ ( v ) => setAttributes( { enableZoom: v } ) }
									__nextHasNoMarginBottom
								/>
							</>
						) }
						{ ( showFor( 'images' ) || showFor( 'documents' ) ) && (
							<ToggleControl
								label={ __( 'Allow downloading', 'videas' ) }
								checked={ enableDownload }
								onChange={ ( v ) => setAttributes( { enableDownload: v } ) }
								__nextHasNoMarginBottom
							/>
						) }
						<ToggleControl
							label={ __( 'Allow fullscreen', 'videas' ) }
							checked={ enableFullscreen }
							onChange={ ( v ) => setAttributes( { enableFullscreen: v } ) }
							__nextHasNoMarginBottom
						/>
					</PanelBody>
				) }

				{ isWidget && (
					<PanelBody title={ __( 'Widget', 'videas' ) }>
						{ 'audio' === widgetType ? (
							<>
								<ToggleControl
									label={ __( 'Show the track list', 'videas' ) }
									checked={ widgetShowList }
									onChange={ ( v ) => setAttributes( { widgetShowList: v } ) }
									help={ __( 'It replaces the list inside the player.', 'videas' ) }
									__nextHasNoMarginBottom
								/>
								{ widgetShowList && (
									<ToggleControl
										label={ __( 'Number the tracks', 'videas' ) }
										checked={ widgetShowNumbers }
										onChange={ ( v ) => setAttributes( { widgetShowNumbers: v } ) }
										__nextHasNoMarginBottom
									/>
								) }
								<ToggleControl
									label={ __( 'Show durations', 'videas' ) }
									checked={ widgetShowDuration }
									onChange={ ( v ) => setAttributes( { widgetShowDuration: v } ) }
									__nextHasNoMarginBottom
								/>
								<ToggleControl
									label={ __( 'Play the next track automatically', 'videas' ) }
									checked={ widgetAutoNext }
									onChange={ ( v ) => setAttributes( { widgetAutoNext: v } ) }
									__nextHasNoMarginBottom
								/>
								<p className="videas-hint">
									{ __( 'Cover, waveform and controls come from the Videas player. The card adds the track list around it.', 'videas' ) }
								</p>
							</>
						) : (
							<>
							<BaseControl
								__nextHasNoMarginBottom
								id="videas-widget-preset"
								label={ __( 'Style', 'videas' ) }
								help={
									PRESETS.find( ( p ) => isPresetActive( p ) )?.help ||
									__( 'Sets several options at once; each stays editable.', 'videas' )
								}
							>
								<div className="videas-layouts videas-layouts--rows videas-layouts--presets" role="radiogroup">
									{ PRESETS.map( ( preset ) => {
										const isActive = isPresetActive( preset );
										return (
											<button
												key={ preset.value }
												type="button"
												role="radio"
												aria-checked={ isActive }
												className={ `videas-layouts__btn${ isActive ? ' is-active' : '' }` }
												onClick={ () => setAttributes( preset.patch ) }
											>
												<LayoutGlyph frames={ preset.frames } />
												<span>{ preset.label }</span>
											</button>
										);
									} ) }
								</div>
							</BaseControl>
							<BaseControl
								__nextHasNoMarginBottom
								id="videas-widget-layout"
								label={ __( 'Layout', 'videas' ) }
								help={ WIDGET_LAYOUTS.find( ( l ) => l.value === widgetLayout )?.help }
							>
								<div className="videas-layouts videas-layouts--rows" role="radiogroup">
									{ WIDGET_LAYOUTS.map( ( item ) => {
										const isActive = item.value === widgetLayout;
										return (
											<button
												key={ item.value }
												type="button"
												role="radio"
												aria-checked={ isActive }
												className={ `videas-layouts__btn${ isActive ? ' is-active' : '' }` }
												onClick={ () => setAttributes( { widgetLayout: item.value } ) }
											>
												<LayoutGlyph frames={ item.frames } />
												<span>{ item.label }</span>
											</button>
										);
									} ) }
								</div>
							</BaseControl>
							{ [ 'grid', 'carousel', 'masonry' ].includes( widgetLayout ) && (
								<RangeControl
									label={ __( 'Columns', 'videas' ) }
									value={ widgetColumns }
									onChange={ ( v ) => setAttributes( { widgetColumns: v ?? 3 } ) }
									min={ 1 }
									max={ 6 }
									help={
										'masonry' === widgetLayout
											? __( 'Two columns below 600px, whatever the setting.', 'videas' )
											: __( 'One column below 600px, whatever the setting.', 'videas' )
									}
									__nextHasNoMarginBottom
								/>
							) }
							<RangeControl
								label={ __( 'Spacing', 'videas' ) }
								value={ widgetGap }
								onChange={ ( v ) => setAttributes( { widgetGap: v ?? 16 } ) }
								min={ 0 }
								max={ 48 }
								__nextHasNoMarginBottom
							/>
							{ ! [ 'playlist', 'masonry', 'justified' ].includes( widgetLayout ) && (
								<SelectControl
									label={ __( 'Thumbnail format', 'videas' ) }
									value={ widgetFormatOf( attributes ) }
									options={ TILE_FORMATS }
									onChange={ ( v ) => setAttributes( { widgetFormat: v } ) }
									help={ 'original' === widgetFormatOf( attributes ) ? __( 'Each picture keeps its own shape.', 'videas' ) : undefined }
									__nextHasNoMarginBottom
								/>
							) }
							<RangeControl
								label={ __( 'Corner radius', 'videas' ) }
								value={ widgetRadius }
								onChange={ ( v ) => setAttributes( { widgetRadius: v ?? 12 } ) }
								min={ 0 }
								max={ 24 }
								__nextHasNoMarginBottom
							/>
							{ 'slider' === widgetLayout && (
								<>
									<ToggleControl
										label={ __( 'Advance on its own', 'videas' ) }
										checked={ widgetAutoplay }
										onChange={ ( v ) => setAttributes( { widgetAutoplay: v } ) }
										help={ __( 'Stops as soon as the visitor interacts.', 'videas' ) }
										__nextHasNoMarginBottom
									/>
									{ widgetAutoplay && (
										<RangeControl
											label={ __( 'Seconds per media', 'videas' ) }
											value={ widgetInterval }
											onChange={ ( v ) => setAttributes( { widgetInterval: v ?? 5 } ) }
											min={ 1 }
											max={ 30 }
											__nextHasNoMarginBottom
										/>
									) }
								</>
							) }
							<SelectControl
								label={ __( 'Caption', 'videas' ) }
								value={
									'playlist' === widgetLayout && 'none' !== widgetCaptionOf( attributes )
										? 'below'
										: widgetCaptionOf( attributes )
								}
								options={
									'playlist' === widgetLayout
										? CAPTIONS.filter( ( c ) => 'below' === c.value || 'none' === c.value )
										: CAPTIONS
								}
								onChange={ ( v ) => setAttributes( { widgetCaption: v } ) }
								help={ __( 'The media’s title, as written on Videas.', 'videas' ) }
								__nextHasNoMarginBottom
							/>
							<ToggleControl
								label={ __( 'Show durations', 'videas' ) }
								checked={ widgetShowDuration }
								onChange={ ( v ) => setAttributes( { widgetShowDuration: v } ) }
								__nextHasNoMarginBottom
							/>
							{ ( 'playlist' === widgetLayout || 'featured' === widgetLayout ) && (
								<ToggleControl
									label={ __( 'Show descriptions', 'videas' ) }
									checked={ widgetShowDescription }
									onChange={ ( v ) => setAttributes( { widgetShowDescription: v } ) }
									help={ __( 'The description written on Videas, on two lines at most.', 'videas' ) }
									__nextHasNoMarginBottom
								/>
							) }
						</>
					) }
						{ 'image' === widgetType && (
							<p className="videas-hint">
								{ __( 'A click on a picture opens it in a viewer, with the others beside it.', 'videas' ) }
							</p>
						) }
						<p className="videas-hint">
							{ sprintf(
								/* translators: %d: number of media in the widget. */
								_n( '%d media in this widget.', '%d media in this widget.', widgetItems.length, 'videas' ),
								widgetItems.length
							) }
						</p>
						<Button
							variant="secondary"
							onClick={ () => {
								setWidgetPick( widgetType || 'video' );
								setBrowsing( true );
							} }
						>
							{ __( 'Change the selection', 'videas' ) }
						</Button>
					</PanelBody>
				) }

				{ ( caps.theme || caps.accent ) && (
					<PanelBody title={ __( 'Style', 'videas' ) } initialOpen={ false }>
						{ caps.theme && (
							<BaseControl
								__nextHasNoMarginBottom
								id="videas-theme"
								label={ __( 'Theme', 'videas' ) }
								help={ __( 'The default depends on the media type: dark for video, colourful for audio.', 'videas' ) }
							>
								<div className="videas-themes" role="radiogroup">
									{ THEMES.map( ( item ) => (
										<button
											key={ item.value || 'default' }
											type="button"
											role="radio"
											aria-checked={ item.value === theme }
											className={ `videas-themes__btn${ item.value === theme ? ' is-active' : '' }` }
											onClick={ () => setAttributes( { theme: item.value } ) }
										>
											<span className="videas-themes__swatch" style={ { background: item.bg } }>
												<span className="videas-themes__bar" style={ { background: item.fg } }></span>
											</span>
											<span>{ item.label }</span>
										</button>
									) ) }
								</div>
							</BaseControl>
						) }
						{ caps.accent && (
							<BaseControl
								__nextHasNoMarginBottom
								id="videas-accent-color"
								label={ __( 'Accent colour', 'videas' ) }
								help={ __( 'Player accent, and the popover trigger. Leave empty for the Videas default.', 'videas' ) }
							>
								<ColorPalette
									colors={ TRIGGER_COLORS }
									value={ triggerColor }
									onChange={ ( v ) => setAttributes( { triggerColor: v || '' } ) }
									enableAlpha={ false }
									clearable
								/>
							</BaseControl>
						) }
					</PanelBody>
				) }

				{ ( showAutoplay || caps.playback || caps.controls || caps.captions ) && (
					<PanelBody title={ __( 'Playback', 'videas' ) } initialOpen={ false }>
						{ showAutoplay && (
							<ToggleControl label={ __( 'Autoplay', 'videas' ) } checked={ autoplay } onChange={ ( v ) => setAttributes( { autoplay: v } ) } __nextHasNoMarginBottom />
						) }
						{ caps.playback && (
							<ToggleControl label={ __( 'Start muted', 'videas' ) } checked={ muted } onChange={ ( v ) => setAttributes( { muted: v } ) } __nextHasNoMarginBottom />
						) }
						{ caps.playback && (
							<ToggleControl label={ __( 'Loop playback', 'videas' ) } checked={ loop } onChange={ ( v ) => setAttributes( { loop: v } ) } __nextHasNoMarginBottom />
						) }
						{ caps.controls && (
							<ToggleControl label={ __( 'Show controls', 'videas' ) } checked={ controls } onChange={ ( v ) => setAttributes( { controls: v } ) } __nextHasNoMarginBottom />
						) }
						{ caps.captions && (
							<ToggleControl label={ __( 'Captions on by default', 'videas' ) } checked={ subtitles } onChange={ ( v ) => setAttributes( { subtitles: v } ) } __nextHasNoMarginBottom />
						) }
					</PanelBody>
				) }

				<PanelBody title={ __( 'Access', 'videas' ) } initialOpen={ false }>
					<p className="videas-hint">
						{ __( 'Access: if the embed is restricted to specific domains, allow this domain in your Videas embed settings.', 'videas' ) }
					</p>
				</PanelBody>
			</InspectorControls>

			{ error && (
				<Notice status="error" isDismissible={ false }>{ error }</Notice>
			) }

			{ ! embedId && ! isWidget ? (
				<Placeholder
					icon={ <VideasGlyph /> }
					label={ __( 'Videas', 'videas' ) }
					className="videas-placeholder"
					instructions={
						isChoosingType
							? __( 'Which kind of media should the widget hold?', 'videas' )
							: __( 'Insert one media, or build a widget from several.', 'videas' )
					}
				>
					{ isChoosingType ? (
						<div className="videas-widget-types">
							{ WIDGET_TYPES.map( ( item ) => (
								<button
									key={ item.value }
									type="button"
									className="videas-widget-types__btn"
									onClick={ () => {
										setWidgetPick( item.value );
										setChoosingType( false );
										setBrowsing( true );
									} }
								>
									<WidgetTypeGlyph type={ item.value } />
									<span>{ item.label }</span>
								</button>
							) ) }
							<Button variant="tertiary" onClick={ () => setChoosingType( false ) }>
								{ __( 'Cancel', 'videas' ) }
							</Button>
						</div>
					) : (
						<>
							{ pickBlockedBy && (
								<Notice status="warning" isDismissible={ false } className="videas-placeholder-notice">
									{ missingMessage( pickBlockedBy ) }
								</Notice>
							) }
							<Button
								variant="primary"
								onClick={ () => setBrowsing( true ) }
								disabled={ isResolving || !! pickBlockedBy }
							>
								{ isResolving ? <Spinner /> : __( 'Choose a media item', 'videas' ) }
							</Button>
							<Button
								variant="secondary"
								onClick={ () => setChoosingType( true ) }
								disabled={ !! pickBlockedBy }
							>
								{ __( 'Create a widget', 'videas' ) }
							</Button>
						</>
					) }
				</Placeholder>
			) : isWidget ? (
				<WidgetPreview
					items={ widgetItems }
					type={ widgetType }
					showList={ widgetShowList }
					showNumbers={ widgetShowNumbers }
					playerTheme={ theme }
					previewSrc={ audioPreviewSrc }
					layout={ widgetLayout }
					columns={ widgetColumns }
					gap={ widgetGap }
					accent={ triggerColor }
					format={ widgetFormatOf( attributes ) }
					radius={ widgetRadius }
					caption={ widgetCaptionOf( attributes ) }
					showDuration={ widgetShowDuration }
					showDescription={ widgetShowDescription }
				/>
			) : 'image' === assetType ? (
				<img
					className="videas-preview-image"
					src={ thumbnailUrl }
					alt={ title }
					style={ { maxWidth: '100%', width: '100%', height: 'auto', display: 'block' } }
				/>
			) : isPopover ? (
				<div
					className="videas-popover-preview"
					style={ isButtonTrigger ? { justifyContent: triggerJustify } : undefined }
				>
					{ isButtonTrigger ? (
						<span
							className="videas-popover-btn"
							style={ triggerColor ? { background: triggerColor } : undefined }
						>
							<PlayGlyph />
							{ triggerLabel || defaultTriggerLabel || __( 'Watch', 'videas' ) }
						</span>
					) : isAudioLike ? (
						<AudioCard
							title={ title || triggerLabel || defaultTriggerLabel }
							meta={ audioCardMeta( assetType, duration, itemCount ) }
							thumbnailUrl={ thumbnailUrl }
							accent={ triggerColor }
							dark={ 'dark' === theme }
						/>
					) : (
						<SingleTile
							title={ displayTitle( title ) }
							thumbnailUrl={ thumbnailUrl }
							duration={ duration }
							ratio={ aspectRatio }
							accent={ triggerColor }
							kind={
								'document' === assetType || ( 'collection' === assetType && 'documents' === collectionSubtype )
									? 'document'
									: 'collection' === assetType && 'images' === collectionSubtype
										? 'expand'
										: 'play'
							}
							showTitle={ popoverShowTitle }
							showDuration={ popoverShowDuration }
						/>
					) }
				</div>
			) : playerUrl ? (
				// Aperçu réel : iframe vers la page d'embed (le vrai player).
				<div
					className="videas-preview-frame"
					style={
						isAudioLike
							? { width: '100%' }
							: { width: '100%', aspectRatio: ( aspectRatio || '16:9' ).replace( ':', ' / ' ) }
					}
				>
					<iframe
						ref={ previewFrame }
						src={ previewSrc }
						title={ title || 'Videas' }
						allow="autoplay; fullscreen; picture-in-picture"
						allowFullScreen
						loading="lazy"
						style={ {
							border: 0,
							width: '100%',
							height: isAudioLike ? `${ audioHeight || 180 }px` : '100%',
							borderRadius: '8px',
						} }
					/>
				</div>
			) : (
				<div className="videas-preview-loading"><Spinner /></div>
			) }

			{ isBrowsing && (
				<MediaBrowser
					onSelect={ widgetPick ? onSelectMany : onSelect }
					onClose={ () => {
						setBrowsing( false );
						setWidgetPick( '' );
					} }
					isResolving={ isResolving }
					multiple={ !! widgetPick }
					lockedType={ widgetPick }
					permissions={ permissions }
				/>
			) }
		</div>
	);
}
