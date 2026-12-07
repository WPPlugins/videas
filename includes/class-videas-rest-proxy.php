<?php
/**
 * REST proxy: serves /wp-json/videas/v1/* and relays to the Videas public API
 * (`/v1`), attaching the key server-side.
 *
 * The editor's JS NEVER calls the Videas API with the key: it goes through
 * these routes, guarded by capability + nonce (through wp.apiFetch), and the
 * server attaches the access key.
 *
 * The one exception is a file's bytes: `POST /uploads` opens the upload here,
 * and the browser sends the file straight to the `upload_url` Videas answers,
 * with the token scoped to that one upload. PHP never holds the file. When
 * that transfer fails, `DELETE /uploads/{id}` gives the upload up here, so
 * its asset does not wait in `uploading` for the upload to expire.
 *
 * @package Videas
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and serves the proxy routes.
 */
class Videas_Rest_Proxy {

	/**
	 * The filters `GET /v1/assets` and its count take.
	 */
	const ASSET_FILTERS = array( 'type', 'workspace_id', 'search', 'status', 'parent' );

	/**
	 * The paging parameters every `/v1` list takes.
	 */
	const PAGING = array( 'limit', 'after', 'order' );

	/**
	 * API client.
	 *
	 * @var Videas_Api_Client
	 */
	private $client;

