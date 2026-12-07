<?php
/**
 * Plugin Name:       Videas
 * Plugin URI:        https://videas.com/en/helpdesk/wordpress-plugin/
 * Description:       Embed your Videas media (video, audio, PDF, image collections) with the Videas player, right from the editor.
 * Version:           0.1.1
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Videas
 * Author URI:        https://videas.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       videas
 * Domain Path:       /languages
 *
 * @package Videas
 */

// Pas d'accès direct.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'VIDEAS_VERSION', '0.1.1' );
define( 'VIDEAS_PLUGIN_FILE', __FILE__ );
define( 'VIDEAS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'VIDEAS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/** Espace de noms du proxy REST exposé par le plugin. */
define( 'VIDEAS_REST_NAMESPACE', 'videas/v1' );

/** Clé de l'option WordPress où sont stockés les réglages (dont la clé chiffrée). */
define( 'VIDEAS_OPTION', 'videas_settings' );

require_once VIDEAS_PLUGIN_DIR . 'includes/class-videas-crypto.php';
require_once VIDEAS_PLUGIN_DIR . 'includes/class-videas-settings.php';
require_once VIDEAS_PLUGIN_DIR . 'includes/class-videas-i18n.php';
require_once VIDEAS_PLUGIN_DIR . 'includes/class-videas-api-client.php';
require_once VIDEAS_PLUGIN_DIR . 'includes/class-videas-rest-proxy.php';
require_once VIDEAS_PLUGIN_DIR . 'includes/class-videas-render.php';
require_once VIDEAS_PLUGIN_DIR . 'includes/class-videas-shortcode.php';
require_once VIDEAS_PLUGIN_DIR . 'includes/class-videas-plugin.php';

/**
 * Point d'entrée : instancie le plugin une fois tout WordPress chargé.
 *
 * @return Videas_Plugin
 */
function videas() {
	return Videas_Plugin::instance();
}

videas();
