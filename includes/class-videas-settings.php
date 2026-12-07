<?php
/**
 * Plugin settings: the connection to Videas and the player's defaults.
 *
 * Connecting is Videas' connect handshake: the administrator approves the
 * site on Videas, which sends them back with a one-time code; the server
 * exchanges it, with the PKCE verifier, for an organization-scoped `ak_` key
 * that lives until revoked, stored encrypted. It is the only way in: the
 * plugin takes no key pasted by hand.
 *
 * @package Videas
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings and connection.
 */
class Videas_Settings {

	const MENU_SLUG  = 'videas';
	const CAPABILITY = 'manage_options';

	/**
	 * The name the plugin gives itself when it asks for a key: Videas names
	 * the key after it, beside the site's origin.
	 */
	const CLIENT_NAME = 'WordPress';

	/**
	 * Browsing the library: the picker's lists, counts, workspaces and folders.
	 */
	const PERMISSION_READ = 'assets.library.read';

	/**
	 * Inserting a media: what is inserted is its default embed.
	 */
	const PERMISSION_EMBED = 'assets.library.embed';

	/**
	 * Uploading from the editor: opening an upload, and giving it up.
	 */
	const PERMISSION_UPLOAD = 'assets.library.upload';

	/**
	 * The permissions the plugin asks for. The human approving may leave some
	 * out, so the key holds what the exchange answered (`scope`), and the
	 * actions needing the others are not offered.
	 */
	const SCOPE = self::PERMISSION_READ . ' ' . self::PERMISSION_EMBED . ' ' . self::PERMISSION_UPLOAD;

	/**
	 * The Videas app, where an administrator approves the connection. The
	 * plugin connects to this host and no other; a development install
	 * overrides it with the `VIDEAS_APP_URL` constant in `wp-config.php`.
	 */
	const APP_URL = 'https://app.videas.com';

	/**
	 * The Videas public API's host, `/v1` excluded; a development install
	 * overrides it with the `VIDEAS_API_URL` constant in `wp-config.php`.
	 */
	const API_URL = 'https://api.videas.com';

	/**
	 * Where somebody with no Videas account opens one: « Try Videas », on the
	 * page before the site is connected.
	 */
	const SIGNUP_URL = 'https://app.videas.com/signup';

	/**
	 * The plugin's guide on the help centre, in French.
	 */
	const GUIDE_URL_FR = 'https://videas.com/fr/aide/extension-wordpress-videas/';

	/**
	 * The plugin's guide on the help centre, in English, for every other language.
	 */
	const GUIDE_URL_EN = 'https://videas.com/en/helpdesk/wordpress-plugin/';

	/**
	 * The query argument that opens a new page on the Videas block, empty:
	 * the editor shows its media picker. `post-new.php` takes a `content`
	 * argument, but escapes it, so the block's comment would land as text.
	 */
	const NEW_PAGE_ARG = 'videas_block';

	/**
	 * The block a new page opens on, serialized.
	 */
	const NEW_PAGE_CONTENT = '<!-- wp:videas/media /-->';

	/**
	 * The transient holding the organization's media count, for the page's
	 * account line. `uninstall.php` deletes it too.
	 */
	const MEDIA_COUNT_TRANSIENT = 'videas_media_count';

	/**
	 * How long the page waits for the media count, in seconds: a slow API
	 * leaves the count out rather than hold the page.
	 */
	const MEDIA_COUNT_TIMEOUT = 3;

	/**
	 * Stored keys the settings do not hold: a platform address and an API
	 * address an install may carry. They are dropped on read, so the next
	 * write removes them from the option; `platform_url` is read first, as the
	 * player's host while none is stored (see `get()`).
	 */
	const RETIRED_KEYS = array( 'platform_url', 'api_url' );

