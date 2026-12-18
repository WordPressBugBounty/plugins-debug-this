<?php
/**
 * Pure editor for the `.htaccess` Debug This block.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Static, pure editor for the marked Debug This block of `.htaccess`.
 *
 * String in, string out: no WordPress function and no filesystem access. The
 * file service reads and writes the file; this class only decides the new text.
 *
 * Safety rules:
 * - The only text ever emitted is the fixed rule text below. No caller value
 *   (only booleans are accepted) can reach the output, so no extra directive
 *   can be injected into a file that controls the web server.
 * - Everything outside the `# BEGIN Debug This` / `# END Debug This` markers is
 *   kept byte for byte, including its line endings.
 * - The marker pair must be absent or appear exactly once, BEGIN before END.
 *   Anything else (BEGIN without END, END without BEGIN, reversed or duplicated
 *   markers) makes apply() throw instead of guessing, so two blocks can never
 *   be produced and a hand-edited file is never half rewritten.
 */
class Debug_This_Htaccess_Editor extends Debug_This_Line_Editor {

	/**
	 * First line of the managed block.
	 *
	 * @var string
	 */
	const BEGIN_MARKER = '# BEGIN Debug This';

	/**
	 * Last line of the managed block.
	 *
	 * @var string
	 */
	const END_MARKER = '# END Debug This';

	/**
	 * The two switches the block can hold.
	 *
	 * @var string[]
	 */
	const SWITCHES = [ 'block_debug_log', 'no_indexes' ];

	/**
	 * Reads which switches the Debug This block currently turns on.
	 *
	 * Fails closed: when the markers are malformed both switches are reported
	 * off (use is_well_formed() to tell that case apart); apply() throws then.
	 *
	 * @param string $source Full contents of .htaccess.
	 * @return array{block_debug_log: bool, no_indexes: bool}
	 */
	public static function read( string $source ): array {
		$lines = self::split_lines( $source );

		try {
			$block = self::locate_block( $lines );
		} catch ( RuntimeException $e ) {
			// Malformed markers: report nothing as enabled, never guess.
			return [
				'block_debug_log' => false,
				'no_indexes'      => false,
			];
		}

		return self::state_from_block( $lines, $block );
	}

	/**
	 * Tells whether the marker pair is usable (absent, or present exactly once and in order).
	 *
	 * @param string $source Full contents of .htaccess.
	 * @return bool
	 */
	public static function is_well_formed( string $source ): bool {
		try {
			self::locate_block( self::split_lines( $source ) );
		} catch ( RuntimeException $e ) {
			return false;
		}

		return true;
	}

	/**
	 * Applies switch changes and returns the new file contents.
	 *
	 * Switches missing from $changes keep their current state. When both end up
	 * off the block (and the blank separator line it was added with) is removed;
	 * a missing block is appended at the end of the file after one blank line.
	 *
	 * @param string              $source  Full contents of .htaccess.
	 * @param array<string, bool> $changes Switch name => desired state (booleans only).
	 * @return string New contents.
	 * @throws RuntimeException On an unknown switch, a non-boolean value or malformed markers.
	 */
	public static function apply( string $source, array $changes ): string {
		// Whitelist the keys and demand real booleans before touching anything.
		foreach ( $changes as $name => $value ) {
			if ( ! in_array( $name, self::SWITCHES, true ) ) {
				throw new RuntimeException( 'Unknown .htaccess switch.' );
			}

			if ( ! is_bool( $value ) ) {
				throw new RuntimeException( 'An .htaccess switch must be a boolean.' );
			}
		}

		$lines = self::split_lines( $source );
		$block = self::locate_block( $lines ); // Throws on malformed markers.

		// Current state of the existing block (all off when there is none), then the requested changes.
		$state = null === $block
			? [
				'block_debug_log' => false,
				'no_indexes'      => false,
			]
			: self::state_from_block( $lines, $block );
		$state = array_merge( $state, $changes );

		// Both off: remove the block if there is one, otherwise nothing to do.
		if ( ! $state['block_debug_log'] && ! $state['no_indexes'] ) {
			if ( null === $block ) {
				return $source;
			}

			$start = $block['start'];

			// Also drop the single blank line that was added in front of the block when it was appended.
			if ( $start > 0 && '' === trim( $lines[ $start - 1 ] ) ) {
				--$start;
			}

			array_splice( $lines, $start, $block['end'] - $start + 1 );

			return implode( '', $lines );
		}

		$eol     = self::dominant_eol( $source );
		$content = implode( $eol, self::block_lines( $state ) );

		// Replace in place: keep whatever line ending (or none, at end of file) the old END line had.
		if ( null !== $block ) {
			$ending = self::line_ending( $lines[ $block['end'] ] );

			array_splice( $lines, $block['start'], $block['end'] - $block['start'] + 1, [ $content . $ending ] );

			return implode( '', $lines );
		}

		// Append: end the existing text with a line break, add one blank line, then the block.
		$separator = '';

		if ( '' !== $source ) {
			$separator = ( "\n" === substr( $source, -1 ) ? '' : $eol ) . $eol;
		}

		return $source . $separator . $content . $eol;
	}

