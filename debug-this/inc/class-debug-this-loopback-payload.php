<?php
/**
 * Builds and reads the data block that the signed loopback fetch appends to the page it returns.
 *
 * Loaded from inc/bootstrap.php; used by the front-end controller on both ends of the loopback request.
 *
 * @package Debug_This
 */

defined( 'ABSPATH' ) || die();

/**
 * Wraps the execution time and the saved queries in a block tagged with a secret per-request token.
 *
 * The block travels inside the HTML of the fetched page, and that HTML is partly written by other people
 * (comments, posts, widgets). Plain fixed markers could therefore be forged by page content and would be read
 * before the real ones. The token is the signed key of this one loopback request: it exists only in the request
 * URL, so page content written earlier cannot contain it. The values are also validated after reading.
 */
final class Debug_This_Loopback_Payload {

	/**
	 * Shape every token must have: the 64 hexadecimal characters of the loopback signature.
	 *
	 * @var string
	 */
	const TOKEN_PATTERN = '/\A[a-f0-9]{64}\z/';

	/**
	 * Shape the execution time must have: digits with an optional decimal part, as timer_stop() prints it.
	 *
	 * @var string
	 */
	const TIME_PATTERN = '/\A[0-9][0-9.,]{0,31}\z/';

	/**
	 * Builds the block printed at the end of the fetched page.
	 *
	 * @param string     $token   Signed key of the loopback request.
	 * @param string     $time    Page execution time.
	 * @param array|null $queries Saved queries, or null when SAVEQUERIES is off.
	 *
	 * @return string The tagged block, or an empty string when the token has the wrong shape.
	 */
	public static function render( string $token, string $time, ?array $queries ): string {
		if ( 1 !== preg_match( self::TOKEN_PATTERN, $token ) ) {
			return '';
		}

		$json = wp_json_encode(
			[
				'time'    => $time,
				'queries' => $queries,
			]
		);

		// Queries that cannot be encoded (invalid UTF-8) must not cost the execution time.
		if ( false === $json ) {
			$json = wp_json_encode( [ 'time' => $time ] );
		}

		return self::start_marker( $token ) . $json . self::end_marker( $token );
	}

	/**
	 * Reads the block out of a fetched page.
	 *
	 * The last block carrying the token is the one used, and it is cut out of the returned body so the reports
	 * never see it. A page without the block, or a block with an unexpected shape, gives null values.
	 *
	 * @param string $body  Body of the loopback response.
	 * @param string $token Signed key the request was made with.
	 *
	 * @return array{body: string, time: ?string, queries: ?array} Body without the block, and the validated values.
	 */
	public static function parse( string $body, string $token ): array {
		$empty = [
			'body'    => $body,
			'time'    => null,
			'queries' => null,
		];

		if ( 1 !== preg_match( self::TOKEN_PATTERN, $token ) ) {
			return $empty;
		}

		$start = self::start_marker( $token );
		$end   = self::end_marker( $token );
		$from  = strrpos( $body, $start );

		if ( false === $from ) {
			return $empty;
		}

		$to = strpos( $body, $end, $from );

		if ( false === $to ) {
			return $empty;
		}

		$json = substr( $body, $from + strlen( $start ), $to - $from - strlen( $start ) );
		$data = json_decode( $json );

		return [
			'body'    => substr( $body, 0, $from ) . substr( $body, $to + strlen( $end ) ),
			'time'    => self::read_time( $data ),
			'queries' => self::read_queries( $data ),
		];
	}

	/**
	 * Returns the opening marker of the block.
	 *
	 * @param string $token Signed key of the loopback request.
	 *
	 * @return string
	 */
	private static function start_marker( string $token ): string {
		return '%DEBUG_THIS:' . $token . '%';
	}

	/**
	 * Returns the closing marker of the block.
	 *
	 * @param string $token Signed key of the loopback request.
	 *
	 * @return string
	 */
	private static function end_marker( string $token ): string {
		return '%/DEBUG_THIS:' . $token . '%';
	}

	/**
	 * Returns the execution time of the decoded block when it looks like a number.
	 *
	 * @param mixed $data Decoded JSON of the block.
	 *
	 * @return string|null
	 */
	private static function read_time( $data ): ?string {
		if ( ! is_object( $data ) || ! isset( $data->time ) || ! is_string( $data->time ) ) {
			return null;
		}

		return 1 === preg_match( self::TIME_PATTERN, $data->time ) ? $data->time : null;
	}

	/**
	 * Returns the saved queries of the decoded block when they are a list.
	 *
	 * @param mixed $data Decoded JSON of the block.
	 *
	 * @return array|null
	 */
	private static function read_queries( $data ): ?array {
		if ( ! is_object( $data ) || ! isset( $data->queries ) || ! is_array( $data->queries ) ) {
			return null;
		}

		return $data->queries;
	}
}
