<?php
/**
 * Pure reader/editor for the `define()` constants of `wp-config.php`, plus a PHP syntax check.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Static, pure `wp-config.php` editor (string in, string out).
 *
 * No WordPress function and no filesystem access is used here, so the class is
 * unit tested without WordPress. The file service reads and writes the file;
 * this class only decides what the new content is.
 *
 * Why the tokenizer and not a regex: a regex cannot tell a real
 * `define( 'WP_DEBUG', true );` from the same text inside a comment, a string,
 * a heredoc, an `if` block or a function body. `token_get_all()` gives us the
 * exact tokens PHP sees, and tracking brace/parenthesis depth tells us whether a
 * statement runs unconditionally at the top level of the file.
 *
 * A constant is:
 * - `editable` when it is defined exactly once, as a top-level statement of the
 *   exact form `define( 'NAME', <literal> );` (any spacing, comments allowed),
 *   where `<literal>` is `true`, `false`, a plain decimal integer or a simple
 *   single/double-quoted string, and it appears before the wp-settings require;
 *   the one accepted exception to "top level" is the exact guard
 *   `if ( ! defined( 'NAME' ) ) { define( 'NAME', <literal> ); }` (same name in
 *   the condition, braces, that single statement in the body, no else/elseif,
 *   the `if` itself at top level), which is Local by Flywheel's stock WP_DEBUG
 *   shape; only the literal inside it is replaced, the guard stays as it is;
 * - `missing` when it is not defined anywhere in the file;
 * - `readonly` in every other case (any other `if`/block/function shape, guarded
 *   with `defined() ||`, computed value, defined twice (a guarded and a plain
 *   define count as twice), `const`, after wp-settings...).
 *
 * Everything that is not edited is kept byte for byte (BOM, line endings,
 * indentation, comments). Only the value token of an edited define is replaced,
 * and missing constants are inserted as new lines using the file's dominant
 * line ending.
 */
class Debug_This_Wpconfig_Editor {

	/**
	 * Comment text that marks the end of the user-editable part of wp-config.php.
	 *
	 * @var string
	 */
	const STOP_EDITING_MARKER = "That's all, stop editing";

	/**
	 * Reads the current state and value of the given constants.
	 *
	 * Fails closed: when the source cannot be parsed every constant is reported
	 * as `readonly`, so the UI never offers to edit a file it does not understand.
	 *
	 * @param string   $source Full contents of wp-config.php.
	 * @param string[] $names  Constant names to look up (case-sensitive, like PHP 8 constants).
	 * @return array<string, array{state: string, value: mixed}> Per name: state is
	 *         `editable`, `missing` or `readonly`; value is the literal (bool, int or
	 *         string) for `editable`, `null` otherwise.
	 */
	public static function read( string $source, array $names ): array {
		$result = [];

		try {
			$analysis = self::analyze( $source );
		} catch ( Throwable $e ) {
			// Unparsable file (or no tokenizer): nothing can be edited safely.
			foreach ( $names as $name ) {
				$result[ (string) $name ] = [
					'state' => 'readonly',
					'value' => null,
				];
			}

			return $result;
		}

		foreach ( $names as $name ) {
			$name            = (string) $name;
			$result[ $name ] = self::constant_state( $analysis, $name );
		}

		return $result;
	}

