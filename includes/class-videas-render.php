<?php
/**
 * Player rendering, shared by the Gutenberg block and the shortcode: one
 * `data-videas-embed` placeholder per embed, and the player's `/embed.js`
 * loader enqueued once per page.
 *
 * The player is not duplicated: the remote loader mounts the iframe in each
 * placeholder and runs the postMessage channel. See the developer doc
 * docs/contrat-embed-player.md.
 *
 * @package Videas
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Génère le balisage d'intégration.
 */
class Videas_Render {

	/**
	 * Hauteur initiale d'un embed audio, en pixels. Le player corrige ensuite la
	 * hauteur réelle par postMessage ; cette valeur évite juste le saut de mise
	 * en page avant son premier message.
	 */
	const AUDIO_HEIGHT = '180';

	/**
	 * The page's videos, for its VideoObject description (print_video_schema()),
	 * keyed on their embed so that a video shown twice is described once.
	 *
	 * @var array
	 */
	private static $videos = array();

	/**
	 * Options de lecture acceptées par un type de média.
	 *
	 * Miroir de CAPABILITIES côté éditeur, lui-même tiré de
	 * `PRESET_KEYS_BY_TYPE` (ce que le player expose par type). Émettre une
	 * option qu'un type ignore n'est pas neutre : cela écrase le préréglage
	 * d'embed configuré côté Videas.
	 *
	 * @param array $atts Options d'affichage (dont `type` et `collection_subtype`).
	 * @return array Drapeaux autorisés parmi autoplay/muted/loop/controls/subtitles.
	 */
	private static function allowed_playback( array $atts ) {
		$type    = isset( $atts['type'] ) ? $atts['type'] : '';
		$subtype = isset( $atts['collection_subtype'] ) ? $atts['collection_subtype'] : '';
		$key     = ( 'collection' === $type && '' !== $subtype ) ? 'collection:' . $subtype : $type;

		$matrix = array(
			'video'                => array( 'autoplay', 'muted', 'loop', 'controls', 'subtitles' ),
			'audio'                => array( 'autoplay', 'muted', 'loop' ),
			'image'                => array(),
			'document'             => array(),
			'collection:videos'    => array(),
			'collection:audios'    => array( 'autoplay', 'muted', 'loop' ),
			'collection:images'    => array( 'subtitles' ),
			'collection:documents' => array(),
		);

		// Type inconnu : tout autoriser plutôt que de brider à tort.
		return array_key_exists( $key, $matrix )
			? $matrix[ $key ]
			: array( 'autoplay', 'muted', 'loop', 'controls', 'subtitles' );
	}

	/**
	 * Indique si le média se dimensionne comme de l'audio (hauteur pilotée par
	 * le player) plutôt que par un ratio : un audio, ou une collection d'audios.
	 *
	 * @param array $atts Options d'affichage.
	 * @return bool
	 */
	private static function is_audio_like( array $atts ) {
		$type = isset( $atts['type'] ) ? $atts['type'] : '';
		if ( 'audio' === $type ) {
			return true;
		}
		$subtype = isset( $atts['collection_subtype'] ) ? $atts['collection_subtype'] : '';
		return 'collection' === $type && 'audios' === $subtype;
	}

	/**
	 * How wide a 9:16 block at the default width may grow: about a phone's
	 * width, which is the frame such a video was shot for.
	 */
	const PORTRAIT_MAX_WIDTH = '400px';

	/**
	 * Whether the block is a vertical (9:16) frame left at the default width.
	 *
	 * @param array $attributes Block attributes.
	 * @return bool
	 */
	private static function is_portrait_default( array $attributes ) {
		$ratio = isset( $attributes['aspectRatio'] ) ? $attributes['aspectRatio'] : '';
		$width = ( isset( $attributes['width'] ) && '' !== $attributes['width'] ) ? $attributes['width'] : '100%';
		return '9:16' === $ratio && '100%' === $width && empty( $attributes['widgetItems'] );
	}

	/**
	 * Whether the media is a document, or a collection of documents.
	 *
	 * @param array $atts Display options (`type` and `collection_subtype` among them).
	 * @return bool
	 */
	private static function is_document_like( array $atts ) {
		$type    = isset( $atts['type'] ) ? $atts['type'] : '';
		$subtype = isset( $atts['collection_subtype'] ) ? $atts['collection_subtype'] : '';
		return 'document' === $type || ( 'collection' === $type && 'documents' === $subtype );
	}

	/**
	 * Whether the media's player takes a theme: every one but a document and a
	 * collection of documents, as CAPABILITIES says on the editor's side.
	 *
	 * @param array $atts Display options (`type` and `collection_subtype` among them).
	 * @return bool
	 */
	private static function allows_theme( array $atts ) {
		$type    = isset( $atts['type'] ) ? $atts['type'] : '';
		$subtype = isset( $atts['collection_subtype'] ) ? $atts['collection_subtype'] : '';
		return 'document' !== $type && ! ( 'collection' === $type && 'documents' === $subtype );
	}

