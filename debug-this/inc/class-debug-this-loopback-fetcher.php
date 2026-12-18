<?php
/**
 * Sends the loopback request that fetches the page being debugged, with the admin's login cookies.
 *
 * Loaded from inc/bootstrap.php; used by the front-end controller.
 *
 * @package Debug_This
 */

defined( 'ABSPATH' ) || die();

/**
 * Fetches one URL of this site and follows redirects only while they stay on the same host.
 *
 * The request carries the login cookies, so a redirect to another host (an open redirect on the site, a
 * misconfigured canonical URL) must never receive them. WP_Http would follow such a redirect with the same
 * headers, so redirects are followed here, one by one, and each target host is compared with the first one.
 */
final class Debug_This_Loopback_Fetcher {

	/**
	 * Most redirects followed (canonical slash, http to https and the like).
	 *
	 * @var int
	 */
	const MAX_REDIRECTS = 3;

	/**
	 * Requests a URL of this site.
	 *
	 * @param string $url    Absolute URL to fetch.
	 * @param string $cookie Value of the Cookie header (login cookies of the current admin).
	 *
	 * @return array|WP_Error Response array, or an error when a redirect leaves the host or loops.
	 */
	public static function get( string $url, string $cookie ) {
		$host = self::host_of( $url );
		$http = new WP_Http();

		for ( $hop = 0; $hop <= self::MAX_REDIRECTS; $hop++ ) {
			// Redirects are off in WP_Http: this loop decides where the cookies may go.
			$response = $http->request(
				$url,
				[
					'method'      => 'GET',
					'headers'     => [ 'Cookie' => $cookie ],
					'redirection' => 0,
				]
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$code = (int) wp_remote_retrieve_response_code( $response );

			if ( $code < 300 || $code >= 400 ) {
				return $response;
			}

			$url = self::next_url( $url, (string) wp_remote_retrieve_header( $response, 'location' ) );

			if ( '' === $url || self::host_of( $url ) !== $host ) {
				return new WP_Error( 'debug_this_redirect', __( 'The page redirected away from this site, so it was not followed.', 'debug-this' ) );
			}
		}

		return new WP_Error( 'debug_this_redirect_loop', __( 'The page redirected too many times.', 'debug-this' ) );
	}

	/**
	 * Resolves a Location header against the URL that returned it.
	 *
	 * @param string $current  URL that answered with the redirect.
	 * @param string $location Value of the Location header.
	 *
	 * @return string Absolute URL, or an empty string when the header cannot be used.
	 */
	private static function next_url( string $current, string $location ): string {
		if ( '' === $location ) {
			return '';
		}

		// Absolute URL: only http(s) is accepted; the host is compared by the caller.
		if ( 1 === preg_match( '#^https?://#i', $location ) ) {
			return $location;
		}

		// Root-relative path: same scheme and host as the current URL. A leading "//" is a different host.
		if ( 0 === strpos( $location, '/' ) && 0 !== strpos( $location, '//' ) ) {
			$parts = wp_parse_url( $current );

			if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
				return '';
			}

			$port = isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '';

			return $parts['scheme'] . '://' . $parts['host'] . $port . $location;
		}

		return '';
	}

	/**
	 * Returns the lower-cased host of a URL.
	 *
	 * @param string $url URL.
	 *
	 * @return string Host, or an empty string when the URL has none.
	 */
	private static function host_of( string $url ): string {
		$host = wp_parse_url( $url, PHP_URL_HOST );

		return is_string( $host ) ? strtolower( $host ) : '';
	}
}
