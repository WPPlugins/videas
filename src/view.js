/**
 * Script public du widget : câble les commandes des dispositions défilantes.
 *
 * Trois cas :
 * - **carrousel** : les flèches avancent d'une « page », c'est-à-dire de la
 *   largeur visible, donc du nombre de colonnes affichées. Bornage aux
 *   extrémités, avec les flèches neutralisées en bout de course, et une barre
 *   de progression sous la piste.
 * - **diaporama** : une diapositive à la fois, avec bouclage, la même barre
 *   et un défilement automatique optionnel.
 * - **audio** : une carte « lecteur + liste de pistes ». Le clic sur une piste
 *   réécrit la source de l'iframe, et la fin d'une piste enchaîne sur la
 *   suivante.
 *
 * Le défilement lui-même reste natif : ce script ne fait que piloter
 * `scrollTo`/`scrollBy`. Le glissement tactile, la molette et le clavier
 * fonctionnent donc sans lui, et le marqueur `data-videas-scroller` n'est posé
 * qu'une fois les commandes câblées — sans quoi la CSS les laisse masquées
 * plutôt que d'afficher des boutons inertes.
 */

import { justify } from './justify';

const SELECTOR = '.videas-widget--carousel, .videas-widget--slider';
const EPSILON = 2;

/**
 * How a scroll moves: at once for a visitor who asked for less motion.
 *
 * @return {string} `smooth` or `auto`.
 */
function scrollBehavior() {
	return window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches
		? 'auto'
		: 'smooth';
}

/**
 * Index de la diapositive la plus proche du bord gauche de la piste.
 *
 * @param {HTMLElement} track Piste défilante.
 * @return {number} Index courant.
 */
function currentIndex( track ) {
	const slides = Array.from( track.children );
	if ( ! slides.length ) {
		return 0;
	}
	let best = 0;
	let bestGap = Infinity;
	slides.forEach( ( slide, index ) => {
		const gap = Math.abs( slide.offsetLeft - track.offsetLeft - track.scrollLeft );
		if ( gap < bestGap ) {
			bestGap = gap;
			best = index;
		}
	} );
	return best;
}

/**
 * Fait défiler jusqu'à une diapositive, en bouclant aux extrémités.
 *
 * @param {HTMLElement} track Piste défilante.
 * @param {number}      index Index visé.
 */
function goToSlide( track, index ) {
	const slides = Array.from( track.children );
	if ( ! slides.length ) {
		return;
	}
	const target = ( index + slides.length ) % slides.length;
	track.scrollTo( {
		left: slides[ target ].offsetLeft - track.offsetLeft,
		behavior: scrollBehavior(),
	} );
}

/**
 * Avance d'une page, sans bouclage : un carrousel qui reviendrait au début
 * désorienterait, là où un diaporama l'assume.
 *
 * @param {HTMLElement} track     Piste défilante.
 * @param {number}      direction -1 ou 1.
 */
function goByPage( track, direction ) {
	track.scrollBy( { left: direction * track.clientWidth, behavior: scrollBehavior() } );
}

/**
 * Câble un widget défilant.
 *
 * @param {HTMLElement} root Racine du widget.
 */