	/**
	 * Builds an embed's placeholder, which the loader enqueued beside it mounts.
	 *
	 * Every option is written as `data-videas-<name>`: the loader reads a
	 * placeholder's options with that prefix and no other, taking `<name>` for
	 * the script snippet's `data-<name>` (`frontend/src/entries/loaders/main.ts`
	 * in Videas, `placeholderOptions`), because the element is the host page's
	 * and an unprefixed `data-theme` may be its own. The names and the values
	 * are the ones `parseEmbedOptionsFromDataset` (`embedSrc.ts`) and the loader's
	 * popover read; an attribute either does not know is ignored without a word.
	 * See docs/contrat-embed-player.md.
	 *
	 * @param array $atts {
	 *     Display options.
	 *
	 *     @type string $embed         The embed's uid (required).
	 *     @type string $mode          'inline' | 'popover'.
	 *     @type string $ratio         A ratio such as '16:9'.
	 *     @type string $width         A CSS width (e.g. '100%').
	 *     @type bool   $autoplay      Autoplay.
	 *     @type bool   $muted         Start muted.
	 *     @type bool   $loop          Loop.
	 *     @type bool   $controls      Show the controls.
	 *     @type bool   $subtitles     Captions on by default.
	 *     @type string $trigger       Popover: 'button' | 'thumbnail'.
	 *     @type string $trigger_label Popover with a button: its label.
	 *     @type string $thumbnail     Popover with a thumbnail: the picture's URL.
	 *     @type string $color         Accent colour (hex): the trigger and the player.
	 *     @type string $theme         'light' | 'dark' | 'colorful'.
	 *     @type string $type          The media's type ('audio' changes the sizing).
	 * }
	 * @return string HTML, or an empty string without an embed.
	 */
	public static function embed_tag( array $atts ) {
		$embed = isset( $atts['embed'] ) ? sanitize_text_field( $atts['embed'] ) : '';
		if ( '' === $embed ) {
			return '';
		}

		$settings = Videas_Settings::get();
		$player   = Videas_Settings::player_url();

		$mode  = ( isset( $atts['mode'] ) && 'popover' === $atts['mode'] ) ? 'popover' : 'inline';
		$ratio = isset( $atts['ratio'] ) && '' !== $atts['ratio'] ? $atts['ratio'] : $settings['default_ratio'];
		$width = isset( $atts['width'] ) && '' !== $atts['width'] ? $atts['width'] : '100%';

		// Each key is written as `data-videas-<key>`; the values are strings.
		// `embed-url` is the embed page, which the loader takes only when its
		// own address is not the published `/embed.js` — an optimizer combined
		// it into a file of the site, or moved it to a CDN —, and only when it
		// is `/embed/<uid>/` for this uid.
		$options = array(
			'embed'     => $embed,
			'embed-url' => $player . '/embed/' . rawurlencode( $embed ) . '/',
			'width'     => sanitize_text_field( $width ),
		);

		// Audio has no ratio: the player measures its own height and posts it,
		// hence `height` and `auto-resize`. In a popover that marker also opens
		// a narrow card instead of a 16:9 box.
		if ( self::is_audio_like( $atts ) ) {
			$options['height']      = self::AUDIO_HEIGHT;
			$options['auto-resize'] = '1';
		} else {
			$options['aspect-ratio'] = self::aspect_ratio_to_css( sanitize_text_field( $ratio ) );
		}

		// The player's options: its camelCase key in kebab case
		// (`EMBED_OPTION_META`), and a boolean as `1` or `0`.
		$flag_options = array(
			'autoplay'  => 'auto-play',
			'muted'     => 'muted',
			'loop'      => 'loop',
			'controls'  => 'controls',
			'subtitles' => 'show-captions',
		);
		$allowed      = self::allowed_playback( $atts );
		foreach ( $flag_options as $flag => $name ) {
			if ( array_key_exists( $flag, $atts ) && in_array( $flag, $allowed, true ) ) {
				$options[ $name ] = $atts[ $flag ] ? '1' : '0';
			}
		}

		if ( ! empty( $atts['theme'] ) && self::allows_theme( $atts ) ) {
			$themes = array( 'light', 'dark', 'colorful' );
			if ( in_array( $atts['theme'], $themes, true ) ) {
				$options['theme'] = $atts['theme'];
			}
		}

		// A collection's layout and options. One left out leaves the player on
		// its preset, then on its default.
		if ( ! empty( $atts['layout'] ) ) {
			$layouts = array( 'drawer', 'bottom-bar', 'sidebar' );
			if ( in_array( $atts['layout'], $layouts, true ) ) {
				$options['collection-display-mode'] = $atts['layout'];
			}
		}

		$collection_flags = array(
			'auto_play_next'    => 'auto-play-next',
			'shuffle'           => 'shuffle',
			'show_playlist'     => 'show-playlist',
			'show_waveform'     => 'show-waveform',
			'enable_slideshow'  => 'enable-slideshow',
			'enable_zoom'       => 'enable-zoom',
			'enable_download'   => 'enable-download',
			'enable_fullscreen' => 'enable-fullscreen',
		);
		foreach ( $collection_flags as $flag => $name ) {
			if ( array_key_exists( $flag, $atts ) ) {
				$options[ $name ] = $atts[ $flag ] ? '1' : '0';
			}
		}
		if ( isset( $atts['slideshow_duration'] ) && '' !== $atts['slideshow_duration'] ) {
			$seconds = (int) $atts['slideshow_duration'];
			if ( $seconds > 0 ) {
				$options['slideshow-duration'] = (string) $seconds;
			}
		}

		// A popover's trigger is a button or the media's thumbnail; the loader
		// mounts the frame inline for any `embed-mode` but `popover`.
		// A media with no thumbnail — a video, a document — is opened by the
		// button: the loader's thumbnail trigger without one drew an empty card.
		// An audio's « thumbnail » trigger is the plugin's own card instead
		// (audio_card()), which opens the loader's button, mounted hidden.
		// A video's thumbnail trigger is the plugin's own tile too (single_tile()), for
		// the same reason and by the same hidden button: the loader's draws a
		// 64px violet disc the plugin cannot restyle without its internals.
		$card   = 'popover' === $mode && self::is_audio_card( $atts );
		$tile   = 'popover' === $mode && ! $card && self::is_tile( $atts );
		$hidden = $card || $tile || ( 'popover' === $mode && ! empty( $atts['hidden_trigger'] ) );
		if ( 'popover' === $mode ) {
			$options['embed-mode'] = 'popover';
			$thumbnail             = ! empty( $atts['thumbnail'] ) ? esc_url_raw( $atts['thumbnail'] ) : '';
			if ( ! $hidden && isset( $atts['trigger'] ) && 'thumbnail' === $atts['trigger'] && '' !== $thumbnail ) {
				$options['trigger']   = 'thumbnail';
				$options['thumbnail'] = $thumbnail;
			} else {
				$options['trigger'] = 'button';
				$label              = ! empty( $atts['trigger_label'] )
					? sanitize_text_field( $atts['trigger_label'] )
					: self::default_trigger_label( $atts );
				if ( '' !== $label ) {
					$options['trigger-label'] = $label;
				}
			}
		}

		// The accent colour: the loader tints the trigger with it, the player
		// its accent.
		if ( ! empty( $atts['color'] ) ) {
			$color = sanitize_hex_color( $atts['color'] );
			if ( null !== $color ) {
				$options['primary-color'] = $color;
				// Audio ignores `primaryColor` and reads `iconColor`: without
				// it, the colour does nothing to an audio or a collection of
				// audios.
				if ( self::is_audio_like( $atts ) ) {
					$options['icon-color'] = $color;
				}
			}
		}

		$attr_str = '';
		foreach ( $options as $name => $value ) {
			$attr_str .= sprintf( ' data-videas-%s="%s"', esc_attr( $name ), esc_attr( $value ) );
		}

		self::enqueue_loader( $player );

		// Classe de type sur l'enveloppe : l'audio a besoin d'une hauteur plancher,
		// le player annonçant d'abord une hauteur intermédiaire ; un document ne
		// se « lit » pas, son déclencheur en fenêtre perd le triangle de lecture
		// (voir style.scss).
		$wrapper_class = 'videas-embed';
		if ( self::is_audio_like( $atts ) ) {
			$wrapper_class .= ' videas-embed--audio';
		} elseif ( self::is_document_like( $atts ) ) {
			$wrapper_class .= ' videas-embed--document';
		} elseif ( isset( $atts['type'], $atts['collection_subtype'] ) && 'collection' === $atts['type'] && 'images' === $atts['collection_subtype'] ) {
			$wrapper_class .= ' videas-embed--images';
		}

		if ( $card ) {
			$wrapper_class .= ' videas-audio-card__embed';
		} elseif ( $hidden ) {
			$wrapper_class .= ' videas-tile__embed';
		}

		$placeholder = sprintf(
			'<div class="%s"%s></div>',
			esc_attr( $wrapper_class ),
			$attr_str // déjà échappé attribut par attribut.
		);

		if ( $card ) {
			return self::audio_card( $atts, $placeholder );
		}
		if ( $tile ) {
			return self::single_tile( $atts, $placeholder );
		}
		return $placeholder;
	}

	/**
	 * Whether a popover's trigger is the plugin's tile: any media but an audio
	 * whose author chose the « thumbnail » trigger, when it has a thumbnail.
	 *
	 * @param array $atts Display options (`trigger` and `thumbnail` among them).
	 * @return bool
	 */
	private static function is_tile( array $atts ) {
		return ! self::is_audio_like( $atts )
			&& isset( $atts['trigger'] ) && 'thumbnail' === $atts['trigger']
			&& ! empty( $atts['thumbnail'] );
	}

	/**
	 * A media's title as a caption: what Videas answers, less a file's
	 * extension when the title is still the name of the file it came from.
	 *
	 * @param string $title The media's title.
	 * @return string
	 */
	public static function display_title( $title ) {
		$title = trim( (string) $title );
		$clean = preg_replace( '/\.(jpe?g|png|gif|webp|avif|heic|heif|tiff?|bmp|svg|mp4|mov|m4v|webm|mkv|avi|mp3|m4a|wav|aac|ogg|flac|pdf)$/i', '', $title );
		return '' !== $clean ? $clean : $title;
	}

	/**
	 * Keeps a duration such as « 12:14 » to its digits and colons.
	 *
	 * @param string $duration A duration as the editor stored it.
	 * @return string
	 */
	private static function clean_duration( $duration ) {
		return preg_replace( '/[^0-9:]/', '', (string) $duration );
	}

	/**
	 * The glyph a tile's pill carries: a triangle for what plays, a page for a
	 * document, a frame for a set of pictures.
	 *
	 * @param string $kind 'play', 'document' or 'expand'.
	 * @return string SVG markup, constant.
	 */
	private static function glyph( $kind ) {
		$paths = array(
			'play'     => 'M8 5.5v13l10.5-6.5z',
			'document' => 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6zm2 16H8v-2h8v2zm0-4H8v-2h8v2zm-3-5V3.5L18.5 9H13z',
			'expand'   => 'M4 4h6v2H6v4H4V4zm10 0h6v6h-2V6h-4V4zM4 14h2v4h4v2H4v-6zm14 0h2v6h-6v-2h4v-4z',
		);
		$path  = isset( $paths[ $kind ] ) ? $paths[ $kind ] : $paths['play'];
		return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="' . $path . '"/></svg>';
	}