	/**
	 * Returns a new wp-config.php source with the given constants changed or added.
	 *
	 * All changes are validated before anything is built, so either every change
	 * is applied or a RuntimeException is thrown and nothing is returned.
	 *
	 * @param string                         $source  Full contents of wp-config.php.
	 * @param array<string, bool|int|string> $changes Constant name => new value.
	 * @return string The new file contents.
	 * @throws RuntimeException When the source cannot be parsed, a name or value is
	 *                          invalid, a constant is `readonly`, a missing constant
	 *                          has no safe insertion point, or the result fails the
	 *                          post-edit checks.
	 */
	public static function apply( string $source, array $changes ): string {
		// Nothing to change: return the file exactly as it is.
		if ( [] === $changes ) {
			return $source;
		}

		// Refuse to edit a file PHP itself would not parse (ParseError is a Throwable).
		try {
			$analysis = self::analyze( $source );
		} catch ( Throwable $e ) {
			throw new RuntimeException( 'wp-config.php could not be parsed, so it was not edited.' );
		}

		$edits   = []; // Value-token replacements: [ offset, length, text ].
		$inserts = []; // New define() lines for missing constants, in $changes order.

		// Validate every change first; nothing is built until all of them pass.
		foreach ( $changes as $name => $value ) {
			$name = (string) $name;

			// The name is written into PHP code, so only a plain identifier is accepted.
			if ( 1 !== preg_match( '/^[A-Za-z_][A-Za-z0-9_]*\z/', $name ) ) {
				throw new RuntimeException( 'Invalid constant name.' );
			}

			// Throws for any value that is not a safe literal.
			$literal = self::format_value( $value );
			$state   = self::constant_state( $analysis, $name );

			if ( 'readonly' === $state['state'] ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Pure class, nothing is echoed here; the caller escapes the message when it prints it.
				throw new RuntimeException( sprintf( '%s is defined in a way that cannot be edited here.', $name ) );
			}

			if ( 'editable' === $state['state'] ) {
				// Replace only the value token; name, quotes, spacing and comments stay.
				$occurrence = $analysis['defines'][ $name ][0];
				$edits[]    = [ $occurrence['value_offset'], $occurrence['value_length'], $literal ];
			} else {
				$inserts[] = sprintf( "define( '%s', %s );", $name, $literal );
			}
		}

		// Missing constants need a safe, top-level spot before wp-settings.php is loaded.
		if ( [] !== $inserts ) {
			if ( null === $analysis['insert_offset'] ) {
				throw new RuntimeException( 'No safe place was found in wp-config.php to add new constants.' );
			}

			// Each new line gets the anchor line's indentation and the file's own line ending.
			$eol  = self::detect_eol( $source );
			$text = '';
			foreach ( $inserts as $line ) {
				$text .= $analysis['insert_indent'] . $line . $eol;
			}

			$edits[] = [ $analysis['insert_offset'], 0, $text ];
		}

		// Apply from the end of the file backwards so earlier offsets stay valid.
		// At the same offset the replacement (length > 0) goes first, then the
		// insertion lands in front of it.
		usort(
			$edits,
			static function ( array $a, array $b ): int {
				if ( $a[0] === $b[0] ) {
					return $b[1] <=> $a[1];
				}

				return $b[0] <=> $a[0];
			}
		);

		$output = $source;
		foreach ( $edits as $edit ) {
			$output = substr_replace( $output, $edit[2], $edit[0], $edit[1] );
		}

		// Post-checks (fail closed): the result must parse and every changed
		// constant must now read back as editable with exactly the new value.
		if ( ! self::is_valid_php( $output ) ) {
			throw new RuntimeException( 'The edited wp-config.php failed the PHP syntax check.' );
		}

		$check = self::read( $output, array_map( 'strval', array_keys( $changes ) ) );
		foreach ( $changes as $name => $value ) {
			$name = (string) $name;
			if ( 'editable' !== $check[ $name ]['state'] || $check[ $name ]['value'] !== $value ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Pure class, nothing is echoed here; the caller escapes the message when it prints it.
				throw new RuntimeException( sprintf( 'The edited wp-config.php did not read back %s as expected.', $name ) );
			}
		}

		return $output;
	}

	/**
	 * Formats a value as a PHP literal that is safe to write into wp-config.php.
	 *
	 * Only these shapes are accepted, so user input can never inject code:
	 * - bool: `true` / `false`;
	 * - int: non-negative, written as plain digits;
	 * - string: a size like `256M` (`^\d+[KMG]$`), a token (`^[A-Za-z0-9_-]{16,64}$`), or the exact
	 *   word `minor`, always single-quoted.
	 * Anything else (quotes, `$`, `;`, newlines, floats, arrays...) throws.
	 *
	 * @param mixed $value Value to format.
	 * @return string PHP literal.
	 * @throws RuntimeException When the value is not one of the accepted shapes.
	 */
	public static function format_value( $value ): string {
		if ( true === $value ) {
			return 'true';
		}

		if ( false === $value ) {
			return 'false';
		}

		if ( is_int( $value ) ) {
			// Negative numbers are refused: "-1" is not plain digits.
			$digits = (string) $value;
			if ( 1 === preg_match( '/^\d+\z/', $digits ) ) {
				return $digits;
			}

			throw new RuntimeException( 'Only non-negative integers are accepted.' );
		}

		// `\z` (not `$`) so a trailing newline cannot slip through; \d is ASCII-only without /u.
		if ( is_string( $value ) && 1 === preg_match( '/^\d+[KMG]\z/', $value ) ) {
			return "'" . $value . "'";
		}

		// A token (letters, digits, "-" and "_", 16 to 64 characters): no quote, backslash or `$` can
		// match, so it can never close the string or start code. It is always single-quoted.
		if ( is_string( $value ) && 1 === preg_match( '/^[A-Za-z0-9_-]{16,64}\z/', $value ) ) {
			return "'" . $value . "'";
		}

		// The one fixed word WP_AUTO_UPDATE_CORE accepts besides true/false. An exact match against a
		// constant, so no user text is ever written.
		if ( 'minor' === $value ) {
			return "'minor'";
		}

		throw new RuntimeException( 'Value is not allowed in wp-config.php.' );
	}