function setUp( root ) {
	const track = root.querySelector( '.videas-widget__track' );
	const prev = root.querySelector( '.videas-widget__nav--prev' );
	const next = root.querySelector( '.videas-widget__nav--next' );
	if ( ! track || ! prev || ! next ) {
		return;
	}

	const isSlider = root.classList.contains( 'videas-widget--slider' );
	const bar = root.querySelector( '.videas-widget__progress-bar' );

	// The progress bar is the visible share of the track, where it stands.
	const progress = () => {
		if ( ! bar || track.scrollWidth <= 0 ) {
			return;
		}
		const size = Math.min( 1, track.clientWidth / track.scrollWidth );
		const start = Math.max( 0, Math.min( 1 - size, track.scrollLeft / track.scrollWidth ) );
		bar.style.setProperty( '--videas-progress-size', ( size * 100 ).toFixed( 2 ) + '%' );
		bar.style.setProperty( '--videas-progress-start', ( start * 100 ).toFixed( 2 ) + '%' );
	};

	// A carousel's arrows reflect the course left; a slider loops.
	const sync = () => {
		if ( isSlider ) {
			return;
		}
		prev.disabled = track.scrollLeft <= EPSILON;
		next.disabled =
			track.scrollLeft + track.clientWidth >= track.scrollWidth - EPSILON;
	};

	prev.addEventListener( 'click', () =>
		isSlider ? goToSlide( track, currentIndex( track ) - 1 ) : goByPage( track, -1 )
	);
	next.addEventListener( 'click', () =>
		isSlider ? goToSlide( track, currentIndex( track ) + 1 ) : goByPage( track, 1 )
	);

	// `scrollend` is not everywhere yet: the arrows wait for `scroll` to settle,
	// the bar follows every frame.
	let timer = null;
	let frame = 0;
	track.addEventListener( 'scroll', () => {
		window.clearTimeout( timer );
		timer = window.setTimeout( sync, 90 );
		if ( ! frame ) {
			frame = window.requestAnimationFrame( () => {
				frame = 0;
				progress();
			} );
		}
	}, { passive: true } );
	// A resize changes a page's width, so the course left and the bar.
	const refresh = () => {
		sync();
		progress();
	};
	window.addEventListener( 'resize', refresh );
	// The tiles' pictures load late and may change the track's width.
	if ( 'ResizeObserver' in window ) {
		new window.ResizeObserver( refresh ).observe( track );
	}

	root.dataset.videasScroller = 'on';
	refresh();

	const interval = Number( root.dataset.interval ) || 0;
	if ( isSlider && interval > 0 ) {
		const ticking = window.setInterval(
			() => goToSlide( track, currentIndex( track ) + 1 ),
			interval * 1000
		);
		// On s'arrête à la première intention du visiteur : reprendre ensuite lui
		// reprendrait la main.
		[ 'pointerdown', 'keydown', 'wheel' ].forEach( ( type ) =>
			root.addEventListener( type, () => window.clearInterval( ticking ), {
				once: true,
				passive: true,
			} )
		);
	}
}


/* --- Widget audio -------------------------------------------------------- */

/**
 * Câble une carte audio : changement de piste, hauteur pilotée par le player,
 * et enchaînement automatique.
 *
 * Le changement de piste réécrit `src` : le SDK du player sait lire, mettre en
 * pause et se déplacer, mais pas charger un autre média. On ajoute `auto_play`
 * pour que le clic enchaîne vraiment — c'est le geste du visiteur qui l'autorise.
 *
 * @param {HTMLElement} root Racine de la carte.
 */
function setUpAudio( root ) {
	const frame = root.querySelector( '.videas-audio__player iframe' );
	if ( ! frame ) {
		return;
	}
	const rows = Array.from( root.querySelectorAll( '.videas-audio__row' ) );
	const platform = root.dataset.platform || '';
	const params = root.dataset.params || '';
	const autoNext = '1' === root.dataset.autoNext;

	const play = ( index ) => {
		const row = rows[ index ];
		if ( ! row || ! platform ) {
			return;
		}
		rows.forEach( ( other, i ) => {
			other.classList.toggle( 'is-active', i === index );
			other.setAttribute( 'aria-current', i === index ? 'true' : 'false' );
		} );
		const query = params ? params + '&auto_play=1' : 'auto_play=1';
		frame.src = platform + '/embed/' + encodeURIComponent( row.dataset.embed ) + '/?' + query;
	};

	rows.forEach( ( row, index ) => row.addEventListener( 'click', () => play( index ) ) );

	const current = () => rows.findIndex( ( row ) => row.classList.contains( 'is-active' ) );

	window.addEventListener( 'message', ( event ) => {
		const data = event.data;
		if ( ! data || event.source !== frame.contentWindow ) {
			return;
		}
		// Le player mesure sa propre hauteur : sans cela la carte la tronque.
		if ( 'videas:embed:resize' === data.type && 'number' === typeof data.height ) {
			frame.style.height = data.height + 'px';
			return;
		}
		// Fin de piste : c'est ce message qui fait de la liste une vraie file
		// d'attente. On s'arrête à la dernière plutôt que de boucler.
		if ( autoNext && 'videas:embed:event' === data.type && 'ended' === data.event ) {
			const next = current() + 1;
			if ( next > 0 && next < rows.length ) {
				play( next );
			}
		}
	} );

	root.dataset.videasAudio = 'on';
}


/* --- Plugin-drawn triggers: the audio card and the tiles ----------------- */