	/**
	 * Asks for the block's view script and stylesheet, which draw and wire a
	 * plugin-drawn trigger: a shortcode may stand on a page with no block, which
	 * loads neither (a no-op when the block did already).
	 *
	 * @return void
	 */
	private static function enqueue_view() {
		if ( function_exists( 'generate_block_asset_handle' ) ) {
			wp_enqueue_script( generate_block_asset_handle( 'videas/media', 'viewScript' ) );
			wp_enqueue_style( generate_block_asset_handle( 'videas/media', 'style' ) );
		}
	}

	/**
	 * Draws a single media's popover thumbnail: the picture, a 64px glass pill
	 * in its centre, and its title and duration at the bottom, each of which
	 * the author can switch off. The loader's placeholder is mounted beside it
	 * as a hidden button trigger, which view.js clicks, as for the audio card.
	 *
	 * @param array  $atts        Display options (`thumbnail`, `title`, `duration`, `ratio`, `color`, `show_title`, `show_duration` among them).
	 * @param string $placeholder The loader's placeholder, already escaped.
	 * @return string HTML.
	 */
	private static function single_tile( array $atts, $placeholder ) {
		$title = ! empty( $atts['title'] ) ? self::display_title( sanitize_text_field( $atts['title'] ) ) : '';

		$kind  = 'play';
		$label = __( 'Play the video', 'videas' );
		if ( self::is_document_like( $atts ) ) {
			$kind  = 'document';
			$label = '' !== $title
				/* translators: %s: the media's title. */
				? sprintf( __( 'Open %s', 'videas' ), $title )
				: __( 'Open the document', 'videas' );
		} elseif ( isset( $atts['type'], $atts['collection_subtype'] ) && 'collection' === $atts['type'] && 'images' === $atts['collection_subtype'] ) {
			$kind  = 'expand';
			$label = '' !== $title
				/* translators: %s: the media's title. */
				? sprintf( __( 'View %s', 'videas' ), $title )
				: __( 'View the images', 'videas' );
		} elseif ( '' !== $title ) {
			/* translators: %s: the media's title. */
			$label = sprintf( __( 'Play %s', 'videas' ), $title );
		}

		$show_title    = ! isset( $atts['show_title'] ) || $atts['show_title'];
		$show_duration = ! isset( $atts['show_duration'] ) || $atts['show_duration'];
		$duration      = ( $show_duration && 'play' === $kind && ! empty( $atts['duration'] ) ) ? self::clean_duration( $atts['duration'] ) : '';

		$foot = '';
		if ( $show_title && '' !== $title ) {
			$foot .= '<span class="videas-tile__caption">' . esc_html( $title ) . '</span>';
		}
		if ( '' !== $duration ) {
			$foot .= '<span class="videas-tile__duration">' . esc_html( $duration ) . '</span>';
		}
		if ( '' !== $foot ) {
			$foot = '<span class="videas-tile__foot" aria-hidden="true">' . $foot . '</span>';
		}

		$ratio = isset( $atts['ratio'] ) && '' !== $atts['ratio'] ? self::aspect_ratio_to_css( sanitize_text_field( $atts['ratio'] ) ) : '1.7778';
		$style = 'aspect-ratio:' . $ratio . ';';
		$color = ! empty( $atts['color'] ) ? sanitize_hex_color( $atts['color'] ) : '';
		if ( ! empty( $color ) ) {
			$style .= '--videas-tile-accent:' . $color . ';';
		}

		self::enqueue_view();

		return sprintf(
			'<div class="videas-tile videas-tile--single%1$s" style="%2$s">'
				. '<button type="button" class="videas-tile__open" aria-haspopup="dialog" aria-label="%3$s" data-videas-opens>'
				. '<img class="videas-tile__img" src="%4$s" alt="" loading="lazy" decoding="async" />'
				. '<span class="videas-tile__shade" aria-hidden="true"></span>'
				. '<span class="videas-tile__pill" aria-hidden="true">%5$s</span>'
				. '%6$s</button>%7$s</div>',
			'' !== $foot ? ' has-foot' : '',
			esc_attr( $style ),
			esc_attr( $label ),
			esc_url( $atts['thumbnail'] ),
			self::glyph( $kind ), // Constant markup.
			$foot, // Escaped above.
			$placeholder // Escaped attribute by attribute by embed_tag().
		);
	}

	/**
	 * Whether a popover's trigger is the plugin's audio card: an audio, or a
	 * collection of audios, whose author chose the « thumbnail » trigger. The
	 * card needs no thumbnail, so none is required.
	 *
	 * @param array $atts Display options (`type`, `collection_subtype` and `trigger` among them).
	 * @return bool
	 */
	private static function is_audio_card( array $atts ) {
		return self::is_audio_like( $atts ) && isset( $atts['trigger'] ) && 'thumbnail' === $atts['trigger'];
	}

	/**
	 * Draws an audio's popover trigger: a card with its cover, its title, what
	 * it is and how long it lasts, and a play button.
	 *
	 * The loader's thumbnail trigger is a 16:9 banner, which crops a square
	 * cover to a strip, and it has no API to open its popover from another
	 * element. So the loader's placeholder is mounted beside the card as a
	 * button trigger, hidden (`visibility: hidden` keeps it out of the tab order
	 * and of the accessibility tree; the loader mounts it all the same), and
	 * view.js forwards a click on the card to that button.
	 *
	 * @param array  $atts        Display options (`title`, `duration`, `item_count`, `thumbnail`, `color`, `theme` among them).
	 * @param string $placeholder The loader's placeholder, already escaped.
	 * @return string HTML.
	 */
	private static function audio_card( array $atts, $placeholder ) {
		$is_collection = isset( $atts['type'] ) && 'collection' === $atts['type'];
		$label         = ! empty( $atts['trigger_label'] )
			? sanitize_text_field( $atts['trigger_label'] )
			: self::default_trigger_label( $atts );
		$title         = ! empty( $atts['title'] ) ? sanitize_text_field( $atts['title'] ) : $label;

		$meta = $is_collection ? _x( 'Audio collection', 'audio card meta', 'videas' ) : __( 'Audio', 'videas' );
		if ( $is_collection ) {
			$count = isset( $atts['item_count'] ) ? (int) $atts['item_count'] : 0;
			if ( $count > 0 ) {
				/* translators: %d: number of tracks in an audio collection. */
				$meta .= ' · ' . sprintf( _n( '%d track', '%d tracks', $count, 'videas' ), $count );
			}
		} elseif ( ! empty( $atts['duration'] ) ) {
			$duration = self::clean_duration( $atts['duration'] );
			if ( '' !== $duration ) {
				$meta .= ' · ' . $duration;
			}
		}

		$thumbnail = ! empty( $atts['thumbnail'] ) ? esc_url( $atts['thumbnail'] ) : '';
		$cover     = '' !== $thumbnail
			? sprintf( '<img src="%s" alt="" loading="lazy" decoding="async" />', $thumbnail )
			: '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 3v10.55A4 4 0 1 0 14 17V7h4V3h-6z"/></svg>';

		$style = '';
		$color = ! empty( $atts['color'] ) ? sanitize_hex_color( $atts['color'] ) : '';
		if ( ! empty( $color ) ) {
			$style = ' style="--videas-card-accent:' . esc_attr( $color ) . '"';
		}

		$class = 'videas-audio-card';
		if ( '' === $thumbnail ) {
			$class .= ' videas-audio-card--no-cover';
		}
		if ( isset( $atts['theme'] ) && 'dark' === $atts['theme'] ) {
			$class .= ' videas-audio-card--dark';
		}

		// The block's view script wires the card and its stylesheet draws it.
		self::enqueue_view();

		return sprintf(
			'<div class="videas-audio-card-wrap"><button type="button" class="%1$s" aria-haspopup="dialog"%2$s>'
				. '<span class="videas-audio-card__cover">%3$s</span>'
				. '<span class="videas-audio-card__text">'
				. '<span class="videas-audio-card__sr">%4$s, </span>'
				. '<span class="videas-audio-card__title">%5$s</span>'
				. '<span class="videas-audio-card__meta">%6$s</span>'
				. '</span>'
				. '<span class="videas-audio-card__play" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="M8 5v14l11-7z"/></svg></span>'
				. '</button>%7$s</div>',
			esc_attr( $class ),
			$style, // Escaped above.
			$cover, // Escaped above.
			esc_html( $label ),
			esc_html( $title ),
			esc_html( $meta ),
			$placeholder // Escaped attribute by attribute by embed_tag().
		);
	}

