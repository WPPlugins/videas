<?php
/**
 * Langue de l'interface du plugin.
 *
 * WordPress ne connaît qu'une langue de site (et une langue par utilisateur) :
 * il n'existe pas de notion de « langue par plugin ». Cette classe ajoute ce
 * réglage sans toucher au reste de l'admin, en redirigeant le chargement des
 * traductions du seul text domain `videas` :
 *
 * - côté PHP, on charge le `.mo` de la langue choisie sous la locale courante,
 *   pour que seules nos chaînes changent ;
 * - côté JS (éditeur), on réécrit le nom du fichier JSON demandé par
 *   `wp_set_script_translations()` ;
 * - si la langue choisie est celle des sources (anglais), on court-circuite
 *   simplement le chargement.
 *
 * @package Videas
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Applique la langue choisie dans les réglages au text domain du plugin.
 */
class Videas_I18n {

	const DOMAIN = 'videas';

	/**
	 * Langue des chaînes source : elle n'a pas de fichier de traduction.
	 */
	const SOURCE_LOCALE = 'en_US';

	/**
	 * Noms affichés des locales connues. Les locales sans entrée ici sont
	 * affichées telles quelles (ex. `de_DE`) : déposer un `.mo` suffit à les
	 * proposer, sans modifier le code.
	 *
	 * @var array<string,string>
	 */
	private static $names = array(
		'en_US' => 'English',
		'fr_FR' => 'Français',
	);

	/**
	 * Langues proposées : l'anglais (sources) plus chaque `.mo` livré.
	 *
	 * @return array<string,string> Locale => nom affiché.
	 */
	public static function available() {
		$locales = array( self::SOURCE_LOCALE => self::label( self::SOURCE_LOCALE ) );

		foreach ( (array) glob( VIDEAS_PLUGIN_DIR . 'languages/' . self::DOMAIN . '-*.mo' ) as $mofile ) {
			$locale = substr( basename( $mofile, '.mo' ), strlen( self::DOMAIN ) + 1 );
			if ( '' !== $locale ) {
				$locales[ $locale ] = self::label( $locale );
			}
		}

		return $locales;
	}

	/**
	 * Nom affiché d'une locale.
	 *
	 * @param string $locale Locale WordPress (ex. `fr_FR`).
	 * @return string
	 */
	private static function label( $locale ) {
		return isset( self::$names[ $locale ] ) ? self::$names[ $locale ] : $locale;
	}

	/**
	 * Locale forcée par les réglages, ou chaîne vide pour suivre le site.
	 *
	 * Une valeur qui n'est plus proposée (traduction retirée) est ignorée.
	 *
	 * @return string
	 */
	public static function forced_locale() {
		$locale = (string) Videas_Settings::get()['locale'];
		return ( '' !== $locale && isset( self::available()[ $locale ] ) ) ? $locale : '';
	}

	/**
	 * Chemin du `.mo` d'une locale, ou chaîne vide s'il n'y en a pas
	 * (langue des sources).
	 *
	 * @param string $locale Locale WordPress.
	 * @return string
	 */
	private static function mofile( $locale ) {
		$mofile = VIDEAS_PLUGIN_DIR . 'languages/' . self::DOMAIN . '-' . $locale . '.mo';
		return is_readable( $mofile ) ? $mofile : '';
	}

	/**
	 * Enregistre les hooks. Doit être appelé au chargement du plugin, avant
	 * qu'une première chaîne ne soit traduite.
	 *
	 * @return void
	 */
	public function register() {
		$locale = self::forced_locale();
		if ( '' === $locale ) {
			// Aucun forçage : WordPress charge nos traductions comme d'habitude.
			return;
		}

		if ( '' === self::mofile( $locale ) ) {
			// Langue des sources : on empêche le chargement de toute traduction.
			add_filter( 'override_load_textdomain', array( $this, 'skip_translations' ), 10, 2 );
		} else {
			add_action( 'init', array( $this, 'load_forced_locale' ), 0 );
		}

		add_filter( 'load_script_translation_file', array( $this, 'filter_script_translation_file' ), 10, 3 );
	}

	/**
	 * Court-circuite le chargement des traductions de notre text domain.
	 *
	 * @param bool   $override Valeur filtrée.
	 * @param string $domain   Text domain en cours de chargement.
	 * @return bool
	 */
	public function skip_translations( $override, $domain ) {
		return self::DOMAIN === $domain ? true : $override;
	}

	/**
	 * Charge le `.mo` de la langue choisie.
	 *
	 * Il est enregistré sous la locale *courante* du site, et non sous celle du
	 * fichier : c'est ce qui limite le changement à nos seules chaînes. Comme le
	 * text domain est alors déjà chargé, le chargement automatique de WordPress
	 * (« just in time ») n'écrase pas notre choix.
	 *
	 * @return void
	 */
	public function load_forced_locale() {
		$mofile = self::mofile( self::forced_locale() );
		if ( '' !== $mofile ) {
			load_textdomain( self::DOMAIN, $mofile, determine_locale() );
		}
	}

	/**
	 * Redirige le JSON de traduction des scripts vers la langue choisie.
	 *
	 * @param string|false $file   Fichier que WordPress s'apprête à lire.
	 * @param string       $handle Handle du script.
	 * @param string       $domain Text domain du script.
	 * @return string|false
	 */
	public function filter_script_translation_file( $file, $handle, $domain ) {
		if ( self::DOMAIN !== $domain ) {
			return $file;
		}

		$locale = self::forced_locale();
		if ( '' === $locale ) {
			return $file;
		}
		if ( '' === self::mofile( $locale ) ) {
			// Langue des sources : pas de JSON à charger.
			return false;
		}

		// Les JSON sont nommés `videas-<locale>-<md5 du script>.json` : seule la
		// locale change, on conserve l'empreinte calculée par WordPress.
		if ( is_string( $file ) && preg_match( '/-([0-9a-f]{32})\.json$/', $file, $matches ) ) {
			return VIDEAS_PLUGIN_DIR . 'languages/' . self::DOMAIN . '-' . $locale . '-' . $matches[1] . '.json';
		}

		return $file;
	}
}