	/**
	 * Where a stored key can come from that the plugin obtained itself, and so
	 * revokes when it lets the key go: the connect handshake, and the OAuth
	 * sign-in an install may still hold a key from. A key from anywhere else
	 * was pasted by an administrator, who may use it elsewhere too: it is only
	 * forgotten.
	 */
	const OWN_KEY_SOURCES = array( 'connect', 'oauth' );

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'player_url'    => '',
			'api_key_enc'   => '',
			'connected'     => false,
			'key_label'     => '',
			'key_source'    => '',
			'org_label'     => '',
			'scope'         => '',
			'scope_known'   => false,
			'locale'        => '',
			'default_mode'  => 'inline',
			'default_ratio' => '16:9',
			'autoplay'      => false,
			// A VideoObject per video of a public page, for search engines.
			'video_schema'  => true,
		);
	}

	/**
	 * The settings merged over the defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$stored = get_option( VIDEAS_OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		// A `platform_url` other than the app's is the host the install's
		// embeds named, white-label or not: the player loads from it until an
		// embed names another.
		if ( empty( $stored['player_url'] ) && ! empty( $stored['platform_url'] ) ) {
			$origin = self::origin_of( (string) $stored['platform_url'] );
			if ( '' !== $origin && self::app_url() !== $origin ) {
				$stored['player_url'] = $origin;
			}
		}
		// A scope stored without saying whether it is known is known when it
		// lists a permission: an empty one is a key nothing described.
		if ( ! isset( $stored['scope_known'] ) ) {
			$stored['scope_known'] = '' !== trim( (string) ( $stored['scope'] ?? '' ) );
		}
		foreach ( self::RETIRED_KEYS as $retired ) {
			unset( $stored[ $retired ] );
		}
		return wp_parse_args( $stored, self::defaults() );
	}

	/**
	 * A URL's origin, for `http` and `https` alone.
	 *
	 * @param string $url An absolute URL.
	 * @return string The origin, with no trailing slash; empty for anything else.
	 */
	private static function origin_of( $url ) {
		$parts = wp_parse_url( $url );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) || ! in_array( $parts['scheme'], array( 'https', 'http' ), true ) ) {
			return '';
		}
		return $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' );
	}

	/**
	 * Updates a subset of the settings.
	 *
	 * @param array $patch Fields to change.
	 * @return void
	 */
	public static function update( array $patch ) {
		update_option( VIDEAS_OPTION, array_merge( self::get(), $patch ) );
	}

	/**
	 * A host the plugin talks to: the `wp-config.php` constant when a
	 * development install defines one, the plugin's own otherwise.
	 *
	 * @param string $constant The `wp-config.php` constant's name.
	 * @param string $fallback The plugin's host.
	 * @return string An origin, with no trailing slash.
	 */
	private static function host( $constant, $fallback ) {
		if ( defined( $constant ) ) {
			$override = esc_url_raw( trim( (string) constant( $constant ) ), array( 'https', 'http' ) );
			if ( '' !== $override ) {
				return untrailingslashit( $override );
			}
		}
		return $fallback;
	}

	/**
	 * The Videas app's URL, where the connection is approved.
	 *
	 * @return string
	 */
	public static function app_url() {
		return self::host( 'VIDEAS_APP_URL', self::APP_URL );
	}

	/**
	 * The public API's host, `/v1` excluded.
	 *
	 * @return string
	 */
	public static function api_url() {
		return self::host( 'VIDEAS_API_URL', self::API_URL );
	}

	/**
	 * The plugin's guide, in the language this page is read in: the plugin's
	 * own when one is chosen, the administrator's otherwise.
	 *
	 * @return string
	 */
	public static function guide_url() {
		$locale = Videas_I18n::forced_locale();
		if ( '' === $locale ) {
			$locale = get_user_locale();
		}
		return 0 === strpos( $locale, 'fr' ) ? self::GUIDE_URL_FR : self::GUIDE_URL_EN;
	}

	/**
	 * The player's host (`/embed.js`, the iframe): the one the last embed
	 * fetched named, the app's until then.
	 *
	 * @return string
	 */
	public static function player_url() {
		$stored = untrailingslashit( (string) self::get()['player_url'] );
		return '' !== $stored ? $stored : self::app_url();
	}

	/**
	 * Adopts the host an embed's player loads from, when it differs from the
	 * stored one: what the API answers about where an embed lives is the
	 * truth about it. The app host the plugin connects to does not move.
	 *
	 * @param string $url An absolute URL on the player's host (`script_url`).
	 * @return void
	 */
	public function adopt_player_from( $url ) {
		$origin = self::origin_of( $url );
		if ( '' !== $origin && self::player_url() !== $origin ) {
			self::update( array( 'player_url' => esc_url_raw( $origin ) ) );
		}
	}

	/**
	 * The permissions the stored key holds, as the exchange answered them —
	 * an empty list for a key that holds none of them. Null when the scope is
	 * unknown, for a key no exchange described, which holds everything:
	 * Videas still refuses what the key lacks, and the proxy words that
	 * refusal.
	 *
	 * @return string[]|null
	 */
	public static function permissions() {
		$settings = self::get();
		if ( ! $settings['scope_known'] ) {
			return null;
		}
		return array_values( array_filter( explode( ' ', (string) $settings['scope'] ) ) );
	}

	/**
	 * Whether the stored key holds a permission.
	 *
	 * @param string $permission A permission's key.
	 * @return bool
	 */
	public static function holds( $permission ) {
		$held = self::permissions();
		return null === $held || in_array( $permission, $held, true );
	}

	/**
	 * The permissions the plugin asks for that the stored key does not hold.
	 *
	 * @return string[]
	 */
	public static function missing_permissions() {
		return array_values( array_filter( explode( ' ', self::SCOPE ), fn( $permission ) => ! self::holds( $permission ) ) );
	}

	/**
	 * What to tell somebody whose action needs a permission the key lacks:
	 * which action, and how an administrator grants it. The editor words the
	 * same sentences (`src/permissions.js`).
	 *
	 * @param string $permission One of the three `PERMISSION_*`.
	 * @return string Empty for any other permission.
	 */
	public static function missing_permission_message( $permission ) {
		switch ( $permission ) {
			case self::PERMISSION_READ:
				/* translators: %s: the permission's key, assets.library.read. */
				$message = __( 'This site’s Videas connection does not allow browsing the media library (%s). An administrator can grant it: disconnect in the Videas settings, then connect again and keep that permission checked.', 'videas' );
				break;
			case self::PERMISSION_EMBED:
				/* translators: %s: the permission's key, assets.library.embed. */
				$message = __( 'This site’s Videas connection does not allow inserting media (%s). An administrator can grant it: disconnect in the Videas settings, then connect again and keep that permission checked.', 'videas' );
				break;
			case self::PERMISSION_UPLOAD:
				/* translators: %s: the permission's key, assets.library.upload. */
				$message = __( 'This site’s Videas connection does not allow uploading media (%s). An administrator can grant it: disconnect in the Videas settings, then connect again and keep that permission checked.', 'videas' );
				break;
			default:
				return '';
		}
		return sprintf( $message, $permission );
	}

	/**
	 * The decrypted access key (never sent to the browser).
	 *
	 * @return string
	 */
	public function get_api_key() {
		return Videas_Crypto::decrypt( self::get()['api_key_enc'] );
	}

	/**
	 * How many media the organization holds, for the page's account line:
	 * `GET /v1/assets/count`, kept ten minutes. Null whenever it is not known —
	 * no key, a key that may not read the library, an API that failed or was
	 * slow — which is kept a minute, so that a down API does not hold every
	 * load of the page. A count is kept for the key it was read with.
	 *
	 * @return int|null
	 */
	public function media_count() {
		if ( ! $this->is_connected() || ! self::holds( self::PERMISSION_READ ) ) {
			return null;
		}
		$for    = md5( (string) self::get()['api_key_enc'] );
		$cached = get_transient( self::MEDIA_COUNT_TRANSIENT );
		if ( is_array( $cached ) && isset( $cached['for'] ) && $for === $cached['for'] ) {
			return isset( $cached['count'] ) && is_int( $cached['count'] ) ? $cached['count'] : null;
		}

		$result = ( new Videas_Api_Client( $this ) )->request( 'GET', '/assets/count', array(), null, self::MEDIA_COUNT_TIMEOUT );
		$count  = null;
		if ( 200 === $result['code'] && is_array( $result['data'] ) && isset( $result['data']['count'] ) && is_numeric( $result['data']['count'] ) ) {
			$count = max( 0, (int) $result['data']['count'] );
		}
		set_transient(
			self::MEDIA_COUNT_TRANSIENT,
			array(
				'for'   => $for,
				'count' => $count,
			),
			null === $count ? MINUTE_IN_SECONDS : 10 * MINUTE_IN_SECONDS
		);
		return $count;
	}

	/**
	 * Whether an account is connected.
	 *
	 * @return bool
	 */
	public function is_connected() {
		return '' !== $this->get_api_key();
	}

	/**
	 * Registers the admin hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin' ) );
		add_action( 'admin_post_videas_save', array( $this, 'handle_save' ) );
		add_action( 'admin_post_videas_connect', array( $this, 'handle_connect' ) );
		add_action( 'admin_post_videas_disconnect', array( $this, 'handle_disconnect' ) );
		add_action( 'admin_init', array( $this, 'maybe_handle_connect_callback' ) );
		add_filter( 'default_content', array( $this, 'new_page_content' ), 10, 2 );
	}

	/**
	 * The address of a new page that opens on the Videas block.
	 *
	 * @return string
	 */
	public static function new_page_url() {
		return add_query_arg(
			array(
				'post_type'        => 'page',
				self::NEW_PAGE_ARG => '1',
			),
			admin_url( 'post-new.php' )
		);
	}

	/**
	 * Gives a new post opened from `new_page_url()` the empty Videas block.
	 *
	 * @param string  $content The new post's content.
	 * @param WP_Post $post    The new post.
	 * @return string
	 */
	public function new_page_content( $content, $post ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only fills an empty new draft, as post-new.php's own `content` argument does.
		if ( '' !== $content || empty( $_GET[ self::NEW_PAGE_ARG ] ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $content;
		}
		return self::NEW_PAGE_CONTENT;
	}

	/**
	 * Adds the menu entry.
	 *
	 * @return void
	 */
	public function add_menu() {
		add_menu_page(
			__( 'Videas', 'videas' ),
			__( 'Videas', 'videas' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( $this, 'render_page' ),
			self::menu_icon(),
			26
		);
	}

	/**
	 * Videas' « v. » for the admin menu, as WordPress takes a custom icon: a
	 * base64 SVG data URI in one colour, which the admin colour scheme repaints.
	 *
	 * @return string
	 */
	private static function menu_icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="40 40 220 220">'
			. '<path fill="black" d="M67.52 72.26h37.44l38.87 119.58h.65l37.96-119.58h35.5l-55.71 155.47h-38.87z"/>'
			. '<rect fill="black" x="200.8" y="187.2" width="31.67" height="40.54"/></svg>';
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the data URI add_menu_page() asks for.
		return 'data:image/svg+xml;base64,' . base64_encode( $svg );
	}

	/**
	 * Loads the settings page's stylesheet (on that page only).
	 *
	 * @param string $hook Hook suffix of the current page.
	 * @return void
	 */
	public function enqueue_admin( $hook ) {
		if ( 'toplevel_page_' . self::MENU_SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'videas-admin', VIDEAS_PLUGIN_URL . 'assets/admin.css', array(), VIDEAS_VERSION );
	}

	/**
	 * Saves the plugin's language and the player's defaults, then tests the
	 * connection when there is one.
	 *
	 * @return void
	 */
	public function handle_save() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Unauthorized action.', 'videas' ) );
		}
		check_admin_referer( 'videas_save' );

		$patch = array(
			'locale'        => $this->validate_locale( isset( $_POST['locale'] ) ? sanitize_text_field( wp_unslash( $_POST['locale'] ) ) : '' ),
			'default_mode'  => ( isset( $_POST['default_mode'] ) && 'popover' === $_POST['default_mode'] ) ? 'popover' : 'inline',
			'default_ratio' => isset( $_POST['default_ratio'] ) ? sanitize_text_field( wp_unslash( $_POST['default_ratio'] ) ) : '16:9',
			'autoplay'      => ! empty( $_POST['autoplay'] ),
			'video_schema'  => ! empty( $_POST['video_schema'] ),
		);

		self::update( $patch );

		$notice = $this->test_connection();
		$this->redirect_with_notice( $notice );
	}

	/**
	 * The settings page's address: the handshake's `redirect_uri`, where
	 * Videas sends the administrator back with its answer.
	 *
	 * @return string
	 */
	private static function redirect_uri() {
		return admin_url( 'admin.php?page=' . self::MENU_SLUG );
	}

	/**
	 * The transient holding the pending handshake's state and PKCE verifier.
	 * `uninstall.php` purges it by this prefix.
	 *
	 * @return string
	 */
	private static function pending_key() {
		return 'videas_connect_pending_' . get_current_user_id();
	}

	/**
	 * How long a callback's claim on the pending handshake's code holds, in
	 * seconds: as long as its exchange may last, and a little more.
	 */
	const EXCHANGE_CLAIM = Videas_Api_Client::EXCHANGE_BUDGET + 5;

	/**
	 * Whether a callback of this administrator's is exchanging the code right
	 * now: another one, reloaded meanwhile, waits for that answer rather than
	 * sending the same code too.
	 *
	 * @param mixed $pending The pending handshake's transient.
	 * @return bool
	 */
	private static function exchange_claimed( $pending ) {
		return is_array( $pending ) && ! empty( $pending['exchanging'] ) && time() - (int) $pending['exchanging'] < self::EXCHANGE_CLAIM;
	}

	/**
	 * Whether this administrator's connection is still waiting on Videas'
	 * answer to the exchange.
	 *
	 * @return bool
	 */
	public static function is_exchanging() {
		return self::exchange_claimed( get_transient( self::pending_key() ) );
	}

	/**
	 * Whether Videas will send its answer back to the settings page: it does
	 * over `https`, and over plain `http` to `localhost` and `127.0.0.1` alone.
	 *
	 * @return bool
	 */
	private static function redirect_is_admitted() {
		$scheme = wp_parse_url( self::redirect_uri(), PHP_URL_SCHEME );
		$host   = strtolower( (string) wp_parse_url( self::redirect_uri(), PHP_URL_HOST ) );
		return 'https' === $scheme || ( 'http' === $scheme && in_array( $host, array( 'localhost', '127.0.0.1' ), true ) );
	}

	/**
	 * Opens the connect handshake: sends the administrator to Videas, where
	 * they approve the site, with a `state` and a PKCE S256 challenge.
	 *
	 * @return void
	 */
	public function handle_connect() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Unauthorized action.', 'videas' ) );
		}
		check_admin_referer( 'videas_connect' );

		// A connected site keeps its key: a form left open from before the
		// connection would otherwise mint a second one. The page shows the
		// connection as it is.
		if ( $this->is_connected() ) {
			wp_safe_redirect( self::redirect_uri() );
			exit;
		}

		// Videas refuses such a request without redirecting: say why here
		// rather than leave the administrator on its error.
		if ( ! self::redirect_is_admitted() ) {
			$this->redirect_with_notice( 'connect_insecure' );
		}

		$state    = wp_generate_password( 32, false );
		$verifier = wp_generate_password( 64, false );
		// Videas waits ten minutes for a decision.
		set_transient(
			self::pending_key(),
			array(
				'state'    => $state,
				'verifier' => $verifier,
			),
			10 * MINUTE_IN_SECONDS
		);

		// No method is named: S256 is the only one Videas takes.
		$query    = array(
			'client_name'    => self::CLIENT_NAME,
			'redirect_uri'   => self::redirect_uri(),
			'scope'          => self::SCOPE,
			'state'          => $state,
			'code_challenge' => rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- RFC 7636 S256 challenge.
		);
		$open_url = self::app_url() . '/api/app/connect?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );

		wp_redirect( $open_url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- deliberate redirect to Videas, which asks the administrator to approve the site.
		exit;
	}

	/**
	 * Handles Videas' answer on the settings page: `?code&state` on an
	 * approval, `?error=access_denied&state` on a denial.
	 *
	 * @return void
	 */
	public function maybe_handle_connect_callback() {
		if ( ! is_admin() || ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the handshake is protected by its state parameter.
		if ( ! isset( $_GET['page'], $_GET['state'] ) || self::MENU_SLUG !== $_GET['page'] || ( ! isset( $_GET['code'] ) && ! isset( $_GET['error'] ) ) ) {
			return;
		}
		$state = sanitize_text_field( wp_unslash( $_GET['state'] ) );
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$error = isset( $_GET['error'] ) ? sanitize_key( wp_unslash( $_GET['error'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$pending = get_transient( self::pending_key() );
		if ( ! is_array( $pending ) || empty( $pending['state'] ) || ! hash_equals( (string) $pending['state'], $state ) ) {
			// A callback whose handshake is over — reloaded, or reopened from
			// the history, once the site is connected — has nothing left to
			// do: the page is shown as it is, connected, with no warning.
			if ( $this->is_connected() ) {
				wp_safe_redirect( self::redirect_uri() );
				exit;
			}
			$this->redirect_with_notice( 'connect_state' );
		}
		if ( '' !== $error ) {
			delete_transient( self::pending_key() );
			$this->redirect_with_notice( 'access_denied' === $error ? 'connect_denied' : 'connect_failed' );
		}

		// The callback reloaded while its first request still waits on Videas:
		// sending the same code again would race that request, and whichever
		// lost would answer a refusal over a site that connected. This one
		// says the connection is under way instead.
		if ( self::exchange_claimed( $pending ) ) {
			$this->redirect_with_notice( 'connect_in_progress' );
		}
		unset( $pending['exchanging'] );
		set_transient( self::pending_key(), array_merge( $pending, array( 'exchanging' => time() ) ), 10 * MINUTE_IN_SECONDS );

		// Server-to-server exchange of the code for the key. The client sends
		// the same code again after a 429, a 5xx or no answer, which leave it
		// collectable; any other answer ends it. The verifier is kept until
		// then, so that the callback opened again within the code's sixty
		// seconds tries again rather than failing on a state it no longer
		// finds.
		$result = ( new Videas_Api_Client( $this ) )->exchange( $code, (string) $pending['verifier'] );
		$body   = is_array( $result['data'] ) ? $result['data'] : array();
		// The key is never printed: it is kept as Videas wrote it.
		$key = isset( $body['api_key'] ) && is_string( $body['api_key'] ) ? $body['api_key'] : '';

		if ( 200 === $result['code'] && '' !== $key ) {
			// Another administrator may have connected the site while this
			// one approved: the key this one replaces is let go.
			$this->revoke_stored_key();
			$described   = isset( $body['permissions'] ) && is_array( $body['permissions'] );
			$permissions = $described ? array_filter( $body['permissions'], 'is_string' ) : array();
			self::update(
				array(
					'api_key_enc' => Videas_Crypto::encrypt( $key ),
					'key_label'   => self::text_field( $body, 'prefix' ),
					'key_source'  => 'connect',
					'org_label'   => self::text_field( $body, 'organization_name' ),
					'scope'       => implode( ' ', array_map( 'sanitize_text_field', $permissions ) ),
					'scope_known' => $described,
				)
			);
		}

		if ( Videas_Api_Client::exchange_may_retry( $result ) ) {
			set_transient( self::pending_key(), $pending, 10 * MINUTE_IN_SECONDS );
		} else {
			delete_transient( self::pending_key() );
		}
		if ( 200 !== $result['code'] || '' === $key ) {
			$this->redirect_with_notice( self::exchange_notice( $result ) );
		}

		$this->redirect_with_notice( $this->test_connection() );
	}

	/**
	 * A string field of an API answer, sanitized; empty when it is missing or
	 * not a string.
	 *
	 * @param array  $body The decoded answer.
	 * @param string $name The field.
	 * @return string
	 */
	private static function text_field( array $body, $name ) {
		return isset( $body[ $name ] ) && is_string( $body[ $name ] ) ? sanitize_text_field( $body[ $name ] ) : '';
	}

	/**
	 * The notice an exchange that gave no key ends on. Videas answers 400 to
	 * any problem with the code, the verifier or the permissions it was
	 * approved for, indistinguishable on purpose, 404 when the organization's
	 * integrations were turned off, and 429 after too many handshakes from one
	 * address; a 429 or a 5xx reaches here once the client's retries with the
	 * same code have run out.
	 *
	 * @param array $result Normalized client result.
	 * @return string Notice code.
	 */
	private static function exchange_notice( array $result ) {
		if ( '' !== $result['error'] ) {
			return 'connect_unreachable';
		}
		$notices = array(
			400 => 'connect_refused',
			404 => 'connect_unavailable',
			429 => 'connect_rate_limited',
			502 => 'connect_unreachable',
			503 => 'connect_unreachable',
			504 => 'connect_unreachable',
		);
		return $notices[ $result['code'] ] ?? 'connect_failed';
	}

	/**
	 * Revokes the stored key on Videas, best effort, when the plugin obtained
	 * it itself (`OWN_KEY_SOURCES`).
	 *
	 * @return void
	 */
	private function revoke_stored_key() {
		if ( $this->is_connected() && in_array( self::get()['key_source'], self::OWN_KEY_SOURCES, true ) ) {
			( new Videas_Api_Client( $this ) )->revoke();
		}
	}

	/**
	 * Disconnects the account: the key is revoked on Videas, best effort,
	 * then the local copy is erased whatever Videas answered.
	 *
	 * @return void
	 */
	public function handle_disconnect() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Unauthorized action.', 'videas' ) );
		}
		check_admin_referer( 'videas_disconnect' );

		$this->revoke_stored_key();

		self::update(
			array(
				'api_key_enc' => '',
				'connected'   => false,
				'key_label'   => '',
				'key_source'  => '',
				'org_label'   => '',
				'scope'       => '',
				'scope_known' => false,
			)
		);
		delete_transient( self::MEDIA_COUNT_TRANSIENT );
		$this->redirect_with_notice( 'disconnected' );
	}

	/**
	 * Validates the posted language: only an offered one is accepted, anything
	 * else falls back to « same as the site ».
	 *
	 * @param string $locale Already sanitized locale.
	 * @return string A valid locale, or an empty string.
	 */
	private function validate_locale( $locale ) {
		return isset( Videas_I18n::available()[ $locale ] ) ? $locale : '';
	}

	/**
	 * Tests the connection with a `GET /v1/workspaces`. A `403` is a live key
	 * that does not hold `assets.library.read`: connected, like a key that
	 * lacks any other of the plugin's permissions, and the notice says so.
	 * The stored scope loses that permission; an unknown one, which held
	 * everything, becomes the plugin's permissions but that one.
	 *
	 * @return string Notice code.
	 */
	private function test_connection() {
		if ( '' === $this->get_api_key() ) {
			return 'saved';
		}
		$client = new Videas_Api_Client( $this );
		$result = $client->request( 'GET', '/workspaces', array( 'limit' => 1 ) );

		if ( 403 === $result['code'] ) {
			$held = self::permissions() ?? explode( ' ', self::SCOPE );
			self::update(
				array(
					'scope'       => implode( ' ', array_diff( $held, array( self::PERMISSION_READ ) ) ),
					'scope_known' => true,
				)
			);
		}
		if ( 200 === $result['code'] || 403 === $result['code'] ) {
			self::update( array( 'connected' => true ) );
			return empty( self::missing_permissions() ) ? 'connected' : 'connected_partial';
		}
		self::update( array( 'connected' => false ) );
		return 401 === $result['code'] ? 'bad_key' : 'unreachable';
	}

	/**
	 * Redirects to the settings page with a notice code.
	 *
	 * @param string $code Notice code.
	 * @return void
	 */
	private function redirect_with_notice( $code ) {
		wp_safe_redirect( add_query_arg( 'videas_notice', $code, self::redirect_uri() ) );
		exit;
	}

	/**
	 * Renders the settings page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$s           = self::get();
		$connected   = $this->is_connected();
		$exchanging  = self::is_exchanging();
		$app_url     = self::app_url();
		$media_count = $connected ? $this->media_count() : null;
		require VIDEAS_PLUGIN_DIR . 'includes/views/settings-page.php';
	}
}