/**
 * Wires a trigger the plugin draws in place of the loader's — an audio's card
 * (Videas_Render::audio_card()) or a tile (widget_cell(), single_tile()): a
 * click on it, or Enter and Space since it is a <button>, clicks the loader's
 * button trigger mounted hidden beside it. The loader has no API to open its
 * popover, and that button's own listener is what opens it.
 *
 * The overlay is the loader's and moves no focus: once it is gone, focus goes
 * back to the trigger, where a keyboard visitor left it.
 *
 * @param {HTMLElement} opener The plugin's <button>.
 */
function setUpOpener( opener ) {
	const host = opener.parentElement;
	opener.addEventListener( 'click', () => {
		const trigger = host && host.querySelector( '.videas-pop-trigger-btn' );
		if ( ! trigger ) {
			// The loader has not mounted yet, or did not load.
			return;
		}
		trigger.click();

		if ( ! ( 'MutationObserver' in window ) || ! document.querySelector( '.videas-pop-overlay' ) ) {
			return;
		}
		const watcher = new window.MutationObserver( () => {
			if ( ! document.querySelector( '.videas-pop-overlay' ) ) {
				watcher.disconnect();
				opener.focus( { preventScroll: true } );
			}
		} );
		watcher.observe( document.body, { childList: true } );
	} );
	opener.dataset.videasCard = 'on';
}


/**
 * Makes a list's whole row open its media: a click outside the tile clicks
 * the tile's own button, which stays the one in the tab order.
 *
 * @param {HTMLElement} row The row (`.videas-widget__item`).
 */
function setUpRow( row ) {
	const opener = row.querySelector( '[data-videas-opens], [data-videas-viewer]' );
	if ( ! opener ) {
		return;
	}
	row.addEventListener( 'click', ( event ) => {
		if ( ! opener.contains( event.target ) ) {
			opener.click();
		}
	} );
	row.dataset.videasRow = 'on';
}


/* --- Progressive loading ------------------------------------------------ */

/**
 * Fades a tile's picture in once it has loaded: the tile already holds its
 * box and its #fbf9ff tint, so nothing jumps. A tile of a widget in the
 * pictures' own format takes the picture's ratio then, a 4:3 box until.
 *
 * A picture already there when the script runs is left alone: fading it out
 * to fade it back in would only blink.
 *
 * @param {HTMLImageElement} img The tile's picture.
 */
function setUpPicture( img ) {
	img.dataset.videasPicture = 'on';
	// On the item rather than the tile: a justified gallery sizes the item.
	const tile = img.closest( '.videas-widget__item' ) || img.closest( '.videas-tile' );
	const ownRatio = !! img.closest( '.videas-widget--original' );
	const settle = () => {
		img.classList.remove( 'is-loading' );
		if ( ownRatio && tile && img.naturalWidth > 0 && img.naturalHeight > 0 ) {
			tile.style.setProperty( '--videas-tile-own-ratio', img.naturalWidth + ' / ' + img.naturalHeight );
		}
	};
	if ( img.complete ) {
		settle();
		return;
	}
	img.classList.add( 'is-loading' );
	img.addEventListener( 'load', settle, { once: true } );
	img.addEventListener( 'error', () => img.classList.remove( 'is-loading' ), { once: true } );
}


/**
 * Lays a justified gallery's rows out (justify.js), again whenever its width
 * changes or one of its pictures loads and tells its ratio.
 *
 * @param {HTMLElement} root The gallery.
 */
function setUpJustified( root ) {
	let frame = 0;
	const layout = () => {
		if ( frame ) {
			return;
		}
		frame = window.requestAnimationFrame( () => {
			frame = 0;
			justify( root );
		} );
	};
	// `load` does not bubble, but it is seen on the way down.
	root.addEventListener( 'load', layout, true );
	if ( 'ResizeObserver' in window ) {
		new window.ResizeObserver( layout ).observe( root );
	} else {
		window.addEventListener( 'resize', layout );
	}
	root.dataset.videasJustified = 'on';
	layout();
}


/* --- Image viewer ------------------------------------------------------- */

const VIEWER_ICONS = {
	close: 'M19 6.41 17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z',
	previous: 'M15.4 7.4 14 6l-6 6 6 6 1.4-1.4L10.8 12z',
	next: 'M8.6 16.6 10 18l6-6-6-6-1.4 1.4L13.2 12z',
	fullscreen: 'M4 4h6v2H6v4H4V4zm10 0h6v6h-2V6h-4V4zM4 14h2v4h4v2H4v-6zm14 0h2v6h-6v-2h4v-4z',
};