	/**
	 * Notes a video of the page for its VideoObject description: its name,
	 * description, thumbnail, duration, upload date and embed page. One with
	 * no name or no thumbnail is left out, both being what a search engine
	 * asks of every video.
	 *
	 * @param string $embed The embed's uid.
	 * @param array  $media The media (`title`, `description`, `thumbnailUrl`, `duration`, `uploadDate`).
	 * @return void
	 */
	private static function remember_video( $embed, array $media ) {
		$embed = sanitize_text_field( (string) $embed );
		if ( '' === $embed ) {
			return;
		}
		$settings = Videas_Settings::get();
		if ( empty( $settings['video_schema'] ) ) {
			return;
		}
		$name      = ! empty( $media['title'] ) ? self::display_title( sanitize_text_field( $media['title'] ) ) : '';
		$thumbnail = ! empty( $media['thumbnailUrl'] ) ? esc_url_raw( $media['thumbnailUrl'] ) : '';
		if ( '' === $name || '' === $thumbnail ) {
			return;
		}

		$video       = array(
			'@type'        => 'VideoObject',
			'name'         => $name,
			'thumbnailUrl' => $thumbnail,
			'embedUrl'     => esc_url_raw( Videas_Settings::player_url() . '/embed/' . rawurlencode( $embed ) . '/' ),
		);
		$description = ! empty( $media['description'] ) ? sanitize_textarea_field( $media['description'] ) : '';
		if ( '' !== $description ) {
			$video['description'] = $description;
		}
		$duration = ! empty( $media['duration'] ) ? self::iso_duration( $media['duration'] ) : '';
		if ( '' !== $duration ) {
			$video['duration'] = $duration;
		}
		$uploaded = ! empty( $media['uploadDate'] ) ? strtotime( (string) $media['uploadDate'] ) : false;
		if ( $uploaded ) {
			$video['uploadDate'] = gmdate( 'c', $uploaded );
		}

		// Shown twice, it is described once, with what each showing knew.
		self::$videos[ $embed ] = isset( self::$videos[ $embed ] ) ? self::$videos[ $embed ] + $video : $video;
	}

	/**
	 * A duration as the editor stores it (« 12:14 », « 1:02:03 ») in ISO 8601
	 * (« PT12M14S »).
	 *
	 * @param string $duration The duration.
	 * @return string The ISO duration, or '' when it reads as none.
	 */
	private static function iso_duration( $duration ) {
		$parts = array_map( 'intval', explode( ':', self::clean_duration( $duration ) ) );
		if ( count( $parts ) < 2 || count( $parts ) > 3 ) {
			return '';
		}
		if ( 2 === count( $parts ) ) {
			array_unshift( $parts, 0 );
		}
		list( $hours, $minutes, $seconds ) = $parts;
		if ( 0 === $hours + $minutes + $seconds ) {
			return '';
		}
		return 'PT' . ( $hours ? $hours . 'H' : '' ) . ( $minutes ? $minutes . 'M' : '' ) . ( $seconds ? $seconds . 'S' : '' );
	}

	/**
	 * Prints the page's videos as one schema.org description, in the footer
	 * (hooked on `wp_footer`): a VideoObject per video, which a search engine
	 * reads to show it in its results. Only on a public page, and only when
	 * the site setting leaves it on.
	 *
	 * @return void
	 */
	public static function print_video_schema() {
		if ( empty( self::$videos ) || is_admin() || is_feed() || is_preview() ) {
			return;
		}
		if ( is_singular() && 'publish' !== get_post_status() ) {
			return;
		}
		$videos = array_values( self::$videos );
		$data   = 1 === count( $videos )
			? array( '@context' => 'https://schema.org' ) + $videos[0]
			: array(
				'@context' => 'https://schema.org',
				'@graph'   => $videos,
			);
		// `<` and `>` as \u003C and \u003E: no title can close the script.
		$json = wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( ! $json ) {
			return;
		}
		echo '<script type="application/ld+json">' . $json . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with its tags escaped above.
	}

