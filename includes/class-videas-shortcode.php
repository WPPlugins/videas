<?php
/**
 * Shortcode [videas] : filet universel pour l'éditeur classique et les page
 * builders. Même moteur de rendu que le bloc Gutenberg.
 *
 * Exemple : [videas embed="1a2b3c…" mode="inline" ratio="16:9" width="100%"]
 * Popover  : [videas embed="…" mode="popover" trigger="thumbnail" thumbnail="…" color="#884aff"]
 * Collection : [videas embed="…" type="collection" collection_subtype="videos" layout="sidebar" theme="dark"]
 * Audio card : [videas embed="…" type="audio" mode="popover" trigger="thumbnail" title="…" thumbnail="…"]
 *
 * @package Videas
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enregistre le shortcode.
 */
class Videas_Shortcode {

	/**
	 * Enregistre le hook.
	 *
	 * @return void
	 */
	public function register() {
		add_shortcode( 'videas', array( $this, 'render' ) );
	}

	/**
	 * Rendu du shortcode.
	 *
	 * @param array $atts Attributs du shortcode.
	 * @return string
	 */
	public function render( $atts ) {
		$atts = shortcode_atts(
			array(
				'embed'              => '',
				'id'                 => '', // alias de `embed`.
				'mode'               => '',
				'ratio'              => '',
				'width'              => '',
				'autoplay'           => '',
				'muted'              => '',
				'loop'               => '',
				'controls'           => '',
				// Mode popover : type de déclencheur, libellé, miniature, couleur.
				'trigger'            => '',
				'trigger_label'      => '',
				'thumbnail'          => '',
				'color'              => '',
				// Popover audio card: its title (else the default label).
				'title'              => '',
				// Type de média (dimensionnement) et personnalisation.
				'type'               => '',
				'collection_subtype' => '',
				'layout'             => '',
				'theme'              => '',
				'slideshow_duration' => '',
				'auto_play_next'     => '',
				'shuffle'            => '',
				'show_playlist'      => '',
				'show_waveform'      => '',
				'enable_slideshow'   => '',
				'enable_zoom'        => '',
				'enable_download'    => '',
				'enable_fullscreen'  => '',
			),
			$atts,
			'videas'
		);

		$embed = '' !== $atts['embed'] ? $atts['embed'] : $atts['id'];
		if ( '' === $embed ) {
			return '';
		}

		// The width is the wrapper's, as on the block: handed to the loader, it
		// fixed the frame at that many pixels, wider than a phone's screen, and
		// the whole page scrolled sideways. The player fills the wrapper.
		$width = preg_replace( '/[^0-9a-z%.\s]/i', '', (string) $atts['width'] );
		$map   = array(
			'embed' => $embed,
			'mode'  => $atts['mode'],
			'ratio' => $atts['ratio'],
			'width' => '100%',
		);
		foreach ( array( 'autoplay', 'muted', 'loop', 'controls' ) as $flag ) {
			if ( '' !== $atts[ $flag ] ) {
				$map[ $flag ] = filter_var( $atts[ $flag ], FILTER_VALIDATE_BOOLEAN );
			}
		}
		$strings = array(
			'trigger',
			'trigger_label',
			'thumbnail',
			'color',
			'title',
			'type',
			'collection_subtype',
			'layout',
			'theme',
			'slideshow_duration',
		);
		foreach ( $strings as $option ) {
			if ( '' !== $atts[ $option ] ) {
				$map[ $option ] = $atts[ $option ];
			}
		}
		$booleans = array(
			'auto_play_next',
			'shuffle',
			'show_playlist',
			'show_waveform',
			'enable_slideshow',
			'enable_zoom',
			'enable_download',
			'enable_fullscreen',
		);
		foreach ( $booleans as $option ) {
			if ( '' !== $atts[ $option ] ) {
				$map[ $option ] = filter_var( $atts[ $option ], FILTER_VALIDATE_BOOLEAN );
			}
		}

		$tag = Videas_Render::embed_tag( $map );
		if ( '' === $width || '100%' === $width ) {
			return $tag;
		}
		return sprintf(
			'<div class="videas-shortcode" style="width:%s;max-width:100%%;">%s</div>',
			esc_attr( $width ),
			$tag // Escaped attribute by attribute by embed_tag().
		);
	}
}