/**
 * Builds one of the viewer's buttons.
 *
 * @param {string} name  Its class modifier and icon.
 * @param {string} label Its accessible name.
 * @return {HTMLButtonElement} The button.
 */
function viewerButton( name, label ) {
	const button = document.createElement( 'button' );
	button.type = 'button';
	button.className = 'videas-viewer__btn videas-viewer__btn--' + name;
	button.setAttribute( 'aria-label', label );
	button.innerHTML =
		'<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="' + VIEWER_ICONS[ name ] + '"/></svg>';
	return button;
}

/**
 * Opens an image widget's pictures in the plugin's viewer, over the page:
 * arrows, the keyboard (← → Esc), a swipe on a touch screen, a « 3 / 12 »
 * counter, the caption, a strip of thumbnails and full screen. Focus stays in
 * the viewer and goes back to the tile it was opened from.
 *
 * The picture is the thumbnail URL the widget holds, the largest it has.
 *
 * @param {HTMLElement} root   The widget.
 * @param {number}      start  The picture to show first.
 * @param {HTMLElement} opener The tile that opened it.
 */
function openViewer( root, start, opener ) {
	const links = Array.from( root.querySelectorAll( '[data-videas-viewer]' ) );
	const pictures = links.map( ( link ) => ( { src: link.href, title: link.dataset.title || '' } ) );
	if ( ! pictures.length ) {
		return;
	}
	let labels = {};
	try {
		labels = JSON.parse( root.dataset.videasViewerLabels || '{}' );
	} catch ( e ) {
		labels = {};
	}
	const say = ( key, fallback ) => labels[ key ] || fallback;
	const many = pictures.length > 1;

	const viewer = document.createElement( 'div' );
	viewer.className = 'videas-viewer';
	viewer.setAttribute( 'role', 'dialog' );
	viewer.setAttribute( 'aria-modal', 'true' );
	viewer.setAttribute( 'aria-label', say( 'dialog', 'Image viewer' ) );

	const bar = document.createElement( 'div' );
	bar.className = 'videas-viewer__bar';
	const counter = document.createElement( 'span' );
	counter.className = 'videas-viewer__counter';
	counter.setAttribute( 'aria-live', 'polite' );
	bar.appendChild( counter );
	const canFullscreen = !! ( document.fullscreenEnabled && viewer.requestFullscreen );
	const fullscreen = canFullscreen ? viewerButton( 'fullscreen', say( 'fullscreen', 'Full screen' ) ) : null;
	if ( fullscreen ) {
		bar.appendChild( fullscreen );
	}
	const close = viewerButton( 'close', say( 'close', 'Close' ) );
	bar.appendChild( close );

	const stage = document.createElement( 'div' );
	stage.className = 'videas-viewer__stage';
	const prev = viewerButton( 'previous', say( 'previous', 'Previous image' ) );
	const next = viewerButton( 'next', say( 'next', 'Next image' ) );
	const figure = document.createElement( 'figure' );
	figure.className = 'videas-viewer__figure';
	const img = document.createElement( 'img' );
	img.className = 'videas-viewer__img';
	img.decoding = 'async';
	const caption = document.createElement( 'figcaption' );
	caption.className = 'videas-viewer__caption';
	figure.appendChild( img );
	figure.appendChild( caption );
	if ( many ) {
		stage.appendChild( prev );
	}
	stage.appendChild( figure );
	if ( many ) {
		stage.appendChild( next );
	}

	const strip = document.createElement( 'div' );
	strip.className = 'videas-viewer__strip';
	const thumbs = pictures.map( ( picture, index ) => {
		const thumb = document.createElement( 'button' );
		thumb.type = 'button';
		thumb.className = 'videas-viewer__thumb';
		thumb.setAttribute( 'aria-label', say( 'show', 'Show image %d' ).replace( '%d', String( index + 1 ) ) );
		const small = document.createElement( 'img' );
		small.src = picture.src;
		small.alt = '';
		small.loading = 'lazy';
		thumb.appendChild( small );
		thumb.addEventListener( 'click', () => show( index ) );
		strip.appendChild( thumb );
		return thumb;
	} );

	viewer.appendChild( bar );
	viewer.appendChild( stage );
	if ( many ) {
		viewer.appendChild( strip );
	}

	let current = 0;
	function show( index ) {
		current = ( index + pictures.length ) % pictures.length;
		const picture = pictures[ current ];
		img.src = picture.src;
		img.alt = picture.title;
		caption.textContent = picture.title;
		caption.hidden = ! picture.title;
		counter.textContent = say( 'counter', '%1$d / %2$d' )
			.replace( '%1$d', String( current + 1 ) )
			.replace( '%2$d', String( pictures.length ) );
		thumbs.forEach( ( thumb, i ) => thumb.setAttribute( 'aria-current', i === current ? 'true' : 'false' ) );
		if ( many ) {
			thumbs[ current ].scrollIntoView( { block: 'nearest', inline: 'nearest' } );
			// The neighbours are ready before they are asked for.
			[ current - 1, current + 1 ].forEach( ( i ) => {
				new window.Image().src = pictures[ ( i + pictures.length ) % pictures.length ].src;
			} );
		}
	}

	const previousOverflow = document.documentElement.style.overflow;
	const shut = () => {
		document.removeEventListener( 'keydown', onKey, true );
		if ( document.fullscreenElement === viewer && document.exitFullscreen ) {
			document.exitFullscreen().catch( () => {} );
		}
		document.documentElement.style.overflow = previousOverflow;
		viewer.remove();
		if ( opener ) {
			opener.focus( { preventScroll: true } );
		}
	};

	// The focusable elements, for the focus to go round in the viewer.
	const focusables = () =>
		Array.from( viewer.querySelectorAll( 'button' ) ).filter( ( el ) => ! el.hidden && el.offsetParent !== null );

	function onKey( event ) {
		if ( 'Escape' === event.key ) {
			// In full screen the browser leaves it first, on its own.
			if ( ! document.fullscreenElement ) {
				event.preventDefault();
				shut();
			}
			return;
		}
		if ( many && 'ArrowLeft' === event.key ) {
			event.preventDefault();
			show( current - 1 );
		} else if ( many && 'ArrowRight' === event.key ) {
			event.preventDefault();
			show( current + 1 );
		} else if ( 'Tab' === event.key ) {
			const list = focusables();
			if ( ! list.length ) {
				return;
			}
			const first = list[ 0 ];
			const last = list[ list.length - 1 ];
			const inside = viewer.contains( document.activeElement );
			if ( event.shiftKey && ( document.activeElement === first || ! inside ) ) {
				event.preventDefault();
				last.focus();
			} else if ( ! event.shiftKey && ( document.activeElement === last || ! inside ) ) {
				event.preventDefault();
				first.focus();
			}
		}
	}

	prev.addEventListener( 'click', () => show( current - 1 ) );
	next.addEventListener( 'click', () => show( current + 1 ) );
	close.addEventListener( 'click', shut );
	if ( fullscreen ) {
		fullscreen.addEventListener( 'click', () => {
			if ( document.fullscreenElement ) {
				document.exitFullscreen().catch( () => {} );
			} else {
				viewer.requestFullscreen().catch( () => {} );
			}
		} );
	}
	// A click on the backdrop, outside the picture and the controls, closes.
	stage.addEventListener( 'click', ( event ) => {
		if ( event.target === stage ) {
			shut();
		}
	} );

	// A swipe across the picture.
	let startX = null;
	let startY = 0;
	stage.addEventListener( 'pointerdown', ( event ) => {
		startX = event.clientX;
		startY = event.clientY;
	} );
	stage.addEventListener( 'pointerup', ( event ) => {
		if ( null === startX || ! many ) {
			return;
		}
		const dx = event.clientX - startX;
		const dy = event.clientY - startY;
		startX = null;
		if ( Math.abs( dx ) > 40 && Math.abs( dx ) > Math.abs( dy ) ) {
			show( dx < 0 ? current + 1 : current - 1 );
		}
	} );

	document.addEventListener( 'keydown', onKey, true );
	document.documentElement.style.overflow = 'hidden';
	document.body.appendChild( viewer );
	show( start );
	close.focus( { preventScroll: true } );
}