	/**
	 * Enqueues the player's `/embed.js` loader. WordPress prints it once per
	 * page, and it mounts every `data-videas-embed` placeholder there.
	 *
	 * @param string $player The player's host, without a trailing slash.
	 * @return void
	 */
	private static function enqueue_loader( $player ) {
		wp_enqueue_script(
			'videas-embed-loader',
			$player . '/embed.js',
			array(),
			VIDEAS_VERSION, // Only busts the cache on plugin updates: Videas serves the current build at this URL.
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Callback de rendu du bloc dynamique.
	 *
	 * @param array $attributes Attributs du bloc.
	 * @return string
	 */
	public static function render_block( $attributes ) {
		$align   = isset( $attributes['align'] ) ? $attributes['align'] : '';
		$is_wide = in_array( $align, array( 'wide', 'full' ), true );
		$width   = ( isset( $attributes['width'] ) && '' !== $attributes['width'] ) ? $attributes['width'] : '100%';

		// Le média remplit toujours son conteneur ; c'est le wrapper qui porte la
		// largeur, pour que l'alignement (gauche/centré/droite) fonctionne.
		$inner_attrs          = $attributes;
		$inner_attrs['width'] = '100%';

		if ( ! empty( $attributes['widgetItems'] ) ) {
			if ( isset( $attributes['widgetType'] ) && 'video' === $attributes['widgetType'] ) {
				foreach ( (array) $attributes['widgetItems'] as $item ) {
					if ( is_array( $item ) && ! empty( $item['embedId'] ) ) {
						self::remember_video( $item['embedId'], $item );
					}
				}
			}
			$inner = self::widget( $attributes );
		} elseif ( isset( $attributes['assetType'] ) && 'image' === $attributes['assetType'] ) {
			$inner = self::image_tag( $inner_attrs );
		} else {
			$map = array(
				'embed' => isset( $inner_attrs['embedId'] ) ? $inner_attrs['embedId'] : '',
				'mode'  => isset( $inner_attrs['mode'] ) ? $inner_attrs['mode'] : '',
				'ratio' => isset( $inner_attrs['aspectRatio'] ) ? $inner_attrs['aspectRatio'] : '',
				'width' => '100%',
				'type'  => isset( $inner_attrs['assetType'] ) ? $inner_attrs['assetType'] : '',
			);
			$map = array_merge( $map, self::collection_map( $inner_attrs ) );

			foreach ( array( 'autoplay', 'muted', 'loop', 'controls', 'subtitles' ) as $flag ) {
				if ( isset( $inner_attrs[ $flag ] ) ) {
					$map[ $flag ] = (bool) $inner_attrs[ $flag ];
				}
			}
			if ( ! empty( $inner_attrs['triggerLabel'] ) ) {
				$map['trigger_label'] = $inner_attrs['triggerLabel'];
			}
			if ( ! empty( $inner_attrs['triggerType'] ) ) {
				$map['trigger'] = $inner_attrs['triggerType'];
			}
			if ( ! empty( $inner_attrs['triggerColor'] ) ) {
				$map['color'] = $inner_attrs['triggerColor'];
			}
			if ( ! empty( $inner_attrs['theme'] ) ) {
				$map['theme'] = $inner_attrs['theme'];
			}
			// La miniature du déclencheur est celle du média sélectionné.
			if ( ! empty( $inner_attrs['thumbnailUrl'] ) ) {
				$map['thumbnail'] = $inner_attrs['thumbnailUrl'];
			}
			// What a video's tile shows at its bottom, each of which can be off.
			$map['show_title']    = ! isset( $inner_attrs['popoverShowTitle'] ) || (bool) $inner_attrs['popoverShowTitle'];
			$map['show_duration'] = ! isset( $inner_attrs['popoverShowDuration'] ) || (bool) $inner_attrs['popoverShowDuration'];
			// What an audio's card shows beside its cover.
			$card_keys = array(
				'title'     => 'title',
				'duration'  => 'duration',
				'itemCount' => 'item_count',
			);
			foreach ( $card_keys as $attribute => $key ) {
				if ( ! empty( $inner_attrs[ $attribute ] ) ) {
					$map[ $key ] = $inner_attrs[ $attribute ];
				}
			}
			$inner = self::embed_tag( $map );
			if ( '' !== $inner && 'video' === $map['type'] && '' !== $map['embed'] ) {
				self::remember_video( $map['embed'], $inner_attrs );
			}
		}

		if ( '' === $inner ) {
			return '';
		}

		// Enveloppe block-level standard : les classes d'alignement WordPress
		// (alignleft/aligncenter/alignright/alignwide/alignfull) sont ajoutées
		// automatiquement par le support `align`. La largeur va sur le wrapper
		// (sauf wide/full, gérés par le thème).
		$style = '';

		if ( self::is_button_trigger( $attributes ) ) {
			// Un déclencheur bouton est un élément en ligne, dont la largeur ne se
			// règle pas : on ne pose aucune largeur sur l'enveloppe. Elle se
			// rétracte donc autour du bouton quand le thème la fait flotter
			// (alignleft/alignright), et `text-align` suffit pour le centrage.
			if ( 'center' === $align ) {
				$style .= 'text-align:center;';
			}
		} elseif ( ! $is_wide ) {
			$safe_width = preg_replace( '/[^0-9a-z%.\s]/i', '', (string) $width );
			$style     .= 'width:' . $safe_width . ';';

			// Pas de `max-width:100%` sur une largeur relative : la règle de
			// largeur de contenu du thème (`:where(.is-layout-constrained) > *`,
			// spécificité nulle) serait écrasée par ce style inline et le bloc
			// sortirait de la colonne de texte. Sur une largeur fixe en revanche,
			// il reste utile comme garde-fou contre le débordement.
			if ( false === strpos( $safe_width, '%' ) ) {
				$style .= 'max-width:100%;';
			}

			// A vertical frame at the default width filled the text column: some
			// 1,150px of height for a 9:16 video. It stops at a phone's width,
			// centred unless the block floats; a width the author chose is kept.
			if ( self::is_portrait_default( $attributes ) ) {
				$style .= 'max-width:' . self::PORTRAIT_MAX_WIDTH . ';';
				if ( ! in_array( $align, array( 'left', 'right' ), true ) ) {
					$style .= 'margin-left:auto;margin-right:auto;';
				}
			}
		}

		$wrapper_args = ( '' !== $style ) ? array( 'style' => $style ) : array();
		$wrapper      = function_exists( 'get_block_wrapper_attributes' )
			? get_block_wrapper_attributes( $wrapper_args )
			: 'class="wp-block-videas-media"';
		return sprintf( '<div %s>%s</div>', $wrapper, $inner );
	}

	/**
	 * Rend un widget audio : le lecteur Videas de la piste courante, plus une
	 * liste de pistes dessinée par le plugin.
	 *
	 * On ne redessine pas les contrôles : le player audio fournit déjà pochette,
	 * forme d'onde, progression et lecture, et son SDK ne permet pas de piloter
	 * une interface externe de façon fiable. Ce qui manquait, c'est l'enchaînement
	 * — d'où la liste, et le changement de piste par remplacement de la source de
	 * l'iframe (le SDK ne sait pas charger un autre média).
	 *
	 * C'est aussi pourquoi on utilise l'iframe directe et non le loader : il faut
	 * pouvoir réécrire `src`.
	 *
	 * @param array $items      Médias du widget.
	 * @param array $attributes Attributs du bloc.
	 * @return string
	 */
	private static function audio_widget( array $items, array $attributes ) {
		$player = Videas_Settings::player_url();

		$tracks = array();
		foreach ( $items as $item ) {
			if ( ! empty( $item['embedId'] ) ) {
				$tracks[] = $item;
			}
		}
		if ( empty( $tracks ) ) {
			return '';
		}

		$theme = isset( $attributes['theme'] ) ? $attributes['theme'] : '';
		// La carte suit le thème du player plutôt que d'ajouter un réglage qui
		// pourrait le contredire.
		$card_theme = 'dark' === $theme ? ' is-dark' : '';

		$accent = isset( $attributes['triggerColor'] ) ? sanitize_hex_color( (string) $attributes['triggerColor'] ) : '';
		$style  = ! empty( $accent ) ? ' style="--videas-widget-accent:' . esc_attr( $accent ) . ';"' : '';

		$show_list     = ! isset( $attributes['widgetShowList'] ) || $attributes['widgetShowList'];
		$show_numbers  = ! isset( $attributes['widgetShowNumbers'] ) || $attributes['widgetShowNumbers'];
		$show_duration = ! isset( $attributes['widgetShowDuration'] ) || $attributes['widgetShowDuration'];
		$auto_next     = ! isset( $attributes['widgetAutoNext'] ) || $attributes['widgetAutoNext'];

		$rows = '';
		if ( $show_list && count( $tracks ) > 1 ) {
			foreach ( $tracks as $index => $track ) {
				$rows .= sprintf(
					'<button type="button" class="videas-audio__row%1$s" data-embed="%2$s" aria-current="%3$s">' .
					'%4$s<span class="videas-audio__name">%5$s</span>%6$s</button>',
					0 === $index ? ' is-active' : '',
					esc_attr( $track['embedId'] ),
					0 === $index ? 'true' : 'false',
					$show_numbers ? '<span class="videas-audio__num">' . esc_html( (string) ( $index + 1 ) ) . '</span>' : '',
					esc_html( isset( $track['title'] ) ? $track['title'] : '' ),
					( $show_duration && ! empty( $track['duration'] ) )
						? '<span class="videas-audio__time">' . esc_html( $track['duration'] ) . '</span>'
						: ''
				);
			}
			$rows = '<div class="videas-audio__list">' . $rows . '</div>';
		}

		// La liste remplaçant celle du player, on la désactive dans l'iframe pour
		// ne pas afficher deux fois la même chose.
		$params = array(
			'show_playlist' => '0',
			'muted'         => ! empty( $attributes['muted'] ) ? '1' : '0',
			'loop'          => ! empty( $attributes['loop'] ) ? '1' : '0',
		);
		if ( isset( $attributes['showWaveform'] ) ) {
			$params['show_waveform'] = $attributes['showWaveform'] ? '1' : '0';
		}
		if ( '' !== $theme ) {
			$params['theme'] = $theme;
		}
		if ( ! empty( $accent ) ) {
			// Le player audio lit `icon_color`, pas `primary_color` — ce dernier
			// est ignoré, la couleur étant alors dérivée de la pochette. Et il
			// l'utilise brute : sans le dièse la valeur CSS serait invalide.
			$params['icon_color'] = $accent;
		}

		$src = $player . '/embed/' . rawurlencode( $tracks[0]['embedId'] ) . '/?' . http_build_query( $params );

		// The frame carries the referrer policy of every frame the loader
		// mounts (`EMBED_REFERRER_POLICY` in Videas' `embedSrc.ts`): the embed
		// page is then told the post's full address, not the site's origin
		// alone, and its statistics keep the post's path.
		return sprintf(
			'<div class="videas-audio%1$s"%2$s data-platform="%3$s" data-auto-next="%4$s" data-params="%5$s">' .
			'<div class="videas-audio__player"><iframe src="%6$s" title="%7$s" allow="autoplay" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe></div>' .
			'%8$s</div>',
			esc_attr( $card_theme ),
			$style,
			esc_url( $player ),
			$auto_next ? '1' : '0',
			esc_attr( http_build_query( $params ) ),
			esc_url( $src ),
			esc_attr( isset( $tracks[0]['title'] ) ? $tracks[0]['title'] : 'Videas' ),
			$rows
		);
	}

	/**
	 * Options de collection à émettre, selon le sous-type.
	 *
	 * Deux filtres, pour ne pas parler à la place du player :
	 * - par sous-type : une collection de vidéos n'a que faire du diaporama, et
	 *   inversement (cf. PRESET_KEYS_BY_TYPE côté application) ;
	 * - par divergence : une valeur laissée au défaut du bloc n'est pas émise,
	 *   sinon elle écraserait le préréglage d'embed configuré côté Videas.
	 *
	 * @param array $attributes Attributs du bloc.
	 * @return array Fragment à fusionner dans les options de rendu.
	 */
	private static function collection_map( array $attributes ) {
		if ( ! isset( $attributes['assetType'] ) || 'collection' !== $attributes['assetType'] ) {
			return array();
		}

		$subtype = isset( $attributes['collectionSubtype'] ) ? $attributes['collectionSubtype'] : '';
		$map     = array( 'collection_subtype' => $subtype );

		// Défauts déclarés dans block.json : y rester = ne rien émettre.
		$defaults = array(
			'autoPlayNext'     => true,
			'shuffle'          => false,
			'showPlaylist'     => true,
			'showWaveform'     => true,
			'enableSlideshow'  => true,
			'enableZoom'       => true,
			'enableDownload'   => false,
			'enableFullscreen' => true,
		);
		$keys     = array(
			'autoPlayNext'     => 'auto_play_next',
			'shuffle'          => 'shuffle',
			'showPlaylist'     => 'show_playlist',
			'showWaveform'     => 'show_waveform',
			'enableSlideshow'  => 'enable_slideshow',
			'enableZoom'       => 'enable_zoom',
			'enableDownload'   => 'enable_download',
			'enableFullscreen' => 'enable_fullscreen',
		);
		$relevant = array(
			'videos'    => array( 'autoPlayNext', 'shuffle', 'showPlaylist', 'enableFullscreen' ),
			'audios'    => array( 'shuffle', 'showPlaylist', 'showWaveform', 'enableFullscreen' ),
			'images'    => array( 'enableSlideshow', 'enableZoom', 'enableDownload', 'enableFullscreen' ),
			'documents' => array( 'enableDownload', 'enableFullscreen' ),
		);
		// Sous-type inconnu (média inséré avant que l'API ne l'expose) : on
		// n'écarte rien, la divergence suffit alors à limiter le bruit.
		$allowed = isset( $relevant[ $subtype ] ) ? $relevant[ $subtype ] : array_keys( $keys );

		foreach ( $allowed as $attribute ) {
			if ( isset( $attributes[ $attribute ] ) && (bool) $attributes[ $attribute ] !== $defaults[ $attribute ] ) {
				$map[ $keys[ $attribute ] ] = (bool) $attributes[ $attribute ];
			}
		}

		if ( 'videos' === $subtype || '' === $subtype ) {
			if ( ! empty( $attributes['collectionLayout'] ) ) {
				$map['layout'] = $attributes['collectionLayout'];
			}
		}
		if ( ( 'images' === $subtype || '' === $subtype ) && isset( $attributes['slideshowDuration'] ) ) {
			$seconds = (int) $attributes['slideshowDuration'];
			if ( $seconds > 0 && 5 !== $seconds ) {
				$map['slideshow_duration'] = $seconds;
			}
		}

		return $map;
	}

	/**
	 * Indique si le bloc s'affiche en fenêtre avec un bouton pour déclencheur
	 * (par opposition à la miniature, qui est un bloc à part entière).
	 *
	 * @param array $attributes Attributs du bloc.
	 * @return bool
	 */
	private static function is_button_trigger( array $attributes ) {
		if ( ! isset( $attributes['mode'] ) || 'popover' !== $attributes['mode'] ) {
			return false;
		}
		if ( ! isset( $attributes['triggerType'] ) || 'thumbnail' !== $attributes['triggerType'] ) {
			return true;
		}
		// An audio's thumbnail trigger is its card, with or without a picture.
		$type = array(
			'type'               => isset( $attributes['assetType'] ) ? $attributes['assetType'] : '',
			'collection_subtype' => isset( $attributes['collectionSubtype'] ) ? $attributes['collectionSubtype'] : '',
		);
		if ( self::is_audio_like( $type ) ) {
			return false;
		}
		// No thumbnail, no thumbnail trigger: embed_tag() falls back to the button.
		return empty( $attributes['thumbnailUrl'] );
	}

	/**
	 * The popover button's label when the author left it blank, by media type.
	 * The loader's own default is « Watch video » whatever the media, so an
	 * audio track, a document or a set of pictures is given its own verb; a
	 * video keeps the loader's (empty string).
	 *
	 * @param array $atts Display options (`type` and `collection_subtype` among them).
	 * @return string
	 */
	public static function default_trigger_label( array $atts ) {
		if ( self::is_audio_like( $atts ) ) {
			return __( 'Listen', 'videas' );
		}
		if ( self::is_document_like( $atts ) ) {
			return __( 'Open the document', 'videas' );
		}
		$type    = isset( $atts['type'] ) ? $atts['type'] : '';
		$subtype = isset( $atts['collection_subtype'] ) ? $atts['collection_subtype'] : '';
		if ( 'collection' === $type && 'images' === $subtype ) {
			return __( 'View the images', 'videas' );
		}
		return '';
	}

	/**
	 * Rend un widget : une disposition dessinée par le plugin autour de N médias.
	 *
	 * Chaque cellule délègue la lecture au loader en mode fenêtre avec la
	 * vignette pour déclencheur — donc aucun code de lecture ici, et l'overlay
	 * du player est celui, déjà éprouvé, du mode popover.
	 *
	 * @param array $attributes Attributs du bloc.
	 * @return string HTML, ou chaîne vide si le widget n'a aucun élément.
	 */
	private static function widget( array $attributes ) {
		$items = isset( $attributes['widgetItems'] ) ? (array) $attributes['widgetItems'] : array();
		if ( empty( $items ) ) {
			return '';
		}

		// L'audio ne se dispose pas en vignettes : il n'en a pas. Il a son propre
		// rendu, un lecteur et une liste de pistes.
		if ( isset( $attributes['widgetType'] ) && 'audio' === $attributes['widgetType'] ) {
			return self::audio_widget( $items, $attributes );
		}

		$layouts = array( 'grid', 'carousel', 'playlist', 'slider', 'masonry', 'justified', 'featured' );
		$layout  = isset( $attributes['widgetLayout'] ) && in_array( $attributes['widgetLayout'], $layouts, true )
			? $attributes['widgetLayout']
			: 'grid';

		// Les réglages passent par des propriétés personnalisées : un seul style
		// sur le conteneur au lieu d'un style en ligne par cellule.
		$columns = isset( $attributes['widgetColumns'] ) ? max( 1, min( 6, (int) $attributes['widgetColumns'] ) ) : 3;
		$gap     = isset( $attributes['widgetGap'] ) ? max( 0, min( 64, (int) $attributes['widgetGap'] ) ) : 16;
		$style   = '--videas-widget-columns:' . $columns . ';--videas-widget-gap:' . $gap . 'px;';

		// sanitize_hex_color() renvoie '' pour une chaîne vide (et null si invalide) :
		// tester le vide évite une déclaration `--videas-widget-accent:;`.
		$accent = isset( $attributes['triggerColor'] ) ? sanitize_hex_color( (string) $attributes['triggerColor'] ) : '';
		if ( ! empty( $accent ) ) {
			$style .= '--videas-widget-accent:' . $accent . ';';
		}

		// The type's class on the container: a theme can tell a gallery from a
		// set of videos.
		$types      = array( 'video', 'audio', 'image' );
		$type_class = ( isset( $attributes['widgetType'] ) && in_array( $attributes['widgetType'], $types, true ) )
			? ' videas-widget--type-' . $attributes['widgetType']
			: '';

		$show_duration = ! isset( $attributes['widgetShowDuration'] ) || $attributes['widgetShowDuration'];
		// A list's rows carry the media's description under its title.
		$show_description = ! isset( $attributes['widgetShowDescription'] ) || $attributes['widgetShowDescription'];
		$type             = isset( $attributes['widgetType'] ) ? $attributes['widgetType'] : '';
		// The player's frame when it opens, which the tiles' format does not change.
		$ratio = isset( $attributes['aspectRatio'] ) ? $attributes['aspectRatio'] : '';

		// The tiles' format, corner radius and caption (see widget_format()).
		$format  = self::widget_format( $attributes );
		$caption = self::widget_caption( $attributes );
		$radius  = isset( $attributes['widgetRadius'] ) ? max( 0, min( 24, (int) $attributes['widgetRadius'] ) ) : 12;
		$style  .= '--videas-widget-radius:' . $radius . 'px;';
		// A mosaic and a justified gallery lay the pictures out in their own
		// format, whatever the option says.
		if ( 'original' === $format || in_array( $layout, array( 'masonry', 'justified' ), true ) ) {
			$type_class .= ' videas-widget--original';
		} else {
			$style .= '--videas-tile-ratio:' . str_replace( ':', ' / ', $format ) . ';';
		}
		$type_class .= ' videas-widget--caption-' . $caption;
		// « Cinéma »: the featured layout on the player's dark theme.
		if ( 'featured' === $layout && isset( $attributes['theme'] ) && 'dark' === $attributes['theme'] ) {
			$type_class .= ' videas-widget--dark';
		}

		// Les options de lecture s'appliquent à la fenêtre qui s'ouvre au clic.
		// `autoplay` en est exclu : le loader le force à l'ouverture, la bascule
		// n'aurait donc aucun effet.
		$cell_playback = array();
		foreach ( array( 'muted', 'loop', 'controls', 'subtitles' ) as $flag ) {
			if ( isset( $attributes[ $flag ] ) ) {
				$cell_playback[ $flag ] = (bool) $attributes[ $flag ];
			}
		}

		$cells = '';
		$rest  = '';
		foreach ( $items as $item ) {
			if ( empty( $item['embedId'] ) ) {
				continue;
			}

			// An image opens the plugin's viewer (view.js), not Videas' player:
			// no placeholder, and no loader for it.
			$media = 'image' === $type ? '' : self::embed_tag(
				array(
					'embed'          => $item['embedId'],
					'mode'           => 'popover',
					'hidden_trigger' => true,
					'ratio'          => $ratio,
					'width'          => '100%',
					'type'           => $type,
					'color'          => isset( $attributes['triggerColor'] ) ? $attributes['triggerColor'] : '',
					'theme'          => isset( $attributes['theme'] ) ? $attributes['theme'] : '',
				) + $cell_playback
			);
			if ( '' === $media && 'image' !== $type ) {
				continue;
			}

			// The featured layout's first media is its lead; the others go
			// around it, in a block of their own.
			$is_lead = 'featured' === $layout && '' === $cells;
			$cell    = self::widget_cell( $item, $media, $type, $layout, $caption, $show_duration, $show_description, $is_lead );
			if ( 'featured' === $layout && ! $is_lead ) {
				$rest .= $cell;
			} else {
				$cells .= $cell;
			}
		}
		if ( '' !== $rest ) {
			$cells .= '<div class="videas-widget__rest">' . $rest . '</div>';
		}

		if ( '' === $cells ) {
			return '';
		}

		// The viewer's words, for view.js, which draws it.
		$data = '';
		if ( 'image' === $type ) {
			$labels = array(
				'dialog'     => __( 'Image viewer', 'videas' ),
				'close'      => __( 'Close', 'videas' ),
				'previous'   => __( 'Previous image', 'videas' ),
				'next'       => __( 'Next image', 'videas' ),
				'fullscreen' => __( 'Full screen', 'videas' ),
				/* translators: 1: the image's position, 2: the number of images. */
				'counter'    => __( '%1$d / %2$d', 'videas' ),
				/* translators: %d: an image's position in the gallery. */
				'show'       => __( 'Show image %d', 'videas' ),
			);
			$data   = ' data-videas-viewer-labels="' . esc_attr( wp_json_encode( $labels ) ) . '"';
		}

		// Carrousel et diaporama partagent la même enveloppe : la racine ne défile
		// pas, c'est la piste, pour que les flèches se posent par-dessus.
		if ( 'carousel' === $layout || 'slider' === $layout ) {
			return self::scroller( $cells, count( $items ), $layout, $type_class, $style, $attributes, $data );
		}

		return sprintf(
			'<div class="videas-widget videas-widget--%s%s" style="%s"%s>%s</div>',
			esc_attr( $layout ),
			esc_attr( $type_class ),
			esc_attr( $style ),
			$data, // Escaped above.
			$cells
		);
	}

	/**
	 * The format of a widget's tiles: '16:9', '4:3', '1:1' or 'original'.
	 *
	 * A widget saved before the option had none: it keeps a ratio its author
	 * chose — a vertical frame as the pictures' own format —, and otherwise
	 * takes its type's default, 16:9 for video and 4:3 for images.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	private static function widget_format( array $attributes ) {
		$formats = array( '16:9', '4:3', '1:1', 'original' );
		if ( isset( $attributes['widgetFormat'] ) && in_array( $attributes['widgetFormat'], $formats, true ) ) {
			return $attributes['widgetFormat'];
		}
		$ratio = isset( $attributes['aspectRatio'] ) ? $attributes['aspectRatio'] : '16:9';
		if ( in_array( $ratio, array( '4:3', '1:1' ), true ) ) {
			return $ratio;
		}
		if ( '9:16' === $ratio ) {
			return 'original';
		}
		return ( isset( $attributes['widgetType'] ) && 'image' === $attributes['widgetType'] ) ? '4:3' : '16:9';
	}

	/**
	 * Where a widget's titles go: 'below', 'hover', 'overlay' or 'none'. A
	 * widget saved before the option had « Show titles », which maps to below
	 * or none.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	private static function widget_caption( array $attributes ) {
		$captions = array( 'below', 'hover', 'overlay', 'none' );
		if ( isset( $attributes['widgetCaption'] ) && in_array( $attributes['widgetCaption'], $captions, true ) ) {
			return $attributes['widgetCaption'];
		}
		return ( ! isset( $attributes['widgetShowTitles'] ) || $attributes['widgetShowTitles'] ) ? 'below' : 'none';
	}

	/**
	 * One cell of a widget: the plugin's tile — the picture, a glass pill, the
	 * duration in a chip — which opens the loader's hidden button trigger
	 * beside it, or for an image the plugin's viewer; then the title below.
	 *
	 * In a list, the row holds the tile, the title with the description under
	 * it, and a round button, which is drawn only: view.js makes the whole row
	 * open the media, and the tile's own button is the one in the tab order.
	 *
	 * @param array  $item             The widget's media (`title`, `thumbnailUrl`, `duration`, `description`).
	 * @param string $media            The loader's placeholder, already escaped; '' for an image.
	 * @param string $type             The widget's type: 'video' or 'image'.
	 * @param string $layout           The widget's layout.
	 * @param string $caption          Where the title goes: 'below', 'hover', 'overlay' or 'none'.
	 * @param bool   $show_duration    Whether the duration chip is shown.
	 * @param bool   $show_description Whether a list's row, or the featured lead, shows the description.
	 * @param bool   $is_lead          The featured layout's first media: its title,
	 *                                 description and duration over the picture.
	 * @return string HTML.
	 */
	private static function widget_cell( array $item, $media, $type, $layout, $caption, $show_duration, $show_description, $is_lead = false ) {
		$title    = isset( $item['title'] ) ? self::display_title( sanitize_text_field( $item['title'] ) ) : '';
		$is_image = 'image' === $type;
		$duration = ( $show_duration && ! $is_image && ! empty( $item['duration'] ) ) ? self::clean_duration( $item['duration'] ) : '';

		if ( $is_image ) {
			$label = '' !== $title
				/* translators: %s: the image's title. */
				? sprintf( __( 'Enlarge %s', 'videas' ), $title )
				: __( 'Enlarge the image', 'videas' );
		} else {
			$label = '' !== $title
				/* translators: %s: the video's title. */
				? sprintf( __( 'Play %s', 'videas' ), $title )
				: __( 'Play the video', 'videas' );
		}

		$thumbnail = ! empty( $item['thumbnailUrl'] ) ? esc_url( $item['thumbnailUrl'] ) : '';
		$picture   = '' !== $thumbnail
			? sprintf( '<img class="videas-tile__img" src="%s" alt="" loading="lazy" decoding="async" />', $thumbnail )
			: '';

		$is_list = 'playlist' === $layout;
		// A list's title is beside its thumbnail, never over it.
		$overlaid = ! $is_list && ( $is_lead || in_array( $caption, array( 'hover', 'overlay' ), true ) ) && '' !== $title;

		$foot = '';
		if ( ! $is_image ) {
			$foot .= '<span class="videas-tile__pill">' . self::glyph( 'play' ) . '</span>';
		}
		if ( $overlaid ) {
			$foot .= '<span class="videas-tile__caption">' . esc_html( $title ) . '</span>';
		}
		if ( $is_lead && $show_description && ! empty( $item['description'] ) ) {
			$foot .= '<span class="videas-tile__summary">' . esc_html( sanitize_textarea_field( $item['description'] ) ) . '</span>';
		}
		if ( '' !== $duration ) {
			$foot .= '<span class="videas-tile__duration">' . esc_html( $duration ) . '</span>';
		}
		if ( '' !== $foot ) {
			$foot = '<span class="videas-tile__foot" aria-hidden="true">' . $foot . '</span>';
		}
		$corner = $is_image ? '<span class="videas-tile__expand" aria-hidden="true">' . self::glyph( 'expand' ) . '</span>' : '';

		$description = ( $is_list && $show_description && ! empty( $item['description'] ) )
			? sanitize_textarea_field( $item['description'] )
			: '';

		$meta  = '';
		$below = $is_list ? 'none' !== $caption : ( 'below' === $caption && ! $is_lead );
		if ( $below && '' !== $title ) {
			$meta .= '<span class="videas-widget__title">' . esc_html( $title ) . '</span>';
		}
		if ( '' !== $description ) {
			$meta .= '<span class="videas-widget__description">' . esc_html( $description ) . '</span>';
		}
		if ( '' !== $meta ) {
			$meta = '<span class="videas-widget__meta">' . $meta . '</span>';
		}
		if ( $is_list ) {
			$meta .= '<span class="videas-widget__go" aria-hidden="true">' . self::glyph( $is_image ? 'expand' : 'play' ) . '</span>';
		}

		// A video opens the loader's popover through the hidden trigger beside
		// it; an image is a link to its picture, which view.js opens in the
		// viewer — and which a page without a script still follows.
		if ( $is_image ) {
			$open  = '' !== $thumbnail
				? sprintf( '<a class="videas-tile__open" href="%s" aria-haspopup="dialog" aria-label="%s" data-videas-viewer data-title="%s">', $thumbnail, esc_attr( $label ), esc_attr( $title ) )
				: '<span class="videas-tile__open">';
			$close = '' !== $thumbnail ? '</a>' : '</span>';
		} else {
			$open  = sprintf( '<button type="button" class="videas-tile__open" aria-haspopup="dialog" aria-label="%s" data-videas-opens>', esc_attr( $label ) );
			$close = '</button>';
		}

		return sprintf(
			'<div class="videas-widget__item%8$s"><div class="videas-widget__media videas-tile videas-tile--%1$s">'
				. '%2$s%3$s<span class="videas-tile__shade" aria-hidden="true"></span>%4$s%5$s%9$s%6$s</div>%7$s</div>',
			$is_image ? 'image' : 'video',
			$open, // Escaped above.
			$picture, // Escaped above.
			$corner, // Constant markup.
			$foot, // Escaped above.
			$media, // Escaped attribute by attribute by embed_tag().
			$meta, // Escaped above.
			$is_lead ? ' videas-widget__item--lead' : '',
			$close // Constant markup.
		);
	}

	/**
	 * Wraps a scrolling layout: the track, then a row of controls under it — a
	 * thin progress bar and two outline arrows, outside the pictures.
	 *
	 * The controls are rendered here but stay **hidden** until `view.js` wires
	 * them and sets `data-videas-scroller="on"` (see style.scss): without a
	 * script there are no inert buttons, and the native scrolling — swipe,
	 * wheel, scrollbar — does the job.
	 *
	 * A carousel's last tile peeks past the edge, to say there is more; one
	 * whose media all fit in a row has none to show (`--fits`).
	 *
	 * @param string $cells      The cells, already rendered.
	 * @param int    $total      The number of media.
	 * @param string $layout     'carousel' or 'slider'.
	 * @param string $type_class The type's class (with its space), or ''.
	 * @param string $style      The container's custom properties.
	 * @param array  $attributes Block attributes.
	 * @param string $data       More attributes for the root, already escaped, or ''.
	 * @return string
	 */
	private static function scroller( $cells, $total, $layout, $type_class, $style, array $attributes, $data = '' ) {
		$is_slider = 'slider' === $layout;

		$columns = isset( $attributes['widgetColumns'] ) ? max( 1, min( 6, (int) $attributes['widgetColumns'] ) ) : 3;
		$fits    = ! $is_slider && $total <= $columns ? ' videas-widget--fits' : '';

		$extra = $data;
		if ( $is_slider && ! empty( $attributes['widgetAutoplay'] ) ) {
			$seconds = isset( $attributes['widgetInterval'] ) ? max( 1, min( 30, (int) $attributes['widgetInterval'] ) ) : 5;
			$extra  .= ' data-interval="' . esc_attr( (string) $seconds ) . '"';
		}

		$arrow = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="%s"/></svg>';

		return sprintf(
			'<div class="videas-widget videas-widget--%1$s%2$s%3$s" style="%4$s"%5$s>' .
			'<div class="videas-widget__track">%6$s</div>' .
			'<div class="videas-widget__controls">' .
			'<span class="videas-widget__progress" aria-hidden="true"><span class="videas-widget__progress-bar"></span></span>' .
			'<button type="button" class="videas-widget__nav videas-widget__nav--prev" aria-label="%7$s">%8$s</button>' .
			'<button type="button" class="videas-widget__nav videas-widget__nav--next" aria-label="%9$s">%10$s</button>' .
			'</div></div>',
			esc_attr( $layout ),
			esc_attr( $type_class ),
			esc_attr( $fits ),
			esc_attr( $style ),
			$extra,
			$cells,
			esc_attr__( 'Previous', 'videas' ),
			sprintf( $arrow, 'M15.4 7.4 14 6l-6 6 6 6 1.4-1.4L10.8 12z' ),
			esc_attr__( 'Next', 'videas' ),
			sprintf( $arrow, 'M8.6 16.6 10 18l6-6-6-6-1.4 1.4L13.2 12z' )
		);
	}

	/**
	 * Converts an interface ratio (« 16:9 ») to a decimal.
	 *
	 * The loader's `aspectRatioOf` (`embedSrc.ts`) reads a decimal or the CSS
	 * form « 16 / 9 », and refuses « 16:9 », which leaves the frame its default
	 * 400px height. The decimal is what Videas' own snippet writes
	 * (`aspectRatioToCss()`).
	 *
	 * @param string $ratio A « w:h » ratio, or a decimal already.
	 * @return string
	 */
	private static function aspect_ratio_to_css( $ratio ) {
		$value = trim( (string) $ratio );

		if ( false !== strpos( $value, ':' ) ) {
			$parts  = array_pad( explode( ':', $value, 2 ), 2, '' );
			$width  = (float) $parts[0];
			$height = (float) $parts[1];
			if ( $width > 0 && $height > 0 ) {
				return (string) round( $width / $height, 4 );
			}
			return '1.7778';
		}

		return '' !== $value ? $value : '1.7778';
	}

	/**
	 * Rend une image seule (type image) : pas de player, juste la balise <img>.
	 *
	 * @param array $attributes Attributs du bloc.
	 * @return string
	 */
	public static function image_tag( array $attributes ) {
		$url = isset( $attributes['thumbnailUrl'] ) ? $attributes['thumbnailUrl'] : '';
		if ( '' === $url ) {
			return '';
		}
		$alt   = isset( $attributes['title'] ) ? $attributes['title'] : '';
		$width = ( isset( $attributes['width'] ) && '' !== $attributes['width'] ) ? $attributes['width'] : '100%';
		return sprintf(
			'<img class="videas-image" src="%s" alt="%s" loading="lazy" decoding="async" style="max-width:100%%;width:%s;height:auto;" />',
			esc_url( $url ),
			esc_attr( $alt ),
			esc_attr( $width )
		);
	}
}
