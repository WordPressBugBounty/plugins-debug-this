<?php
/**
 * Abstract line helpers shared by the `.htaccess` and PHP ini editors.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Line helpers shared by the two editors below.
 *
 * Both editors work line by line and must keep every byte they do not edit,
 * including the original line endings, so the splitting and the line-ending
 * detection live in one place.
 */
abstract class Debug_This_Line_Editor {

	/**
	 * Splits a text into lines, each one keeping its own line ending.
	 *
	 * Splitting after every "\n" keeps "\r\n" together with its line, so
	 * `implode( '', $lines )` always gives back the exact original text.
	 *
	 * @param string $source Text to split.
	 * @return string[] Lines including their line endings (the last one may have none).
	 */
	protected static function split_lines( string $source ): array {
		if ( '' === $source ) {
			return [];
		}

		$lines = preg_split( '/(?<=\n)/', $source, -1, PREG_SPLIT_NO_EMPTY );

		return false === $lines ? [ $source ] : $lines;
	}

	/**
	 * Returns the dominant line ending of a text, "\n" when there is no clear winner.
	 *
	 * New lines follow the style of the file so a CRLF file never ends up with
	 * mixed endings. Only a strict CRLF majority selects CRLF.
	 *
	 * @param string $source Text to inspect.
	 * @return string "\r\n" or "\n".
	 */
	protected static function dominant_eol( string $source ): string {
		$crlf = substr_count( $source, "\r\n" );
		$lf   = substr_count( $source, "\n" ) - $crlf; // Bare LF endings only.

		return $crlf > $lf ? "\r\n" : "\n";
	}

	/**
	 * Returns the line ending at the end of a line ("\r\n", "\n" or "" for none).
	 *
	 * @param string $line A line as returned by split_lines().
	 * @return string
	 */
	protected static function line_ending( string $line ): string {
		if ( "\r\n" === substr( $line, -2 ) ) {
			return "\r\n";
		}

		return "\n" === substr( $line, -1 ) ? "\n" : '';
	}
}