	/**
	 * Checks PHP syntax with the tokenizer (no `exec()`, no `php -l`).
	 *
	 * `TOKEN_PARSE` runs the real PHP parser and throws a ParseError on invalid
	 * code. It does not catch compile-time errors that need the whole program
	 * (for example a function declared twice), which is acceptable for a
	 * syntax gate. Fails closed when the tokenizer extension is missing.
	 *
	 * @param string $source PHP source code.
	 * @return bool True when the source parses.
	 */
	public static function is_valid_php( string $source ): bool {
		// Without the tokenizer we cannot prove anything: fail closed.
		if ( ! function_exists( 'token_get_all' ) ) {
			return false;
		}

		try {
			token_get_all( $source, TOKEN_PARSE );
		} catch ( CompileError $e ) {
			// ParseError extends CompileError.
			return false;
		}

		return true;
	}

	/**
	 * Splits the source into tokens with their byte offsets.
	 *
	 * Also lets a ParseError from token_get_all() bubble up when the source does not parse.
	 *
	 * @param string $source PHP source code.
	 * @return array<int, array{id: int|string, text: string, offset: int}> Tokens; `id`
	 *         is the token constant, or the character itself for one-char tokens.
	 * @throws RuntimeException When the tokenizer is unavailable.
	 */
	private static function tokenize( string $source ): array {
		if ( ! function_exists( 'token_get_all' ) ) {
			throw new RuntimeException( 'The PHP tokenizer extension is not available.' );
		}

		$tokens = [];
		$offset = 0;

		// The texts of all tokens concatenated are exactly the source, so offsets add up.
		foreach ( token_get_all( $source, TOKEN_PARSE ) as $token ) {
			if ( is_array( $token ) ) {
				$id   = $token[0];
				$text = $token[1];
			} else {
				$id   = $token;
				$text = $token;
			}

			$tokens[] = [
				'id'     => $id,
				'text'   => $text,
				'offset' => $offset,
			];

			$offset += strlen( $text );
		}

		return $tokens;
	}

