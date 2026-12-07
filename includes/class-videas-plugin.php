<?php
/**
 * Bootstrap du plugin : câble les différents composants.
 *
 * @package Videas
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classe principale (singleton) qui enregistre les composants du plugin.
 */
final class Videas_Plugin {

	/**
	 * Instance unique.
	 *
	 * @var Videas_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Réglages.
	 *
	 * @var Videas_Settings
	 */
	public $settings;

	/**
	 * Renvoie l'instance unique.
	 *
	 * @return Videas_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructeur privé : enregistre les hooks.
	 */
	private function __construct() {
		$this->settings = new Videas_Settings();

		// Les traductions sont chargées automatiquement par WordPress (>= 4.6)
		// pour les plugins hébergés sur wordpress.org — pas de load_plugin_textdomain().
		// Videas_I18n n'intervient que si une langue est forcée dans les réglages ;
		// il doit être câblé ici, avant la première chaîne traduite.
		( new Videas_I18n() )->register();

		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'admin_init', array( $this, 'add_privacy_policy_content' ) );
		// The page's videos, described for search engines once the page is drawn.
		add_action( 'wp_footer', array( 'Videas_Render', 'print_video_schema' ) );

		// Réglages (admin) + proxy REST + shortcode.
		$this->settings->register();
		( new Videas_Rest_Proxy( $this->settings ) )->register();
		( new Videas_Shortcode() )->register();
	}

	/**
	 * Enregistre le bloc Gutenberg à partir de son build.
	 *
	 * Le bloc est un bloc dynamique : le rendu public est produit côté PHP par
	 * Videas_Render (voir le render_callback ci-dessous), ce qui permet de
	 * construire l'URL du loader à partir des réglages (multi-tenant).
	 *
	 * @return void
	 */
	public function register_block() {
		$block_dir = VIDEAS_PLUGIN_DIR . 'build';
		if ( ! file_exists( $block_dir . '/block.json' ) ) {
			// Le bloc n'est pas encore buildé (`npm run build`) : on n'enregistre
			// que le shortcode, qui reste pleinement fonctionnel.
			return;
		}

		register_block_type(
			$block_dir,
			array(
				'render_callback' => array( 'Videas_Render', 'render_block' ),
			)
		);

		// Editor strings: point the block script handle at languages/*.json so the
		// JS side is translated too (handle derived from block.json editorScript).
		wp_set_script_translations( 'videas-media-editor-script', 'videas', VIDEAS_PLUGIN_DIR . 'languages' );
	}

	/**
	 * Suggests a privacy policy paragraph (Settings, then Privacy) describing
	 * what visitors' browsers send to Videas when a page embeds a player.
	 *
	 * @return void
	 */
	public function add_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$player = Videas_Settings::player_url();

		$content = '<p class="privacy-policy-tutorial">'
			. esc_html__( 'Pages that contain a Videas block or shortcode load the Videas player. Adapt the suggested text below to how you use Videas on your site.', 'videas' )
			. '</p>'
			. '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'videas' ) . '</strong> '
			. sprintf(
				/* translators: %s: the address the Videas player loads from, e.g. https://app.videas.com */
				esc_html__( 'Videos, audio and documents on this site are hosted by Videas and played through the Videas player, loaded from %s. When you view a page that contains such media, your browser connects to Videas, which receives your IP address, your browser user agent and the address of the page.', 'videas' ),
				'<a href="' . esc_url( $player ) . '">' . esc_html( wp_parse_url( $player, PHP_URL_HOST ) ) . '</a>'
			)
			. '</p>'
			. '<p>'
			. esc_html__( 'While a media item plays, the player sends Videas playback statistics (time watched, pauses, end of playback), tied to a random identifier stored in your browser\'s local storage. The player also stores your subtitle and transcript text size there. It sets no cookie. Videas uses this data to measure the audience of the media for this site and to resume playback where you left off.', 'videas' )
			. '</p>'
			. '<p>'
			. sprintf(
				/* translators: %s: link to the Videas privacy policy */
				esc_html__( 'For more information, see the Videas privacy policy: %s.', 'videas' ),
				'<a href="https://videas.com/fr/juridique/#privacy">https://videas.com/fr/juridique/#privacy</a>'
			)
			. '</p>';

		wp_add_privacy_policy_content( 'Videas', wp_kses_post( $content ) );
	}
}
