<?php
/**
 * Pure editor for PHP ini files (`.user.ini`, `php.ini`).
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Static, pure editor for `name = value` lines of a PHP ini file (`.user.ini` / `php.ini`).
 *
 * String in, string out: no WordPress function and no filesystem access.
 * Callers may validate too, but this class validates on its own and never
 * trusts its input: only five known names and strictly shaped values can be
 * written, so a value can never smuggle in a second directive, a comment or a
 * section header.
 *
 * Behaviour:
 * - An existing top-level (section-less) line keeps its indentation, spacing,
 *   quote style and trailing `; comment`; only the value is replaced.
 * - A setting under a `[Section]` header belongs to that section and is never
 *   read or edited as the global one. A missing setting is appended after the
 *   last top-level line, which is before the first `[Section]` header (or at
 *   the end of the file when there is no section).
 * - Commented-out lines (`;`) and all unrelated lines are kept byte for byte.
 */
class Debug_This_Ini_Editor extends Debug_This_Line_Editor {

	/**
	 * Settings the editor handles. A value is the pattern its value must fully match.
	 *
	 * `memory_limit` also accepts -1 (unlimited); the others are plain digits.
	 *
	 * @var array<string, string>
	 */
	const SETTINGS = [
		'memory_limit'        => '/\A(?:-1|\d+[KMG])\z/',
		'upload_max_filesize' => '/\A\d+[KMG]?\z/',
		'post_max_size'       => '/\A\d+[KMG]?\z/',
		'max_execution_time'  => '/\A\d+\z/',
		'max_input_vars'      => '/\A\d+\z/',
	];

	/**
	 * Reads the effective top-level value of each requested setting.
	 *
	 * PHP uses the last occurrence when a name is repeated, so the last
	 * top-level one is reported. Unknown names and names that are not set at the
	 * top level give null; this is read only, so nothing is thrown.
	 *
	 * @param string   $source Full contents of the ini file.
	 * @param string[] $names  Setting names to look up.
	 * @return array<string, string|null> Name => value without quotes, or null.
	 */
	public static function read( string $source, array $names ): array {
		$result = [];

		foreach ( $names as $name ) {
			$result[ (string) $name ] = null;
		}

		$in_section = false;

		foreach ( self::split_lines( $source ) as $line ) {
			$content = rtrim( $line, "\r\n" );

			// Once a [Section] starts, nothing below it is a top-level setting.
			if ( self::is_section_header( $content ) ) {
				$in_section = true;
				continue;
			}

			if ( $in_section ) {
				continue;
			}

			$parsed = self::parse_line( $content );

			if ( null !== $parsed && array_key_exists( $parsed['name'], $result ) ) {
				// Later occurrences override earlier ones, like in PHP.
				$result[ $parsed['name'] ] = $parsed['value'];
			}
		}

		return $result;
	}

	/**
	 * Applies setting changes and returns the new file contents.
	 *
	 * All input is validated first, so nothing is produced for a bad request.
	 * Every top-level occurrence of a name is updated (PHP would honour the last
	 * one, so editing only the first could silently do nothing); names without a
	 * top-level occurrence are appended.
	 *
	 * @param string                    $source  Full contents of the ini file.
	 * @param array<string, string|int> $changes Setting name => new value.
	 * @return string New contents.
	 * @throws RuntimeException On an unknown name or an invalid value.
	 */
	public static function apply( string $source, array $changes ): string {
		// Validate everything up front; any problem aborts before a single line is edited.
		$values = [];

		foreach ( $changes as $name => $value ) {
			$values[ (string) $name ] = self::validate_value( (string) $name, $value );
		}

		if ( [] === $values ) {
			return $source;
		}

		$lines     = self::split_lines( $source );
		$eol       = self::dominant_eol( $source );
		$found     = [];
		$first_sec = null; // Index of the first [Section] header.

		foreach ( $lines as $index => $line ) {
			$content = rtrim( $line, "\r\n" );

			if ( self::is_section_header( $content ) ) {
				$first_sec = $index;
				break; // Everything from here on belongs to a section: never edited.
			}

			$parsed = self::parse_line( $content );

			if ( null === $parsed || ! array_key_exists( $parsed['name'], $values ) ) {
				continue;
			}

			// Rebuild the line around the new value, keeping indentation, spacing, quotes and comment.
			$quote           = $parsed['quote'];
			$lines[ $index ] = $parsed['prefix'] . $parsed['name'] . $parsed['separator']
				. $quote . $values[ $parsed['name'] ] . $quote
				. $parsed['suffix'] . self::line_ending( $line );

			$found[ $parsed['name'] ] = true;
		}

		// Settings that were not present at the top level get appended.
		$new_lines = [];

		foreach ( $values as $name => $value ) {
			if ( ! isset( $found[ $name ] ) ) {
				$new_lines[] = $name . ' = ' . $value . $eol;
			}
		}

		if ( [] === $new_lines ) {
			return implode( '', $lines );
		}

		if ( null === $first_sec ) {
			// No section: append at the end, making sure the previous last line is terminated.
			$last = count( $lines ) - 1;

			if ( $last >= 0 && '' === self::line_ending( $lines[ $last ] ) ) {
				$lines[ $last ] .= $eol;
			}

			return implode( '', $lines ) . implode( '', $new_lines );
		}

		// Sections exist: insert before the first header, but above the blank lines that separate it.
		$position = $first_sec;

		while ( $position > 0 && '' === trim( $lines[ $position - 1 ] ) ) {
			--$position;
		}

		array_splice( $lines, $position, 0, $new_lines );

		return implode( '', $lines );
	}