/**
 * Wires an image widget: a click on a picture opens the viewer, rather than
 * following the link to the picture alone.
 *
 * @param {HTMLElement} root The widget.
 */
function setUpViewer( root ) {
	root.addEventListener( 'click', ( event ) => {
		const link = event.target.closest( '[data-videas-viewer]' );
		if ( ! link || ! root.contains( link ) || event.ctrlKey || event.metaKey || event.shiftKey ) {
			return;
		}
		event.preventDefault();
		const links = Array.from( root.querySelectorAll( '[data-videas-viewer]' ) );
		openViewer( root, Math.max( 0, links.indexOf( link ) ), link );
	} );
	// Not `videasViewer`: `data-videas-viewer` is what marks a picture's link,
	// and the root carrying it would make any click in it — an arrow, a gap —
	// open the viewer.
	root.dataset.videasViewerReady = 'on';
}


/* --- Garde-fou : embed qui vole le focus au chargement ------------------- */

/**
 * Empêche un embed de faire défiler la page vers lui au chargement.
 *
 * Le lecteur audio appelle `focus()` sur son conteneur dans son `onMounted`
 * (`AudioPlayer.vue`). Depuis une iframe, ce focus remonte : le navigateur fait
 * défiler la page hôte pour révéler l'iframe, et le visiteur se retrouve
 * propulsé au milieu de l'article sans avoir rien demandé. Le lecteur vidéo,
 * lui, ne le fait pas.
 *
 * Correctif réel attendu côté player ; en attendant, on annule le saut. On
 * n'intervient que si trois conditions sont réunies : aucune interaction du
 * visiteur, l'élément actif est une iframe **à nous**, et la position a bougé.
 * Un défilement légitime (restauration du navigateur, ancre, clic) est donc
 * respecté, et sert même de nouvelle référence.
 */
