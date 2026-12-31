<?php
/**
 * ZainCash Payment Gateway v2 HTTP API Client.
 */

defined( 'ABSPATH' ) || exit;

class WC_ZainCash_V2_API {

	/** @var string */
	private $base_url;

	/** @var string */
	private $client_id;

	/** @var string */
	private $client_secret;

	/** @var string */
	private $scope;

	/** @var bool */
	private $debug;

	/** @var WC_Logger|null */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param string $base_url      API base URL (without trailing slash).
	 * @param string $client_id     OAuth2 Client ID.
	 * @param string $client_secret OAuth2 Client Secret.
	 * @param bool   $debug         Whether debug logging is enabled.
	 * @param string $scope         OAuth2 scope string.
	 */
	public function __construct( $base_url, $client_id, $client_secret, $debug = false, $scope = 'payment:read payment:write' ) {
		$this->base_url      = untrailingslashit( trim( (string) $base_url ) );
		$this->client_id     = preg_replace( '/\s+/', '', (string) $client_id );
		$this->client_secret = preg_replace( '/\s+/', '', (string) $client_secret );
		$this->scope         = trim( (string) $scope ) !== '' ? trim( (string) $scope ) : 'payment:read payment:write';
		$this->debug         = (bool) $debug;
		$this->logger        = function_exists( 'wc_get_logger' ) ? wc_get_logger() : null;
	}

	/**
	 * Obtain OAuth2 access token (cached in transient until near expiry).
	 *
	 * @param bool $force_refresh Bypass cached token.
	 * @return string|WP_Error
	 */
	public function get_access_token( $force_refresh = false ) {
		if ( empty( $this->base_url ) || empty( $this->client_id ) || empty( $this->client_secret ) ) {
			return new WP_Error( 'zc_missing_creds', 'ZainCash API Base URL, Client ID, and Client Secret are required.' );
		}

		$cache_key = 'zc_v2_tok_' . md5( $this->base_url . '|' . $this->client_id . '|' . $this->client_secret . '|' . $this->scope );
		if ( ! $force_refresh ) {
			$cached = get_transient( $cache_key );
			if ( is_string( $cached ) && $cached !== '' ) {
				return $cached;
			}
		}

		$url = $this->base_url . '/oauth2/token';
		$res = wp_remote_post(
			$url,
			array(
				'timeout'     => 30,
				'redirection' => 0,
				'user-agent'  => 'ZainCash-WooCommerce-Gateway/' . ( defined( 'ZC_V2_WC_VERSION' ) ? ZC_V2_WC_VERSION : '1.0' ),
				'headers'     => array(
					'Content-Type' => 'application/x-www-form-urlencoded',
					'Accept'       => 'application/json',
				),
				'body'        => http_build_query(
					array(
						'grant_type'    => 'client_credentials',
						'client_id'     => $this->client_id,
						'client_secret' => $this->client_secret,
						'scope'         => $this->scope,
					),
					'',
					'&'
				),
			)
		);

		if ( is_wp_error( $res ) ) {
			$this->log( 'OAuth2 token request error (' . $url . '): ' . $res->get_error_message(), 'error' );
			return $res;
		}

		$code         = (int) wp_remote_retrieve_response_code( $res );
		$raw          = (string) wp_remote_retrieve_body( $res );
		$content_type = (string) wp_remote_retrieve_header( $res, 'content-type' );
		$cf_ray       = (string) wp_remote_retrieve_header( $res, 'cf-ray' );
		$data         = json_decode( $raw, true );

		if ( $code < 200 || $code >= 300 || empty( $data['access_token'] ) ) {
			$msg      = $this->extract_error_message( $data, $raw, $code, $content_type );
			$ray_note = $cf_ray ? ' | CF-Ray: ' . $cf_ray : '';
			$this->log( 'OAuth2 token failed (' . $url . ', HTTP ' . $code . ', CT=' . $content_type . $ray_note . '): ' . $msg . ' | raw=' . substr( $raw, 0, 600 ), 'error' );
			return new WP_Error( 'zc_oauth_failed', 'ZainCash authentication failed (HTTP ' . $code . ' on ' . $url . $ray_note . '): ' . $msg );
		}

		$expires_in = isset( $data['expires_in'] ) ? (int) $data['expires_in'] : 3600;
		$ttl        = max( 60, min( 43200, $expires_in - 120 ) );
		set_transient( $cache_key, $data['access_token'], $ttl );

		$this->log( 'Obtained OAuth2 access token (expires_in=' . $expires_in . 's).' );
		return (string) $data['access_token'];
	}

	/**
	 * Initialize a payment transaction.
	 *
	 * @param array $payload Request body matching ZainCash v2 /transaction/init schema.
	 * @return array|WP_Error
	 */
	public function init_transaction( array $payload ) {
		return $this->authorized_json_request( 'POST', '/api/v2/payment-gateway/transaction/init', $payload );
	}

	/**
	 * Query transaction status via Inquiry API.
	 *
	 * @param string $transaction_id UUID returned by /transaction/init.
	 * @return array|WP_Error
	 */
	public function inquire_transaction( $transaction_id ) {
		$transaction_id = rawurlencode( trim( (string) $transaction_id ) );
		if ( '' === $transaction_id ) {
			return new WP_Error( 'zc_missing_tx_id', 'Transaction ID is required for inquiry.' );
		}
		return $this->authorized_json_request( 'GET', '/api/v2/payment-gateway/transaction/inquiry/' . $transaction_id );
	}