	/**
	 * Walks the tokens once and collects every definition of every constant,
	 * plus the safe insertion point for new constants.
	 *
	 * @param string $source PHP source code.
	 * @return array{defines: array<string, array<int, array>>, insert_offset: ?int, insert_indent: string}
	 * @throws RuntimeException When the tokenizer is unavailable.
	 * @throws ParseError       When the source does not parse.
	 */
	private static function analyze( string $source ): array {
		$tokens = self::tokenize( $source );
		$count  = count( $tokens );

		// Tokens that never affect statement structure.
		// array_flip() turns the list into a set: the token IDs are the KEYS and the values (0, 1, ...) are meaningless.
		// Always test membership with isset( $noise[ $id ] ), never by reading the values.
		$noise = array_flip( [ T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG, T_CLOSE_TAG, T_INLINE_HTML ] );

		// Control structures whose `(...)` may be followed by `:` (alternative syntax).
		// Both lists are sets like $noise above: the token IDs are the keys, so use isset( $alt_openers[ $id ] ).
		$alt_openers = array_flip( [ T_IF, T_WHILE, T_FOR, T_FOREACH, T_SWITCH, T_DECLARE ] );
		$alt_closers = array_flip( [ T_ENDIF, T_ENDWHILE, T_ENDFOR, T_ENDFOREACH, T_ENDSWITCH, T_ENDDECLARE ] );

		$brace   = 0;  // `{ }` depth (blocks, functions, classes, `{$` in strings).
		$paren   = 0;  // `( )` depth.
		$bracket = 0;  // `[ ]` depth (arrays, attributes).
		$alt     = 0;  // Depth of `if (...): ... endif;` style blocks (no braces there).
		$prev    = -1; // Index of the previous significant token.

		$pending_header = null;  // Control header waiting for its closing `)`.
		$header_closed  = null;  // Set right after that `)`: does a `:` open an alt block?

		$ctx = []; // Per token index: depth state and previous significant token before it.
		$sig = []; // Indexes of significant (non-noise) tokens, in order.

		for ( $i = 0; $i < $count; $i++ ) {
			$id = $tokens[ $i ]['id'];

			// Record the state *before* this token.
			$ctx[ $i ] = [
				'top'  => ( 0 === $brace && 0 === $paren && 0 === $bracket && 0 === $alt ),
				'prev' => $prev,
			];

			if ( isset( $noise[ $id ] ) ) {
				continue;
			}

			$sig[] = $i;

			// The token right after a control header's `)`: `:` opens an alt-syntax block.
			if ( null !== $header_closed ) {
				if ( ':' === $id && $header_closed ) {
					++$alt;
				}
				$header_closed = null;
			}

			if ( '{' === $id || T_CURLY_OPEN === $id || T_DOLLAR_OPEN_CURLY_BRACES === $id ) {
				++$brace;
			} elseif ( '}' === $id ) {
				--$brace;
			} elseif ( '(' === $id ) {
				++$paren;
			} elseif ( ')' === $id ) {
				--$paren;
				// Back at the header's level: this `)` closes the control header.
				if ( null !== $pending_header && $paren === $pending_header['level'] ) {
					$header_closed  = $pending_header['opens'];
					$pending_header = null;
				}
			} elseif ( '[' === $id || T_ATTRIBUTE === $id ) {
				++$bracket;
			} elseif ( ']' === $id ) {
				--$bracket;
			} elseif ( isset( $alt_openers[ $id ] ) ) {
				$pending_header = [
					'level' => $paren,
					'opens' => true,
				];
			} elseif ( T_ELSEIF === $id ) {
				// `elseif (...):` continues an existing alt block, it does not open one.
				$pending_header = [
					'level' => $paren,
					'opens' => false,
				];
			} elseif ( isset( $alt_closers[ $id ] ) ) {
				--$alt;
			}

			$prev = $i;
		}

		$defines        = [];
		$require_offset = null;
		$require_index  = null;

		// Pass 1: find the real top-level require of wp-settings.php.
		foreach ( $sig as $k => $i ) {
			$id = $tokens[ $i ]['id'];
			if ( ! in_array( $id, [ T_REQUIRE_ONCE, T_REQUIRE, T_INCLUDE_ONCE, T_INCLUDE ], true ) ) {
				continue;
			}

			if ( ! $ctx[ $i ]['top'] || ! self::is_statement_start( $tokens, $ctx[ $i ]['prev'] ) ) {
				continue;
			}

			// Scan the statement up to its `;` for a string ending in wp-settings.php
			// (covers `ABSPATH . 'wp-settings.php'`, parentheses, `__DIR__ . '/wp-settings.php'`).
			$sig_count = count( $sig );
			for ( $j = $k + 1; $j < $sig_count; $j++ ) {
				$token = $tokens[ $sig[ $j ] ];
				if ( ';' === $token['id'] ) {
					break;
				}

				if ( T_CONSTANT_ENCAPSED_STRING === $token['id'] ) {
					$path = self::decode_string( $token['text'] );
					if ( null !== $path && 'wp-settings.php' === substr( $path, -15 ) ) {
						$require_offset = $tokens[ $i ]['offset'];
						$require_index  = $i;
						break 2;
					}
				}
			}
		}

		// Pass 2: every `define( 'NAME', ... )` and top-level `const NAME = ...`.
		foreach ( $sig as $k => $i ) {
			$token = $tokens[ $i ];
			$id    = $token['id'];

			// `const` is only legal at statement level: a file-level one defines a
			// constant (counted, never editable); inside braces it is a class constant
			// or belongs to a braced namespace, so it is ignored.
			if ( T_CONST === $id && $ctx[ $i ]['top'] ) {
				self::collect_const_names( $tokens, $sig, $k, $defines );
				continue;
			}

			$is_plain = ( T_STRING === $id && 'define' === strtolower( $token['text'] ) );
			$is_fq    = ( T_NAME_FULLY_QUALIFIED === $id && '\\define' === strtolower( $token['text'] ) );
			if ( ! $is_plain && ! $is_fq ) {
				continue;
			}

			// `$obj->define()`, `Foo::define()`, `function define()` are not constant definitions.
			$before = $ctx[ $i ]['prev'];
			if ( -1 !== $before && in_array( $tokens[ $before ]['id'], [ T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW ], true ) ) {
				continue;
			}

			// Look ahead: `(`, then the name literal.
			$t1 = self::sig_token( $tokens, $sig, $k + 1 );
			$t2 = self::sig_token( $tokens, $sig, $k + 2 );
			if ( null === $t1 || '(' !== $t1['id'] || null === $t2 || T_CONSTANT_ENCAPSED_STRING !== $t2['id'] ) {
				// Dynamic name (variable, concatenation): cannot be attributed to a constant.
				continue;
			}

			$name = self::decode_string( $t2['text'] );
			if ( null === $name ) {
				continue;
			}

			$occurrence = [
				'editable'     => false,
				'value'        => null,
				'value_offset' => null,
				'value_length' => null,
			];

			// Exact shape: define ( NAME , LITERAL ) ; as an unconditional top-level statement.
			$t3 = self::sig_token( $tokens, $sig, $k + 3 );
			$t4 = self::sig_token( $tokens, $sig, $k + 4 );
			$t5 = self::sig_token( $tokens, $sig, $k + 5 );
			$t6 = self::sig_token( $tokens, $sig, $k + 6 );

			// Position: an unconditional top-level statement, or the one accepted
			// guard shape `if ( ! defined( 'NAME' ) ) { define( 'NAME', ... ); }`.
			$position_ok = ( $ctx[ $i ]['top'] && self::is_statement_start( $tokens, $before ) )
				|| self::is_guarded_define( $tokens, $sig, $ctx, $k, $name );

			$shape_ok = $is_plain
				&& $position_ok
				&& null !== $t3 && ',' === $t3['id']
				&& null !== $t5 && ')' === $t5['id']
				&& null !== $t6 && ';' === $t6['id']
				// A define after wp-settings.php is loaded has no effect: never offer to edit it.
				&& ( null === $require_index || $i < $require_index );

			if ( $shape_ok && null !== $t4 ) {
				$decoded = self::decode_value( $t4 );
				if ( $decoded['ok'] ) {
					$occurrence = [
						'editable'     => true,
						'value'        => $decoded['value'],
						'value_offset' => $t4['offset'],
						'value_length' => strlen( $t4['text'] ),
					];
				}
			}

			$defines[ $name ][] = $occurrence;
		}

		// Pass 3: the insertion point for missing constants.
		$anchor = null;
		if ( null !== $require_index ) {
			$anchor = $require_offset;

			// Prefer the "That's all, stop editing" comment when it is a safe, top-level
			// statement boundary placed before the real wp-settings require.
			foreach ( $tokens as $i => $token ) {
				if ( $i >= $require_index ) {
					break;
				}

				if ( T_COMMENT !== $token['id'] && T_DOC_COMMENT !== $token['id'] ) {
					continue;
				}

				if ( false === stripos( $token['text'], self::STOP_EDITING_MARKER ) ) {
					continue;
				}

				if ( $ctx[ $i ]['top'] && self::is_statement_start( $tokens, $ctx[ $i ]['prev'] ) ) {
					$anchor = $token['offset'];
					break;
				}
			}
		}

		$insert_offset = null;
		$insert_indent = '';
		if ( null !== $anchor ) {
			// Start of the anchor's line (after the previous "\n"), or the file start.
			$newline    = strrpos( substr( $source, 0, $anchor ), "\n" );
			$line_start = ( false === $newline ) ? 0 : $newline + 1;
			$prefix     = substr( $source, $line_start, $anchor - $line_start );

			if ( 0 < $line_start && 1 === preg_match( '/^[ \t]*\z/', $prefix ) ) {
				// Anchor is the first thing on its line: insert whole lines above it.
				$insert_offset = $line_start;
				$insert_indent = $prefix;
			} else {
				// Anchor shares its line with other code: insert right in front of it.
				$insert_offset = $anchor;
			}
		}

		return [
			'defines'       => $defines,
			'insert_offset' => $insert_offset,
			'insert_indent' => $insert_indent,
		];
	}

