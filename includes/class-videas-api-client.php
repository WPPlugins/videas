<?php
/**
 * HTTP client for the Videas public API (`/v1`).
 *
 * Always called server-side: it is the only place that attaches the access key
 * (never exposed to the browser). Used by the REST proxy, the connection test
 * and the settings' connect handshake.
 *
 * It never handles a file's bytes: an upload is opened here, and the browser
 * sends the file straight to the address Videas answers (see the REST proxy).
 *
 * @package Videas
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Small wrapper around `https://api.videas.com/v1`.
 */
class Videas_Api_Client {

	/**
	 * Settings.
	 *
	 * @var Videas_Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Videas_Settings $settings Plugin settings.
	 */
	public function __construct( Videas_Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Absolute base of the public API, with no trailing slash.
	 *
	 * @return string
	 */
	public function api_base() {
		return Videas_Settings::api_url() . '/v1';
	}

	/**
	 * Whether to verify the TLS certificate.
	 *
	 * In local development, the platform is served on a `.test` / `.localhost`
	 * domain (mkcert TLS, unknown to the container's CA store), so verification
	 * is turned off — ONLY for those local domains. In production (real domain,
	 * public certificate), verification stays on.
	 * Filterable through `videas_api_sslverify`.
	 *
	 * @param string $url Target URL.
	 * @return bool
	 */
	private static function should_verify_ssl( $url ) {
		$host     = (string) wp_parse_url( $url, PHP_URL_HOST );
		$is_local = (bool) preg_match( '/\.(test|local|localhost)$/i', $host ) || 'localhost' === $host;
		return (bool) apply_filters( 'videas_api_sslverify', ! $is_local, $url );
	}

	/**
	 * Builds the query string. `add_query_arg()` does not encode values, so
	 * each one is encoded here; a list becomes the comma-separated value `/v1`
	 * expects for a multi-valued parameter.
	 *
	 * @param string $url   Base URL.
	 * @param array  $query Parameters; null and empty values are dropped.
	 * @return string
	 */
	private static function with_query( $url, $query ) {
		$encoded = array();
		foreach ( $query as $name => $value ) {
			if ( is_array( $value ) ) {
				$value = implode( ',', $value );
			}
			if ( null === $value || '' === $value ) {
				continue;
			}
			$encoded[ $name ] = rawurlencode( (string) $value );
		}
		return empty( $encoded ) ? $url : add_query_arg( $encoded, $url );
	}

	/**
	 * Sends a request to the public API with the stored key.
	 *
	 * @param string     $method  HTTP method (GET, POST, PATCH, DELETE).
	 * @param string     $path    Path relative to /v1 (e.g. '/assets').
	 * @param array      $query   Query parameters.
	 * @param array|null $body    Optional JSON body.
	 * @param int        $timeout Seconds to wait for the answer.
	 * @return array{code:int,data:mixed,error:string} Normalized result.
	 */
	public function request( $method, $path, $query = array(), $body = null, $timeout = 15 ) {
		$key = $this->settings->get_api_key();
		if ( '' === $key ) {
			return array(
				'code'  => 0,
				'data'  => null,
				'error' => __( 'Not connected to Videas. Connect your account in the settings.', 'videas' ),
			);
		}

		$url  = self::with_query( $this->api_base() . '/' . ltrim( $path, '/' ), $query );
		$args = array(
			'method'    => $method,
			'timeout'   => $timeout,
			'sslverify' => self::should_verify_ssl( $url ),
			'headers'   => array(
				'Authorization' => 'Bearer ' . $key,
				'Accept'        => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}

		return self::normalize( wp_remote_request( $url, $args ) );
	}

	/**
	 * Reads every page of a list, following `next`, up to `$max_pages`.
	 *
	 * @param string $path      Path relative to /v1.
	 * @param int    $max_pages Safety cap on the number of pages read.
	 * @return array{code:int,data:mixed,error:string} `data` is the items of all pages.
	 */
	public function request_all( $path, $max_pages = 20 ) {
		$items = array();
		$after = null;
		for ( $page = 0; $page < $max_pages; $page++ ) {
			$result = $this->request(
				'GET',
				$path,
				array(
					'limit' => 100,
					'after' => $after,
				)
			);
			if ( 200 !== $result['code'] ) {
				return $result;
			}
			$data  = is_array( $result['data'] ) ? $result['data'] : array();
			$items = array_merge( $items, isset( $data['data'] ) && is_array( $data['data'] ) ? $data['data'] : array() );
			$after = isset( $data['next'] ) ? $data['next'] : null;
			if ( empty( $after ) ) {
				break;
			}
		}
		return array(
			'code'  => 200,
			'data'  => $items,
			'error' => '',
		);
	}

	/**
	 * How long the exchange may keep retrying, in seconds. The callback that
	 * carries the code waits on the answer, then on the connection's test (up
	 * to fifteen seconds more): the whole stays under the thirty seconds some
	 * hosts' gateways and PHP workers give a request, and the backoff's 1, 2
	 * and 4 seconds still fit. It also leaves the code's sixty seconds room
	 * for the redirect that brought it.
	 */
	const EXCHANGE_BUDGET = 12;

	/**
	 * The longest one exchange attempt waits for its answer, in seconds.
	 */
	const EXCHANGE_TIMEOUT = 10;

	/**
	 * The waits between the exchange's attempts, in seconds, when Videas
	 * gives no `Retry-After`; one attempt more than there are waits.
	 */
	const EXCHANGE_WAITS = array( 1, 2, 4 );

	/**
	 * Exchanges the one-time code an approval brought back for the
	 * organization's key: `POST /v1/connect/exchange`, which takes no
	 * credential but the PKCE verifier the handshake was opened with.
	 *
	 * An answer that reads the code ends it — the `200`, a `400` refusing the
	 * code, the verifier or the permissions it was approved for, and the
	 * `404`. An answer given before the code is read leaves it collectable
	 * within its sixty seconds — a `429` — and so does a `5xx`, or no answer,
	 * unless the key was minted and only its answer was lost, which the next
	 * attempt meets as a `400`. So a `429`, a `5xx` and a failed transport are
	 * sent again with the same code, after `Retry-After` when the answer
	 * carries one, within `EXCHANGE_BUDGET` seconds; anything else is the
	 * answer.
	 *
	 * @param string $code     The `code` the approval appended to the settings page.
	 * @param string $verifier The verifier whose S256 challenge opened the handshake.
	 * @return array{code:int,data:mixed,error:string} The last answer. On a 200, `data`
	 *                                                  holds `api_key`, `prefix`, `permissions`,
	 *                                                  `organization_id` and `organization_name`.
	 */
	public function exchange( $code, $verifier ) {
		$deadline = microtime( true ) + self::EXCHANGE_BUDGET;
		$waits    = self::EXCHANGE_WAITS;
		while ( true ) {
			$result = $this->exchange_once( $code, $verifier, min( self::EXCHANGE_TIMEOUT, max( 1, $deadline - microtime( true ) ) ) );
			if ( ! self::exchange_may_retry( $result ) || empty( $waits ) ) {
				return $result;
			}
			$backoff = array_shift( $waits );
			$wait    = $result['retry_after'] ?? $backoff;
			// Past the budget, the answer stands: a long `Retry-After` is a
			// rate limit to wait out, not to sleep through here.
			if ( microtime( true ) + $wait + 1 > $deadline ) {
				return $result;
			}
			sleep( $wait );
		}
	}

	/**
	 * Whether an exchange's answer leaves the code collectable, so that the
	 * same code is sent again: a `429`, a `5xx`, or no answer at all.
	 *
	 * @param array $result Normalized client result.
	 * @return bool
	 */
	public static function exchange_may_retry( array $result ) {
		return '' !== $result['error'] || 429 === $result['code'] || $result['code'] >= 500;
	}

	/**
	 * One attempt at the exchange.
	 *
	 * @param string $code     The one-time code.
	 * @param string $verifier The PKCE verifier.
	 * @param float  $timeout  Seconds to wait for the answer.
	 * @return array{code:int,data:mixed,error:string,retry_after:int|null}
	 */
	private function exchange_once( $code, $verifier, $timeout ) {
		$url      = $this->api_base() . '/connect/exchange';
		$response = wp_remote_post(
			$url,
			array(
				'timeout'   => $timeout,
				'sslverify' => self::should_verify_ssl( $url ),
				'headers'   => array(
					'Accept'       => 'application/json',
					'Content-Type' => 'application/json',
				),
				'body'      => wp_json_encode(
					array(
						'code'          => $code,
						'code_verifier' => $verifier,
					)
				),
			)
		);
		return array_merge( self::normalize( $response ), array( 'retry_after' => self::retry_after( $response ) ) );
	}

	/**
	 * The seconds an answer's `Retry-After` asks to wait — a number of
	 * seconds or an HTTP date —, or null when it carries none.
	 *
	 * @param array|WP_Error $response HTTP answer.
	 * @return int|null
	 */
	private static function retry_after( $response ) {
		if ( is_wp_error( $response ) ) {
			return null;
		}
		$header = trim( (string) wp_remote_retrieve_header( $response, 'retry-after' ) );
		if ( '' === $header ) {
			return null;
		}
		if ( ctype_digit( $header ) ) {
			return (int) $header;
		}
		$at = strtotime( $header );
		return false === $at ? null : max( 0, $at - time() );
	}

	/**
	 * Revokes the stored key with the key itself as the only credential:
	 * `DELETE /v1/api-keys/current`, which answers 204 and refuses the key
	 * from its next request.
	 *
	 * @return array{code:int,data:mixed,error:string}
	 */
	public function revoke() {
		return $this->request( 'DELETE', '/api-keys/current' );
	}

	/**
	 * Turns a `wp_remote_*` answer into the normalized result.
	 *
	 * @param array|WP_Error $response HTTP answer.
	 * @return array{code:int,data:mixed,error:string}
	 */
	private static function normalize( $response ) {
		if ( is_wp_error( $response ) ) {
			return array(
				'code'  => 502,
				'data'  => null,
				'error' => $response->get_error_message(),
			);
		}
		return array(
			'code'  => (int) wp_remote_retrieve_response_code( $response ),
			'data'  => json_decode( wp_remote_retrieve_body( $response ), true ),
			'error' => '',
		);
	}
}
