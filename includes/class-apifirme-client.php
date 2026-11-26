<?php
/**
 * The requests to apifirme.dev.
 *
 * @package Apifirme_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Asks apifirme about a company, from the server: the API key never reaches
 * the browser.
 */
final class Apifirme_Client {

	public const OPTION_KEY   = 'apifirme_wc_api_key';
	public const OPTION_QUOTA = 'apifirme_wc_quota_remaining';

	/**
	 * How long an answer about a company is kept, in seconds.
	 */
	private const KEPT = DAY_IN_SECONDS;

	/**
	 * Looks a company up by its CUI.
	 *
	 * @param int $cui A CUI that passed {@see Apifirme_Cui::parse()}.
	 * @return array{status:string,billing?:array,retry_after?:int} `status` is
	 *     `found`, `not_found`, `pending` (apifirme is still fetching it: ask
	 *     again after `retry_after` seconds), `busy` (the plan's requests are
	 *     used up or the service cannot answer now: the customer types the
	 *     details) or `not_configured`.
	 */
	public static function lookup( int $cui ): array {
		$key = self::api_key();

		if ( '' === $key ) {
			return array( 'status' => 'not_configured' );
		}

		$cached = get_transient( self::cache_key( $cui ) );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$response = wp_remote_get(
			self::base() . '/rest/v1/companies/' . $cui,
			array(
				'timeout'     => 8,
				'redirection' => 0,
				'headers'     => array(
					'Authorization'     => 'Bearer ' . $key,
					'Accept'            => 'application/json',
					// So that apifirme can tell which integration asks.
					'x-apifirme-client' => 'woocommerce-' . APIFIRME_WC_VERSION,
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array( 'status' => 'busy' );
		}

		$code      = (int) wp_remote_retrieve_response_code( $response );
		$remaining = wp_remote_retrieve_header( $response, 'x-quota-remaining' );

		if ( '' !== $remaining && is_numeric( $remaining ) ) {
			update_option( self::OPTION_QUOTA, array( 'left' => (int) $remaining, 'at' => time() ), false );
		}

		if ( 200 === $code ) {
			$company = json_decode( wp_remote_retrieve_body( $response ), true );

			if ( ! is_array( $company ) || empty( $company['cui'] ) ) {
				return array( 'status' => 'busy' );
			}

			$result = array( 'status' => 'found', 'billing' => Apifirme_Company::billing( $company ) );
			set_transient( self::cache_key( $cui ), $result, self::KEPT );

			return $result;
		}

		if ( 202 === $code ) {
			$after = (int) wp_remote_retrieve_header( $response, 'retry-after' );

			return array( 'status' => 'pending', 'retry_after' => max( 1, min( $after, 10 ) ) );
		}

		if ( 404 === $code ) {
			$result = array( 'status' => 'not_found' );
			// Kept for an hour only: a company registered today is known tomorrow.
			set_transient( self::cache_key( $cui ), $result, HOUR_IN_SECONDS );

			return $result;
		}

		// 401, 403, 429, 5xx: nothing the customer can do about it.
		return array( 'status' => 'busy' );
	}

	/**
	 * The API key from the settings, or from the constant APIFIRME_API_KEY in
	 * wp-config.php, which wins.
	 */
	public static function api_key(): string {
		if ( defined( 'APIFIRME_API_KEY' ) && is_string( APIFIRME_API_KEY ) ) {
			return trim( APIFIRME_API_KEY );
		}

		return trim( (string) get_option( self::OPTION_KEY, '' ) );
	}

	/**
	 * The API's address.
	 */
	private static function base(): string {
		return untrailingslashit( (string) apply_filters( 'apifirme_wc_api_base', 'https://api.apifirme.dev' ) );
	}

	/**
	 * Under which name a company's answer is kept.
	 *
	 * @param int $cui The company's CUI.
	 */
	private static function cache_key( int $cui ): string {
		return 'apifirme_wc_c_' . $cui;
	}
}