	/**
	 * Works out the state of one constant from the analysis.
	 *
	 * @param array  $analysis Result of analyze().
	 * @param string $name     Constant name (case-sensitive).
	 * @return array{state: string, value: mixed}
	 */
	private static function constant_state( array $analysis, string $name ): array {
		if ( empty( $analysis['defines'][ $name ] ) ) {
			return [
				'state' => 'missing',
				'value' => null,
			];
		}

		$occurrences = $analysis['defines'][ $name ];

		// Defined twice (whatever the form), or once in a form we cannot edit safely.
		if ( 1 !== count( $occurrences ) || ! $occurrences[0]['editable'] ) {
			return [
				'state' => 'readonly',
				'value' => null,
			];
		}

		return [
			'state' => 'editable',
			'value' => $occurrences[0]['value'],
		];
	}

	/**
	 * Tells whether the previous significant token ends a statement, so the next
	 * token starts a new, unconditional statement.
	 *
	 * `)` (braceless `if`), `else`, `||`, `:`, `=>`, `<?=` and anything else mean
	 * the code is part of a larger construct, so the answer is false.
	 *
	 * @param array $tokens All tokens.
	 * @param int   $prev   Index of the previous significant token, -1 at file start.
	 * @return bool
	 */
	private static function is_statement_start( array $tokens, int $prev ): bool {
		if ( -1 === $prev ) {
			return true;
		}

		return in_array( $tokens[ $prev ]['id'], [ ';', '}' ], true );
	}