	/**
	 * Validates one setting name and value and returns the value as a string.
	 *
	 * The patterns are fully anchored with `\A` and `\z` (not `^`/`$`, which
	 * tolerate a trailing newline), so a newline, `;`, `#`, a quote, `=` or any
	 * space can never pass: they are not in any allowed character class.
	 *
	 * @param string $name  Setting name.
	 * @param mixed  $value Candidate value (string or int).
	 * @return string The value, safe to write.
	 * @throws RuntimeException On an unknown name or an invalid value.
	 */
	private static function validate_value( string $name, $value ): string {
		if ( ! array_key_exists( $name, self::SETTINGS ) ) {
			throw new RuntimeException( 'Unknown ini setting.' );
		}

		// Only strings and integers can be a legitimate value.
		if ( ! is_string( $value ) && ! is_int( $value ) ) {
			throw new RuntimeException( 'An ini value must be a string or an integer.' );
		}

		$value = (string) $value;

		if ( 1 !== preg_match( self::SETTINGS[ $name ], $value ) ) {
			throw new RuntimeException( 'Invalid value for an ini setting.' );
		}

		return $value;
	}

	/**
	 * Tells whether a line is a `[Section]` header.
	 *
	 * @param string $content Line without its line ending.
	 * @return bool
	 */
	private static function is_section_header( string $content ): bool {
		return 1 === preg_match( '/\A(?:\xEF\xBB\xBF)?[ \t]*\[/', $content );
	}

	/**
	 * Parses a `name = value` line.
	 *
	 * Comment lines, blank lines and anything that is not `name =` return null.
	 * The value may be bare, "double quoted" or 'single quoted' and may be
	 * followed by whitespace and a `;` comment, which is returned as `suffix`.
	 * A value in an unexpected shape is returned raw (trimmed) with an empty
	 * suffix and an empty quote, so editing it replaces the whole tail.
	 *
	 * @param string $content Line without its line ending.
	 * @return array{prefix: string, name: string, separator: string, value: string, quote: string, suffix: string}|null
	 */
	private static function parse_line( string $content ): ?array {
		// Optional BOM + indentation, a directive name, then "=" with optional spaces. A leading ";" never matches the name.
		if ( 1 !== preg_match( '/\A((?:\xEF\xBB\xBF)?[ \t]*)([A-Za-z_][A-Za-z0-9_.]*)([ \t]*=[ \t]*)(.*)\z/s', $content, $line ) ) {
			return null;
		}

		$parsed = [
			'prefix'    => $line[1],
			'name'      => $line[2],
			'separator' => $line[3],
			'value'     => '',
			'quote'     => '',
			'suffix'    => '',
		];

		// Value (bare or quoted), then optional whitespace and a ";" comment.
		if ( 1 === preg_match( '/\A(?:"([^"]*)"|\'([^\']*)\'|([^;"\'\s]*))([ \t]*(?:;.*)?)\z/s', $line[4], $rest, PREG_UNMATCHED_AS_NULL ) ) {
			if ( null !== $rest[1] ) {
				$parsed['quote'] = '"';
				$parsed['value'] = $rest[1];
			} elseif ( null !== $rest[2] ) {
				$parsed['quote'] = "'";
				$parsed['value'] = $rest[2];
			} else {
				$parsed['value'] = (string) $rest[3];
			}

			$parsed['suffix'] = (string) $rest[4];

			return $parsed;
		}

		// Unusual tail: hand it back raw so callers can still see it.
		$parsed['value'] = trim( $line[4] );

		return $parsed;
	}
}