	/**
	 * Finds the managed block.
	 *
	 * @param string[] $lines Lines from split_lines().
	 * @return array{start: int, end: int}|null Line indexes of the markers, null when there is no block.
	 * @throws RuntimeException When the marker pair is half present, duplicated or reversed.
	 */
	private static function locate_block( array $lines ): ?array {
		$begins = [];
		$ends   = [];

		foreach ( $lines as $index => $line ) {
			// A marker is a line that is exactly the marker text (surrounding whitespace and EOL ignored).
			$text = trim( $line );

			if ( self::BEGIN_MARKER === $text ) {
				$begins[] = $index;
			} elseif ( self::END_MARKER === $text ) {
				$ends[] = $index;
			}
		}

		// No markers at all: no block yet.
		if ( [] === $begins && [] === $ends ) {
			return null;
		}

		// Exactly one BEGIN followed by exactly one END, or we refuse to guess.
		if ( 1 !== count( $begins ) || 1 !== count( $ends ) || $begins[0] > $ends[0] ) {
			throw new RuntimeException( 'The Debug This markers in .htaccess are malformed.' );
		}

		return [
			'start' => $begins[0],
			'end'   => $ends[0],
		];
	}

	/**
	 * Reads the switches from the lines between the markers.
	 *
	 * @param string[]                         $lines Lines from split_lines().
	 * @param array{start: int, end: int}|null $block Block location from locate_block().
	 * @return array{block_debug_log: bool, no_indexes: bool}
	 */
	private static function state_from_block( array $lines, ?array $block ): array {
		$state = [
			'block_debug_log' => false,
			'no_indexes'      => false,
		];

		if ( null === $block ) {
			return $state;
		}

		// Only the lines strictly between the markers count.
		for ( $i = $block['start'] + 1; $i < $block['end']; $i++ ) {
			$text = trim( $lines[ $i ] );

			if ( '<Files "debug.log">' === $text ) {
				$state['block_debug_log'] = true;
			} elseif ( 'Options -Indexes' === $text ) {
				$state['no_indexes'] = true;
			}
		}

		return $state;
	}

	/**
	 * Builds the block text (markers included) as an array of lines without line endings.
	 *
	 * This is the only place that produces .htaccess directives, and it only
	 * ever emits these fixed strings.
	 *
	 * @param array{block_debug_log: bool, no_indexes: bool} $state Switches to emit.
	 * @return string[]
	 */
	private static function block_lines( array $state ): array {
		$lines = [ self::BEGIN_MARKER ];

		if ( $state['block_debug_log'] ) {
			// Apache 2.4 syntax first; the 2.2 syntax sits behind its own module check so neither version errors out.
			$lines[] = '<Files "debug.log">';
			$lines[] = "\t<IfModule mod_authz_core.c>";
			$lines[] = "\t\tRequire all denied";
			$lines[] = "\t</IfModule>";
			$lines[] = "\t<IfModule !mod_authz_core.c>";
			$lines[] = "\t\tOrder allow,deny";
			$lines[] = "\t\tDeny from all";
			$lines[] = "\t</IfModule>";
			$lines[] = '</Files>';
		}

		if ( $state['no_indexes'] ) {
			$lines[] = 'Options -Indexes';
		}

		$lines[] = self::END_MARKER;

		return $lines;
	}
}