	/**
	 * Returns the k-th significant token, or null past the end.
	 *
	 * @param array $tokens All tokens.
	 * @param array $sig    Indexes of significant tokens.
	 * @param int   $k      Position in $sig.
	 * @return array|null
	 */
	private static function sig_token( array $tokens, array $sig, int $k ): ?array {
		return isset( $sig[ $k ] ) ? $tokens[ $sig[ $k ] ] : null;
	}

	/**
	 * Decodes a simple string literal without evaluating it.
	 *
	 * Single-quoted: `\\` and `\'` are unescaped. Double-quoted: accepted only
	 * when it holds no `\` or `$`, so no escape or interpolation rule applies.
	 * Anything else (binary `b'..'` prefix, escapes in double quotes) returns null.
	 *
	 * @param string $text Token text including the quotes.
	 * @return string|null Decoded string, or null when it is not a simple literal.
	 */
	private static function decode_string( string $text ): ?string {
		if ( strlen( $text ) < 2 ) {
			return null;
		}

		$quote = $text[0];
		$inner = substr( $text, 1, -1 );

		if ( "'" === $quote ) {
			return preg_replace( "/\\\\([\\\\'])/", '$1', $inner );
		}

		if ( '"' === $quote && false === strpbrk( $inner, '\\$' ) ) {
			return $inner;
		}

		return null;
	}

	/**
	 * Decodes a define() value token when it is a literal we can edit.
	 *
	 * @param array $token Value token.
	 * @return array{ok: bool, value: mixed}
	 */
	private static function decode_value( array $token ): array {
		$fail = [
			'ok'    => false,
			'value' => null,
		];

		// `true` / `false` in any case (PHP treats them case-insensitively).
		if ( T_STRING === $token['id'] ) {
			$word = strtolower( $token['text'] );
			if ( 'true' === $word || 'false' === $word ) {
				return [
					'ok'    => true,
					'value' => ( 'true' === $word ),
				];
			}

			return $fail;
		}

		// Plain decimal integers only: no hex/octal/binary, no `_` separators, no leading zero.
		if ( T_LNUMBER === $token['id'] ) {
			if ( 1 === preg_match( '/^(0|[1-9][0-9]*)\z/', $token['text'] ) ) {
				return [
					'ok'    => true,
					'value' => (int) $token['text'],
				];
			}

			return $fail;
		}

		if ( T_CONSTANT_ENCAPSED_STRING === $token['id'] ) {
			$value = self::decode_string( $token['text'] );
			if ( null !== $value ) {
				return [
					'ok'    => true,
					'value' => $value,
				];
			}
		}

		return $fail;
	}

