<?php
/**
 * Site verifier: tells whether the site still answers after a file was changed.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Loopback health check used before and after every file write.
 *
 * It requests two URLs of the site itself (the home page and `wp-login.php`, the
 * second one is not affected by coming-soon or login-wall plugins). The site is
 * "alive" when both answer with a status below 500 and a non-empty body, so a 401,
 * a 403 or redirects that end below 500 still count as a pass. A transport error,
 * a timeout, an empty body or a 5xx (a 503 maintenance page included) is a failure.
 *
 * Nothing sensitive is sent: no cookies, no credentials, only a `Cache-Control`
 * header. The method never throws, so the save service can rely on its result.
 *
 * Known blind spots (accepted): it cannot detect a lock-out of wp-admin, a change
 * that only matters on later requests, or a `.user.ini` value PHP has not reloaded.
 */
class Debug_This_Site_Verifier {

	/**
	 * Timeout in seconds for each of the two requests.
	 *
	 * @var int
	 */
	const TIMEOUT = 15;

	/**
	 * Longest piece of a transport error message kept in the detail text.
	 *
	 * @var int
	 */
	const MAX_ERROR_LENGTH = 200;

	/**
	 * Runs the check against the home URL and `wp-login.php`.
	 *
	 * @return array{ok:bool, detail:string} `ok` is true only when both URLs pass;
	 *                                       `detail` names the failing URL and the reason.
	 */
	public static function check(): array {
		try {
			// The two URLs of the site itself; the first failure ends the check.
			$urls = [
				home_url( '/' ),
				site_url( 'wp-login.php' ),
			];

			foreach ( $urls as $url ) {
				$result = self::probe( (string) $url );

				if ( ! $result['ok'] ) {
					return $result;
				}
			}

			return [
				'ok'     => true,
				'detail' => __( 'The home page and wp-login.php both answered.', 'debug-this' ),
			];
		} catch ( \Throwable $e ) {
			// Fail closed: an unexpected error must never look like a healthy site, nor bubble up.
			return [
				'ok'     => false,
				'detail' => __( 'The site check could not be completed.', 'debug-this' ),
			];
		}
	}

	/**
	 * Requests one URL and judges the answer, retrying once on a certificate error.
	 *
	 * @param string $url Absolute URL of the site itself.
	 * @return array{ok:bool, detail:string}
	 */
	private static function probe( string $url ): array {
		$response = self::request( $url, true );

		// A certificate problem is common on local or self-signed sites. Retry once, without
		// certificate checking, but only for the site's own host and only when the filter allows it.
		if ( is_wp_error( $response ) && self::is_ssl_error( $response->get_error_message() ) && self::may_retry_without_ssl( $url ) ) {
			$response = self::request( $url, false );
		}

		// Transport error or timeout.
		if ( is_wp_error( $response ) ) {
			return self::fail(
				$url,
				sprintf(
					/* translators: %s: transport error message. */
					__( 'request failed (%s)', 'debug-this' ),
					substr( (string) $response->get_error_message(), 0, self::MAX_ERROR_LENGTH )
				)
			);
		}

		// Anything below 500 is alive. A missing or invalid code (0) is not a real answer.
		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( $code < 100 || $code >= 500 ) {
			return self::fail(
				$url,
				sprintf(
					/* translators: %d: HTTP status code. */
					__( 'HTTP status %d', 'debug-this' ),
					$code
				)
			);
		}

		// A blank page usually means a fatal error with errors hidden, so an empty body fails.
		if ( '' === trim( (string) wp_remote_retrieve_body( $response ) ) ) {
			return self::fail( $url, __( 'empty response body', 'debug-this' ) );
		}

		return [
			'ok'     => true,
			'detail' => '',
		];
	}

	/**
	 * Sends the loopback request: no cookies, no credentials, default redirect limit.
	 *
	 * @param string $url         URL to request.
	 * @param bool   $verify_cert Whether the TLS certificate is verified.
	 * @return array|\WP_Error Response array or error object.
	 */
	private static function request( string $url, bool $verify_cert ) {
		return wp_remote_get(
			$url,
			[
				'timeout'   => self::TIMEOUT,
				'sslverify' => $verify_cert,
				'headers'   => [
					// Avoid a cached page hiding a freshly introduced error.
					'Cache-Control' => 'no-cache',
				],
			]
		);
	}

	/**
	 * Tells whether an error message points to a certificate/SSL problem.
	 *
	 * @param string $message Transport error message.
	 * @return bool
	 */
	private static function is_ssl_error( string $message ): bool {
		return false !== stripos( $message, 'SSL' ) || false !== stripos( $message, 'certificate' );
	}

	/**
	 * Decides whether the unverified retry is allowed for this URL.
	 *
	 * Requires the URL to belong to the site's own host (so a filtered or foreign host
	 * is never requested without certificate checking) and the filter to allow it.
	 *
	 * @param string $url URL that failed with a certificate error.
	 * @return bool
	 */
	private static function may_retry_without_ssl( string $url ): bool {
		// Own hosts: the home and the site URL (they differ on some installs).
		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Only the host is needed.
		$host = parse_url( $url, PHP_URL_HOST );
		$own  = [];

		foreach ( [ home_url( '/' ), site_url( '/' ) ] as $own_url ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Only the host is needed.
			$own_host = parse_url( (string) $own_url, PHP_URL_HOST );

			if ( is_string( $own_host ) && '' !== $own_host ) {
				$own[] = strtolower( $own_host );
			}
		}

		if ( ! is_string( $host ) || ! in_array( strtolower( $host ), $own, true ) ) {
			return false;
		}

		/**
		 * Filters whether a certificate error may be retried once without certificate checking.
		 *
		 * @param bool   $allow Default true.
		 * @param string $url   The URL being checked.
		 */
		return (bool) apply_filters( 'debug_this_verify_ssl_retry', true, $url );
	}

	/**
	 * Builds a failure result naming the URL and the reason.
	 *
	 * @param string $url    URL that failed.
	 * @param string $reason Short reason.
	 * @return array{ok:bool, detail:string}
	 */
	private static function fail( string $url, string $reason ): array {
		return [
			'ok'     => false,
			'detail' => sprintf(
				/* translators: 1: URL, 2: reason. */
				__( '%1$s: %2$s', 'debug-this' ),
				$url,
				$reason
			),
		];
	}
}
