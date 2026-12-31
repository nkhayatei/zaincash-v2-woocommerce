<?php
/**
 * Minimal pure-PHP HS256 JWT verifier for ZainCash Payment Gateway v2.
 */

defined( 'ABSPATH' ) || exit;

class WC_ZainCash_V2_JWT {

	/**
	 * Decode and verify an HS256 JWT token.
	 *
	 * @param string $jwt    Raw JWT string.
	 * @param string $secret Signing secret / API Key.
	 * @return array|WP_Error Decoded payload array or WP_Error on failure.
	 */
	public static function decode_and_verify( $jwt, $secret ) {
		if ( ! is_string( $jwt ) || trim( $jwt ) === '' ) {
			return new WP_Error( 'zc_jwt_empty', 'Empty JWT token received.' );
		}
		if ( ! is_string( $secret ) || $secret === '' ) {
			return new WP_Error( 'zc_jwt_no_secret', 'Missing secret key for JWT verification.' );
		}

		$parts = explode( '.', trim( $jwt ) );
		if ( count( $parts ) !== 3 ) {
			return new WP_Error( 'zc_jwt_format', 'Malformed JWT token structure.' );
		}

		list( $header_b64, $payload_b64, $sig_b64 ) = $parts;

		$header_json  = self::base64url_decode( $header_b64 );
		$payload_json = self::base64url_decode( $payload_b64 );
		$signature    = self::base64url_decode( $sig_b64 );

		if ( false === $header_json || false === $payload_json || false === $signature ) {
			return new WP_Error( 'zc_jwt_encoding', 'Invalid Base64Url encoding in JWT.' );
		}

		$header  = json_decode( $header_json, true );
		$payload = json_decode( $payload_json, true );

		if ( ! is_array( $header ) || ! is_array( $payload ) ) {
			return new WP_Error( 'zc_jwt_json', 'Invalid JSON in JWT header or payload.' );
		}

		if ( empty( $header['alg'] ) || 'HS256' !== strtoupper( (string) $header['alg'] ) ) {
			return new WP_Error( 'zc_jwt_alg', 'Unsupported JWT algorithm; expected HS256.' );
		}

		$expected_sig = hash_hmac( 'sha256', $header_b64 . '.' . $payload_b64, $secret, true );
		if ( ! hash_equals( $expected_sig, $signature ) ) {
			return new WP_Error( 'zc_jwt_sig', 'JWT signature verification failed.' );
		}

		$now = time();
		if ( isset( $payload['exp'] ) && is_numeric( $payload['exp'] ) && ( (int) $payload['exp'] + 60 ) < $now ) {
			return new WP_Error( 'zc_jwt_expired', 'JWT token has expired.' );
		}

		return $payload;
	}

	/**
	 * Decode Base64Url string.
	 *
	 * @param string $input Base64Url string.
	 * @return string|false
	 */
	private static function base64url_decode( $input ) {
		$remainder = strlen( $input ) % 4;
		if ( $remainder ) {
			$input .= str_repeat( '=', 4 - $remainder );
		}
		return base64_decode( strtr( $input, '-_', '+/' ), true );
	}
}