	/**
	 * Perform an authorized JSON request with automatic 401 token refresh retry.
	 *
	 * @param string     $method   HTTP method ('GET' or 'POST').
	 * @param string     $endpoint Relative API path.
	 * @param array|null $body     Optional request body for POST.
	 * @param bool       $retried  Internal retry flag.
	 * @return array|WP_Error
	 */
	private function authorized_json_request( $method, $endpoint, $body = null, $retried = false ) {
		$token = $this->get_access_token( $retried );
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$url  = $this->base_url . $endpoint;
		$args = array(
			'method'      => $method,
			'timeout'     => 30,
			'redirection' => 0,
			'user-agent'  => 'ZainCash-WooCommerce-Gateway/' . ( defined( 'ZC_V2_WC_VERSION' ) ? ZC_V2_WC_VERSION : '1.0' ),
			'headers'     => array(
				'Authorization' => 'Bearer ' . $token,
				'Accept'        => 'application/json',
			),
		);

		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}

		$this->log( $method . ' ' . $endpoint . ( null !== $body ? ' | payload=' . wp_json_encode( $body ) : '' ) );

		$res = wp_remote_request( $url, $args );
		if ( is_wp_error( $res ) ) {
			$this->log( 'HTTP request error (' . $endpoint . '): ' . $res->get_error_message(), 'error' );
			return $res;
		}

		$code         = (int) wp_remote_retrieve_response_code( $res );
		$raw          = (string) wp_remote_retrieve_body( $res );
		$content_type = (string) wp_remote_retrieve_header( $res, 'content-type' );
		$cf_ray       = (string) wp_remote_retrieve_header( $res, 'cf-ray' );
		$data         = json_decode( $raw, true );

		if ( 401 === $code && ! $retried ) {
			$this->log( 'Received 401 on ' . $endpoint . '; refreshing token and retrying once.' );
			return $this->authorized_json_request( $method, $endpoint, $body, true );
		}

		if ( $code < 200 || $code >= 300 || ! is_array( $data ) ) {
			$msg      = $this->extract_error_message( $data, $raw, $code, $content_type );
			$ray_note = $cf_ray ? ' | CF-Ray: ' . $cf_ray : '';
			$this->log( 'API error on ' . $endpoint . ' (HTTP ' . $code . ', CT=' . $content_type . $ray_note . '): ' . $msg . ' | raw=' . substr( $raw, 0, 600 ), 'error' );
			return new WP_Error( 'zc_api_error', 'ZainCash API error (' . $code . $ray_note . '): ' . $msg, array( 'status' => $code, 'body' => $data ) );
		}

		$this->log( 'Response ' . $endpoint . ' (' . $code . '): ' . $raw );
		return $data;
	}

	/**
	 * Extract readable error message from API response.
	 *
	 * @param mixed  $data         Decoded JSON.
	 * @param string $raw          Raw body.
	 * @param int    $code         HTTP status code.
	 * @param string $content_type Response Content-Type header.
	 * @return string
	 */
	private function extract_error_message( $data, $raw, $code, $content_type = '' ) {
		if ( is_array( $data ) ) {
			foreach ( array( 'message', 'error_description', 'errorMessage', 'error', 'title', 'detail' ) as $key ) {
				if ( ! empty( $data[ $key ] ) && is_string( $data[ $key ] ) ) {
					return $data[ $key ];
				}
			}
			if ( ! empty( $data['errors'] ) && is_array( $data['errors'] ) ) {
				return wp_json_encode( $data['errors'] );
			}
			if ( ! empty( $data ) ) {
				return substr( wp_json_encode( $data ), 0, 300 );
			}
		}
		if ( is_string( $raw ) && '' !== trim( $raw ) ) {
			if ( preg_match( '/<title[^>]*>(.*?)<\/title>/is', $raw, $m ) ) {
				$title = trim( wp_strip_all_tags( $m[1] ) );
				if ( '' !== $title ) {
					return $title . ( $content_type ? ' [' . $content_type . ']' : '' );
				}
			}
			$cleaned = preg_replace( '/<(script|style)\b[^>]*>.*?<\/\1>/is', ' ', substr( $raw, 0, 2000 ) );
			$text    = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $cleaned ) ) );
			if ( '' !== $text ) {
				return substr( $text, 0, 300 );
			}
			return 'Non-JSON response (' . strlen( $raw ) . ' bytes' . ( $content_type ? ', ' . $content_type : '' ) . ')';
		}
		return 'Empty response body (HTTP ' . $code . ')';
	}

	/**
	 * Write sanitized log entry to WooCommerce logger.
	 *
	 * @param string $message Log text.
	 * @param string $level   Log level.
	 */
	private function log( $message, $level = 'info' ) {
		if ( ! $this->logger ) {
			return;
		}
		if ( ! $this->debug && 'error' !== $level ) {
			return;
		}
		$this->logger->log( $level, $message, array( 'source' => 'zaincash-v2' ) );
	}
}