	/**
	 * Settings.
	 *
	 * @var Videas_Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Videas_Settings $settings Settings.
	 */
	public function __construct( Videas_Settings $settings ) {
		$this->settings = $settings;
		$this->client   = new Videas_Api_Client( $settings );
	}

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Checks the user's capability.
	 *
	 * @return bool
	 */
	public function can_use() {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Checks the user may also upload files: opening an upload puts a file in
	 * the organization's library, which WordPress reserves to `upload_files`.
	 *
	 * @return bool
	 */
	public function can_upload() {
		return $this->can_use() && current_user_can( 'upload_files' );
	}

	/**
	 * Declares the routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		$id     = '(?P<id>[0-9a-fA-F-]{36})';
		$routes = array(
			'/assets'                         => array( WP_REST_Server::READABLE, 'list_assets' ),
			'/assets/count'                   => array( WP_REST_Server::READABLE, 'count_assets' ),
			'/assets/' . $id . '/embed'       => array( WP_REST_Server::CREATABLE, 'asset_embed' ),
			'/collections'                    => array( WP_REST_Server::READABLE, 'list_collections' ),
			'/collections/count'              => array( WP_REST_Server::READABLE, 'count_collections' ),
			'/collections/' . $id . '/embed'  => array( WP_REST_Server::CREATABLE, 'collection_embed' ),
			'/workspaces'                     => array( WP_REST_Server::READABLE, 'list_workspaces' ),
			'/workspaces/' . $id . '/folders' => array( WP_REST_Server::READABLE, 'list_folders' ),
			// Non-sensitive settings exposed to the editor (never the key).
			'/settings'                       => array( WP_REST_Server::READABLE, 'get_settings' ),
			// Opens an upload; the browser sends the bytes itself.
			'/uploads'                        => array( WP_REST_Server::CREATABLE, 'create_upload', 'can_upload' ),
			// Gives up an upload whose transfer failed.
			'/uploads/' . $id                 => array( WP_REST_Server::DELETABLE, 'cancel_upload', 'can_upload' ),
		);
		foreach ( $routes as $route => $spec ) {
			register_rest_route(
				VIDEAS_REST_NAMESPACE,
				$route,
				array(
					'methods'             => $spec[0],
					'permission_callback' => array( $this, $spec[2] ?? 'can_use' ),
					'callback'            => array( $this, $spec[1] ),
				)
			);
		}
	}

	/**
	 * Picks the named parameters off the request, dropping empty ones.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param array           $names   Parameters to forward.
	 * @return array
	 */
	private static function pick( WP_REST_Request $request, array $names ) {
		$query = array();
		foreach ( $names as $name ) {
			$value = $request->get_param( $name );
			if ( null !== $value && '' !== $value ) {
				$query[ $name ] = is_array( $value ) ? array_map( 'sanitize_text_field', $value ) : sanitize_text_field( (string) $value );
			}
		}
		return $query;
	}

	/**
	 * GET /settings: the player's host + connection state (no secret).
	 *
	 * @return WP_REST_Response
	 */
	public function get_settings() {
		$settings = Videas_Settings::get();
		return new WP_REST_Response(
			array(
				'player_url'  => Videas_Settings::player_url(),
				'connected'   => $this->settings->is_connected(),
				// What the key holds (null: unknown), so the editor offers
				// only the actions it allows.
				'permissions' => Videas_Settings::permissions(),
				// The site's defaults, applied by the editor to a block that is
				// still blank: without them the admin page's « default »
				// settings would have no effect.
				'defaults'    => array(
					'mode'     => $settings['default_mode'],
					'ratio'    => $settings['default_ratio'],
					'autoplay' => (bool) $settings['autoplay'],
				),
			),
			200
		);
	}

	/**
	 * GET /assets: one page of the library (`{data, next}`), filters forwarded.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function list_assets( WP_REST_Request $request ) {
		return $this->relay( '/assets', self::pick( $request, array_merge( self::PAGING, self::ASSET_FILTERS ) ) );
	}

	/**
	 * GET /assets/count: `{count}` for the same filters.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function count_assets( WP_REST_Request $request ) {
		return $this->relay( '/assets/count', self::pick( $request, self::ASSET_FILTERS ) );
	}

	/**
	 * GET /collections: one page of the collections.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function list_collections( WP_REST_Request $request ) {
		return $this->relay( '/collections', self::pick( $request, self::PAGING ) );
	}

	/**
	 * GET /collections/count.
	 *
	 * @return WP_REST_Response
	 */
	public function count_collections() {
		return $this->relay( '/collections/count' );
	}

	/**
	 * POST /assets/{id}/embed: the asset's default embed, created on first ask.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function asset_embed( WP_REST_Request $request ) {
		return $this->embed( '/assets/' . rawurlencode( (string) $request->get_param( 'id' ) ) . '/embed' );
	}

	/**
	 * POST /collections/{id}/embed: the collection's default embed.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function collection_embed( WP_REST_Request $request ) {
		return $this->embed( '/collections/' . rawurlencode( (string) $request->get_param( 'id' ) ) . '/embed' );
	}

	/**
	 * Asks for an embed and adopts the player's host from its `script_url`:
	 * it is the host `/embed.js` must be loaded from.
	 *
	 * @param string $path Path relative to /v1.
	 * @return WP_REST_Response
	 */
	private function embed( $path ) {
		$result = $this->client->request( 'POST', $path );
		if ( ( 200 === $result['code'] || 201 === $result['code'] ) && ! empty( $result['data']['script_url'] ) ) {
			$this->settings->adopt_player_from( (string) $result['data']['script_url'] );
		}
		return $this->respond( $result, Videas_Settings::PERMISSION_EMBED );
	}

	/**
	 * GET /workspaces: every workspace, as one array.
	 *
	 * @return WP_REST_Response
	 */
	public function list_workspaces() {
		return $this->respond( $this->client->request_all( '/workspaces' ), Videas_Settings::PERMISSION_READ );
	}

	/**
	 * GET /workspaces/{id}/folders: every folder of the workspace, flat — each
	 * names its `parent_id`, and the editor builds the tree.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function list_folders( WP_REST_Request $request ) {
		return $this->respond( $this->client->request_all( '/workspaces/' . rawurlencode( (string) $request->get_param( 'id' ) ) . '/folders' ), Videas_Settings::PERMISSION_READ );
	}

	/**
	 * POST /uploads: opens an upload into a workspace and answers what the
	 * browser needs to send the file itself — the address, the token scoped to
	 * this one upload, and the largest single PUT.
	 *
	 * @param WP_REST_Request $request Request (JSON: workspace_id, filename, size_bytes, content_type).
	 * @return WP_REST_Response
	 */
	public function create_upload( WP_REST_Request $request ) {
		$workspace = sanitize_text_field( (string) $request->get_param( 'workspace_id' ) );
		$size      = (int) $request->get_param( 'size_bytes' );
		if ( '' === $workspace ) {
			return self::error( 'missing_workspace', __( 'Missing workspace.', 'videas' ), 400 );
		}
		if ( $size <= 0 ) {
			return self::error( 'empty_file', __( 'The file is empty.', 'videas' ), 400 );
		}

		$body = array(
			'workspace_id' => $workspace,
			'filename'     => sanitize_file_name( (string) $request->get_param( 'filename' ) ),
			'size_bytes'   => $size,
		);
		$type = sanitize_text_field( (string) $request->get_param( 'content_type' ) );
		if ( '' !== $type ) {
			$body['content_type'] = $type;
		}

		$result = $this->client->request( 'POST', '/uploads', array(), $body );
		if ( 201 !== $result['code'] || ! is_array( $result['data'] ) ) {
			return $this->respond( $result, Videas_Settings::PERMISSION_UPLOAD );
		}
		$upload = $result['data'];
		return new WP_REST_Response(
			array(
				'id'            => $upload['id'] ?? '',
				'asset_id'      => $upload['asset_id'] ?? '',
				'upload_url'    => $upload['upload_url'] ?? '',
				'upload_token'  => $upload['upload_token'] ?? '',
				'max_put_bytes' => $upload['max_put_bytes'] ?? 0,
			),
			201
		);
	}

	/**
	 * DELETE /uploads/{id}: gives up an upload, whose asset ends `error` —
	 * what the editor asks when the browser could not send the file. A `204`
	 * also answers an upload that had already ended; a completed one is a
	 * `409`, its file being the asset's.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function cancel_upload( WP_REST_Request $request ) {
		$result = $this->client->request( 'DELETE', '/uploads/' . rawurlencode( (string) $request->get_param( 'id' ) ) );
		return $this->respond( $result, Videas_Settings::PERMISSION_UPLOAD );
	}

	/**
	 * Relays a read of the library to the public API and answers its response.
	 *
	 * @param string $path  Path relative to /v1.
	 * @param array  $query Parameters.
	 * @return WP_REST_Response
	 */
	private function relay( $path, $query = array() ) {
		return $this->respond( $this->client->request( 'GET', $path, $query ), Videas_Settings::PERMISSION_READ );
	}

	/**
	 * Turns a client result into a REST response. `/v1` errors already carry
	 * `{code, message}`, which apiFetch surfaces as the error's message.
	 *
	 * Each `/v1` route the proxy calls requires one permission, and its `403`
	 * says the key does not carry it: that refusal is answered with the
	 * sentence telling an administrator how to grant it, rather than Videas'
	 * own words — the editor may have offered the action on a stored scope
	 * that no longer says what the key holds.
	 *
	 * @param array  $result     Normalized client result.
	 * @param string $permission The permission the route requires.
	 * @return WP_REST_Response
	 */
	private function respond( array $result, $permission ) {
		if ( 0 === $result['code'] ) {
			return self::error( 'not_connected', $result['error'], 401 );
		}
		if ( 502 === $result['code'] && '' !== $result['error'] ) {
			return self::error( 'unavailable', __( 'The Videas service is unavailable.', 'videas' ), 502 );
		}
		if ( 403 === $result['code'] ) {
			return self::error( 'missing_permission', Videas_Settings::missing_permission_message( $permission ), 403 );
		}
		return new WP_REST_Response( $result['data'], $result['code'] );
	}

	/**
	 * An error in the shape apiFetch reads (`code`, `message`).
	 *
	 * @param string $code    Machine code.
	 * @param string $message Human message.
	 * @param int    $status  HTTP status.
	 * @return WP_REST_Response
	 */
	private static function error( $code, $message, $status ) {
		return new WP_REST_Response(
			array(
				'code'    => $code,
				'message' => $message,
			),
			$status
		);
	}
}