function guardScrollTheft() {
	let userActed = false;
	let anchor = window.scrollY;

	const mark = () => {
		userActed = true;
	};
	[ 'pointerdown', 'keydown', 'wheel', 'touchstart' ].forEach( ( type ) =>
		window.addEventListener( type, mark, { once: true, passive: true } )
	);

	const isOurs = ( el ) =>
		el &&
		'IFRAME' === el.tagName &&
		( 0 === ( el.id || '' ).indexOf( 'videas-' ) ||
			el.closest( '.videas-embed, .videas-audio__player' ) );

	const onScroll = () => {
		if ( userActed ) {
			anchor = window.scrollY;
			return;
		}
		if ( isOurs( document.activeElement ) && window.scrollY !== anchor ) {
			document.activeElement.blur();
			window.scrollTo( 0, anchor );
			return;
		}
		anchor = window.scrollY;
	};

	window.addEventListener( 'scroll', onScroll, { passive: true } );
	// Les lecteurs sont montés bien avant : passé ce délai, le garde-fou n'a
	// plus lieu d'être et ne doit surtout pas contrarier le visiteur.
	window.setTimeout( () => window.removeEventListener( 'scroll', onScroll ), 15000 );
}

function init() {
	guardScrollTheft();

	document.querySelectorAll( SELECTOR ).forEach( ( root ) => {
		if ( 'on' !== root.dataset.videasScroller ) {
			setUp( root );
		}
	} );
	document.querySelectorAll( '.videas-audio-card, [data-videas-opens]' ).forEach( ( opener ) => {
		if ( 'on' !== opener.dataset.videasCard ) {
			setUpOpener( opener );
		}
	} );
	document.querySelectorAll( '.videas-tile__img' ).forEach( ( img ) => {
		if ( 'on' !== img.dataset.videasPicture ) {
			setUpPicture( img );
		}
	} );
	document.querySelectorAll( '[data-videas-viewer-labels]' ).forEach( ( root ) => {
		if ( 'on' !== root.dataset.videasViewerReady ) {
			setUpViewer( root );
		}
	} );
	document.querySelectorAll( '.videas-widget--justified' ).forEach( ( root ) => {
		if ( 'on' !== root.dataset.videasJustified ) {
			setUpJustified( root );
		}
	} );
	document.querySelectorAll( '.videas-widget--playlist .videas-widget__item' ).forEach( ( row ) => {
		if ( 'on' !== row.dataset.videasRow ) {
			setUpRow( row );
		}
	} );
	document.querySelectorAll( '.videas-audio' ).forEach( ( root ) => {
		if ( 'on' !== root.dataset.videasAudio ) {
			setUpAudio( root );
		}
	} );
}

if ( 'loading' === document.readyState ) {
	document.addEventListener( 'DOMContentLoaded', init );
} else {
	init();
}