	/**
	 * Records the names of a file-level `const A = 1, B = 2;` statement as
	 * non-editable definitions (they cannot be changed with define()).
	 *
	 * @param array $tokens  All tokens.
	 * @param array $sig     Indexes of significant tokens.
	 * @param int   $k       Position of the `const` token in $sig.
	 * @param array $defines Definitions collected so far (by reference).
	 * @return void
	 */
	private static function collect_const_names( array $tokens, array $sig, int $k, array &$defines ): void {
		$sig_count = count( $sig );

		for ( $j = $k + 1; $j < $sig_count; $j++ ) {
			$token = $tokens[ $sig[ $j ] ];
			if ( ';' === $token['id'] ) {
				break;
			}

			$next = self::sig_token( $tokens, $sig, $j + 1 );
			if ( T_STRING === $token['id'] && null !== $next && '=' === $next['id'] ) {
				$defines[ $token['text'] ][] = [
					'editable'     => false,
					'value'        => null,
					'value_offset' => null,
					'value_length' => null,
				];
			}
		}
	}

	/**
	 * Detects the file's dominant line ending, used for inserted lines.
	 *
	 * @param string $source File contents.
	 * @return string "\r\n" when CRLF lines outnumber bare LF lines, "\n" otherwise.
	 */
	private static function detect_eol( string $source ): string {
		$crlf = substr_count( $source, "\r\n" );
		$lf   = substr_count( $source, "\n" ) - $crlf;

		return ( $crlf > $lf ) ? "\r\n" : "\n";
	}

	/**
	 * Tells whether the define() at sig position $k is the only statement of the
	 * exact guard `if ( ! defined( 'NAME' ) ) { define( 'NAME', ... ); }`.
	 *
	 * This is the stock shape of Local by Flywheel's wp-config.php for WP_DEBUG.
	 * The guard is accepted only when:
	 * - the `if` is an unconditional top-level statement;
	 * - its condition is exactly `! defined( 'NAME' )` with the SAME name;
	 * - the body uses braces and holds only this one define statement;
	 * - no `else` / `elseif` follows (a second branch could define it too).
	 * The define's own `( 'NAME', LITERAL ) ;` shape is checked by the caller.
	 *
	 * @param array  $tokens All tokens.
	 * @param array  $sig    Indexes of significant tokens.
	 * @param array  $ctx    Per-token context from analyze().
	 * @param int    $k      Position of the `define` token in $sig.
	 * @param string $name   Decoded constant name of this define.
	 * @return bool
	 */
	private static function is_guarded_define( array $tokens, array $sig, array $ctx, int $k, string $name ): bool {
		// Walk backwards from the define: { ) ) 'NAME' ( defined ! ( if.
		$expected_before = [ '{', ')', ')', 'name', '(', 'defined', '!', '(', T_IF ];

		foreach ( $expected_before as $step => $expected ) {
			$token = self::sig_token( $tokens, $sig, $k - 1 - $step );
			// Null before the file start (negative positions are not set in $sig).
			if ( null === $token ) {
				return false;
			}

			if ( 'name' === $expected ) {
				// Same constant in the condition as in the define, compared exactly.
				if ( T_CONSTANT_ENCAPSED_STRING !== $token['id'] || self::decode_string( $token['text'] ) !== $name ) {
					return false;
				}
			} elseif ( 'defined' === $expected ) {
				if ( T_STRING !== $token['id'] || 'defined' !== strtolower( $token['text'] ) ) {
					return false;
				}
			} elseif ( $expected !== $token['id'] ) {
				return false;
			}
		}

		// The `if` itself must be an unconditional top-level statement.
		$if_index = $sig[ $k - 9 ];
		if ( ! $ctx[ $if_index ]['top'] || ! self::is_statement_start( $tokens, $ctx[ $if_index ]['prev'] ) ) {
			return false;
		}

		// Forwards: define ( 'NAME' , LITERAL ) ; then the closing `}` right away
		// (no extra statements), and no else/elseif branch after it.
		$close = self::sig_token( $tokens, $sig, $k + 7 );
		if ( null === $close || '}' !== $close['id'] ) {
			return false;
		}

		$after = self::sig_token( $tokens, $sig, $k + 8 );
		if ( null !== $after && in_array( $after['id'], [ T_ELSE, T_ELSEIF ], true ) ) {
			return false;
		}

		return true;
	}
}
