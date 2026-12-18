<?php
/**
 * Registry and validation of the settings shown on the Configurations tab.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Static, pure settings registry (no filesystem, no database, no WordPress calls except `__()`).
 *
 * It answers three questions for the Configurations tab:
 * 1. Which settings exist per file, with label, type and help text (`all()`).
 * 2. Is a submitted raw value valid for a type, and what is its clean value (`validate()`).
 * 3. Which submitted values really changed, so only those are written (`changed()`).
 *
 * Why a whitelist registry: the form posts names and values chosen by the browser.
 * Anything not listed here is never trusted, so it can never reach the file editors.
 *
 * The validated values are shaped for the editors that run later:
 * - `Debug_This_Wpconfig_Editor::format_value()` accepts real bools, non-negative PHP ints
 *   and strings matching `^\d+[KMG]$`. So `int` returns a PHP int (never the string '30').
 * - `Debug_This_Ini_Editor::apply()` takes strings. Ini settings use the `memory` type
 *   (a normalised string) or the `int` type; the caller casts an int to string for it.
 *
 * This class never calls the editors and the editors never call this class.
 */
class Debug_This_Config_Settings {

	/**
	 * Returns the registry of every setting, grouped by file key.
	 *
	 * Shape: `file_key => [ name => [ 'label' => string, 'type' => string, 'help' => string ] ]`
	 * where the file key is `wp-config`, `htaccess` or `ini` and the type is
	 * `bool`, `memory`, `int`, `int_or_false`, `token` or `core_updates`. Setting names are unique across
	 * the three files, which `changed()` relies on.
	 *
	 * @return array<string, array<string, array{label: string, type: string, help: string}>>
	 */
	public static function all(): array {
		$registry = [
			// Constants written as define( 'NAME', ... ); in wp-config.php.
			'wp-config' => [
				'WP_DEBUG'                   => [
					'label' => __( 'Debug mode', 'debug-this' ),
					'type'  => 'bool',
					'help'  => __( 'Turns on PHP error reporting inside WordPress.', 'debug-this' ),
				],
				'WP_DEBUG_LOG'               => [
					'label' => __( 'Log errors to a file', 'debug-this' ),
					'type'  => 'bool',
					'help'  => __( 'Writes errors to wp-content/debug.log (needs debug mode).', 'debug-this' ),
				],
				'WP_DEBUG_DISPLAY'           => [
					'label' => __( 'Show errors on screen', 'debug-this' ),
					'type'  => 'bool',
					'help'  => __( 'Prints errors in the page output, which shows file paths to every visitor. Keep it off on live sites.', 'debug-this' ),
				],
				'SCRIPT_DEBUG'               => [
					'label' => __( 'Use unminified scripts and styles', 'debug-this' ),
					'type'  => 'bool',
					'help'  => __( 'Makes WordPress load the development versions of its core CSS and JS.', 'debug-this' ),
				],
				'SAVEQUERIES'                => [
					'label' => __( 'Save database queries', 'debug-this' ),
					'type'  => 'bool',
					'help'  => __( 'Keeps every query and its timing in memory for debugging. Slows the site down.', 'debug-this' ),
				],
				'CONCATENATE_SCRIPTS'        => [
					'label' => __( 'Concatenate admin scripts', 'debug-this' ),
					'type'  => 'bool',
					'help'  => __( 'Combines admin scripts and styles into fewer requests.', 'debug-this' ),
				],
				'WP_CACHE'                   => [
					'label' => __( 'Enable page cache support', 'debug-this' ),
					'type'  => 'bool',
					'help'  => __( 'Tells WordPress to load wp-content/advanced-cache.php. Cache plugins set this.', 'debug-this' ),
				],
				'DISALLOW_FILE_EDIT'         => [
					'label' => __( 'Disable the theme and plugin code editor', 'debug-this' ),
					'type'  => 'bool',
					'help'  => __( 'Hides the file editors in the admin area. Keep it on: with it off, anyone who takes over an administrator account can run their own PHP code from the dashboard.', 'debug-this' ),
				],
				'DISALLOW_FILE_MODS'         => [
					'label' => __( 'Disable plugin, theme and core installs and updates', 'debug-this' ),
					'type'  => 'bool',
					'help'  => __( 'Blocks every file change made from the admin area, including updates. With it off, anyone who takes over an administrator account can install plugins.', 'debug-this' ),
				],
				'FORCE_SSL_ADMIN'            => [
					'label' => __( 'Force HTTPS in the admin area', 'debug-this' ),
					'type'  => 'bool',
					'help'  => __( 'Redirects login and admin requests to https. Make sure HTTPS works first.', 'debug-this' ),
				],
				'AUTOMATIC_UPDATER_DISABLED' => [
					'label' => __( 'Disable automatic updates', 'debug-this' ),
					'type'  => 'bool',
					'help'  => __( 'Stops WordPress from updating itself, plugins and themes in the background.', 'debug-this' ),
				],
				// Bool constant: true stops WordPress from spawning wp-cron.php on page loads (use a server cron instead).
				'DISABLE_WP_CRON'            => [
					'label' => __( 'Disable WP-Cron', 'debug-this' ),
					'type'  => 'bool',
					'help'  => __( 'Stops WordPress from running scheduled tasks on page loads. Set up a real server cron job to call wp-cron.php, or scheduled tasks will not run.', 'debug-this' ),
				],
				'WP_MEMORY_LIMIT'            => [
					'label' => __( 'Memory limit', 'debug-this' ),
					'type'  => 'memory',
					'help'  => __( 'Memory for a normal request, for example 256M.', 'debug-this' ),
				],
				'WP_MAX_MEMORY_LIMIT'        => [
					'label' => __( 'Admin memory limit', 'debug-this' ),
					'type'  => 'memory',
					'help'  => __( 'Memory for admin and heavy tasks, for example 512M.', 'debug-this' ),
				],
				'WP_POST_REVISIONS'          => [
					'label' => __( 'Post revisions', 'debug-this' ),
					'type'  => 'int_or_false',
					'help'  => __( 'How many revisions to keep per post, or false to disable revisions.', 'debug-this' ),
				],
				'AUTOSAVE_INTERVAL'          => [
					'label' => __( 'Autosave interval (seconds)', 'debug-this' ),
					'type'  => 'int',
					'help'  => __( 'Seconds between editor autosaves.', 'debug-this' ),
				],
				'EMPTY_TRASH_DAYS'           => [
					'label' => __( 'Empty trash after (days)', 'debug-this' ),
					'type'  => 'int',
					'help'  => __( 'Days before trashed items are deleted. 0 deletes immediately.', 'debug-this' ),
				],
				// Three-state constant: true = all core updates, false = none, 'minor' = minor and security releases only.
				'WP_AUTO_UPDATE_CORE'        => [
					'label' => __( 'Automatic core updates', 'debug-this' ),
					'type'  => 'core_updates',
					'help'  => __( 'Type true (all updates, including major versions), minor (minor and security releases only) or false (no automatic core updates). Has no effect while "Disable automatic updates" is on.', 'debug-this' ),
				],
			],
			// Switches inside the "Debug This" block of .htaccess.
			'htaccess'  => [
				'block_debug_log' => [
					'label' => __( 'Block public access to debug.log', 'debug-this' ),
					'type'  => 'bool',
					'help'  => __( 'Stops visitors from downloading the debug log through the web server.', 'debug-this' ),
				],
				'no_indexes'      => [
					'label' => __( 'Disable directory browsing', 'debug-this' ),
					'type'  => 'bool',
					'help'  => __( 'Stops the server from listing the files of folders that have no index file.', 'debug-this' ),
				],
			],
			// Directives of the per-site PHP ini file (php.ini or .user.ini).
			'ini'       => [
				'memory_limit'        => [
					'label' => __( 'PHP memory limit', 'debug-this' ),
					'type'  => 'memory',
					'help'  => __( 'Maximum memory a script may use, for example 256M.', 'debug-this' ),
				],
				'upload_max_filesize' => [
					'label' => __( 'Maximum upload file size', 'debug-this' ),
					'type'  => 'memory',
					'help'  => __( 'Largest single upload, for example 64M.', 'debug-this' ),
				],
				'post_max_size'       => [
					'label' => __( 'Maximum POST size', 'debug-this' ),
					'type'  => 'memory',
					'help'  => __( 'Largest request body. Keep it at or above the upload size, for example 64M.', 'debug-this' ),
				],
				'max_execution_time'  => [
					'label' => __( 'Maximum execution time (seconds)', 'debug-this' ),
					'type'  => 'int',
					'help'  => __( 'Seconds a script may run before PHP stops it.', 'debug-this' ),
				],
				'max_input_vars'      => [
					'label' => __( 'Maximum input variables', 'debug-this' ),
					'type'  => 'int',
					'help'  => __( 'How many form fields PHP accepts per request.', 'debug-this' ),
				],
			],
		];

		// Other plugins may add wp-config constants (additions only). The guard keeps this class usable
		// in unit tests that run without WordPress loaded.
		if ( function_exists( 'apply_filters' ) ) {
			$registry['wp-config'] = self::merge_extra_settings(
				$registry['wp-config'],
				apply_filters( 'debug_this_wpconfig_settings', [] )
			);
		}

		return $registry;
	}

	/**
	 * Validates one raw submitted value for a setting type.
	 *
	 * Result shape: `[ 'ok' => bool, 'value' => mixed ]`. When `ok` is false, `value` is null.
	 *
	 * Rules per type (surrounding whitespace is trimmed first, then the whole string must match):
	 * - `bool`: always ok. The value is true only for `true`, `1`, `'1'` or `'on'` (case-insensitive);
	 *   anything else, including an absent field (null), is false. An HTML checkbox sends `1` only
	 *   when it is checked, so "not sent" means "unchecked".
	 * - `memory`: `^\d+[KMG]$`, case-insensitive. Returns the upper-case string ('256m' becomes '256M').
	 *   Bare digits, negative numbers, `-1`, empty and text are rejected.
	 * - `int`: `^\d{1,9}$`. Returns a PHP int (never a string), so wp-config.php gets `30`, not `'30'`.
	 *   Negative, empty, decimals and values over 9 digits are rejected.
	 * - `int_or_false`: the same as `int`, plus the literal `false` (a bool false or the string
	 *   'false' in any letter case, so 'FALSE' works). Returns the PHP int or the bool false.
	 * - `core_updates`: exactly `true`, `false` or `minor` (any letter case) or a real bool. Returns a
	 *   bool for the first two and the string 'minor' for the third. Everything else is rejected.
	 * - Any other type: not ok.
	 *
	 * @param string $type Setting type: bool, memory, int, int_or_false, token or core_updates.
	 * @param mixed  $raw  Raw value, usually a string from the request (already unslashed).
	 * @return array{ok: bool, value: mixed}
	 */
	public static function validate( string $type, $raw ): array {
		// Bool: never invalid, the only question is whether the box was checked.
		if ( 'bool' === $type ) {
			// Strict compare for real values, lower-cased string compare for 'on' / '1'.
			$checked = ( true === $raw || 1 === $raw || ( is_string( $raw ) && in_array( strtolower( trim( $raw ) ), [ '1', 'on' ], true ) ) );

			return [
				'ok'    => true,
				'value' => $checked,
			];
		}

		// The bool false is a legal value only for int_or_false (WP_POST_REVISIONS).
		if ( 'int_or_false' === $type && false === $raw ) {
			return [
				'ok'    => true,
				'value' => false,
			];
		}

		// A real bool is legal for core_updates (the file holds `true` or `false` as a literal).
		if ( 'core_updates' === $type && is_bool( $raw ) ) {
			return [
				'ok'    => true,
				'value' => $raw,
			];
		}

		// Every other type works on plain text; arrays, null, floats and objects are refused.
		if ( is_int( $raw ) ) {
			$text = (string) $raw;
		} elseif ( is_string( $raw ) ) {
			$text = trim( $raw );
		} else {
			return self::invalid();
		}

		if ( 'memory' === $type ) {
			// trim() already removed edge whitespace; \A...\z anchors the whole string so no inner newline or
			// trailing text can slip through. \d is ASCII-only without the /u flag.
			if ( 1 === preg_match( '/\A\d+[KMG]\z/i', $text ) ) {
				return [
					'ok'    => true,
					'value' => strtoupper( $text ),
				];
			}

			return self::invalid();
		}

		// Token: a secret-like string (letters, digits, "-" and "_", 16 to 64 characters). The strict
		// whitelist is what makes it safe to write into wp-config.php inside single quotes.
		if ( 'token' === $type ) {
			if ( 1 === preg_match( '/\A[A-Za-z0-9_-]{16,64}\z/', $text ) ) {
				return [
					'ok'    => true,
					'value' => $text,
				];
			}

			return self::invalid();
		}

		// Core updates: a closed list of three words, matched in full and case-insensitively. 'true' and
		// 'false' become real bools, 'minor' stays the string WordPress expects. Nothing else is accepted.
		if ( 'core_updates' === $type ) {
			$word = strtolower( $text );

			if ( 'true' === $word || 'false' === $word ) {
				return [
					'ok'    => true,
					'value' => ( 'true' === $word ),
				];
			}

			if ( 'minor' === $word ) {
				return [
					'ok'    => true,
					'value' => 'minor',
				];
			}

			return self::invalid();
		}

		if ( 'int' === $type || 'int_or_false' === $type ) {
			// 'false' is the only text that is not digits, and only int_or_false allows it.
			if ( 'int_or_false' === $type && 'false' === strtolower( $text ) ) {
				return [
					'ok'    => true,
					'value' => false,
				];
			}

			// At most 9 digits keeps the value far below PHP_INT_MAX and below sane ini limits.
			if ( 1 === preg_match( '/\A\d{1,9}\z/', $text ) ) {
				return [
					'ok'    => true,
					'value' => (int) $text,
				];
			}

			return self::invalid();
		}

		// Unknown type: fail closed.
		return self::invalid();
	}

	/**
	 * Works out which submitted settings really changed.
	 *
	 * Inputs:
	 * - `$current`: `name => current value` for the settings the caller shows as editable. The
	 *   caller must leave out read-only settings (for example a constant defined in a way that cannot
	 *   be edited). Only names present here can be returned: the section's names act as the whitelist,
	 *   so an extra or unknown submitted name is ignored. Values may be bool, int, string or null (not
	 *   set in the file). A null bool counts as false, so an unchecked box on a constant that is not
	 *   defined is not a change and nothing gets written.
	 * - `$submitted`: `name => raw value` as posted. An absent bool means unchecked. An absent
	 *   non-bool is skipped (left untouched). A blank non-bool field whose current value is
	 *   null or empty is also skipped, so an empty "not set" input is not reported as an error.
	 *
	 * Return shape: `[ 'changed' => array<string, mixed>, 'errors' => array<string, string> ]`.
	 * - `changed`: `name => validated value`, only where the validated value differs (strict
	 *   compare) from the current value. Values keep the validated types (bool, PHP int, upper-case
	 *   string, bool false), ready for the editors. Nothing in `changed` is invalid.
	 * - `errors`: `name => translated message` for every submitted value that failed validation.
	 *   Those names are never in `changed`. The caller must stop and show the errors, not save.
	 *
	 * A non-bool field whose submitted text equals the current text (both scalar, trimmed, current not
	 * null or bool) is skipped before validation: no change and no error, even when the value is outside
	 * the strict rules (for example `memory_limit` `-1`), so it cannot block saving other settings.
	 * A current string or number is otherwise validated the same way as a submitted one before comparing,
	 * so '256m' in the file and '256M' in the form are not seen as a change.
	 *
	 * @param array<string, mixed> $current   Current values by setting name.
	 * @param array<string, mixed> $submitted Raw submitted values by setting name.
	 * @return array{changed: array<string, mixed>, errors: array<string, string>}
	 */
	public static function changed( array $current, array $submitted ): array {
		$changed = [];
		$errors  = [];

		// Flatten the registry to name => [ type, label ]; names are unique across the files.
		$known = [];
		foreach ( self::all() as $settings ) {
			foreach ( $settings as $name => $setting ) {
				$known[ $name ] = $setting;
			}
		}

		foreach ( $current as $name => $current_value ) {
			$name = (string) $name;

			// Not in the registry: never trust it.
			if ( ! isset( $known[ $name ] ) ) {
				continue;
			}

			$type          = $known[ $name ]['type'];
			$was_sent      = array_key_exists( $name, $submitted );
			$normalised    = self::normalise_current( $type, $current_value );
			$raw_submitted = $was_sent ? $submitted[ $name ] : null;

			// Non-bool fields that were not sent are untouched.
			if ( 'bool' !== $type ) {
				if ( ! $was_sent ) {
					continue;
				}

				// A blank input for a setting that is not set (or empty) is "no change", not an error.
				if ( is_string( $raw_submitted ) && '' === trim( $raw_submitted ) && ( null === $current_value || '' === $current_value ) ) {
					continue;
				}
			}

			// An untouched value is "no change", valid or not. A file may legally hold values outside our
			// strict rules (memory_limit -1, 8388608 bytes, 10+ digits); validating them would block the
			// whole section. Only plain scalars are compared as trimmed text, so int 30 equals '30'.
			// A bool current (for example WP_POST_REVISIONS false) is excluded: (string) false is '',
			// which would wrongly match a blanked field, so it goes through validate() as before.
			if (
				'bool' !== $type
				&& null !== $current_value
				&& ! is_bool( $current_value )
				&& is_scalar( $current_value )
				&& is_scalar( $raw_submitted )
				&& trim( (string) $raw_submitted ) === trim( (string) $current_value )
			) {
				continue;
			}

			// A bool current (WP_POST_REVISIONS true/false) is shown in the form as the text 'true'/'false'.
			// Sent back unchanged it is "no change": `true` is legal in wp-config.php but fails our strict
			// int_or_false rule, so validating it would block every save of the section. Blank still errors.
			if (
				'bool' !== $type
				&& is_bool( $current_value )
				&& is_scalar( $raw_submitted )
				&& strtolower( trim( (string) $raw_submitted ) ) === ( $current_value ? 'true' : 'false' )
			) {
				continue;
			}

			$result = self::validate( $type, $raw_submitted );

			if ( ! $result['ok'] ) {
				// Report it; never return it as changed.
				$errors[ $name ] = self::error_message( $type, $known[ $name ]['label'] );
				continue;
			}

			// Strict compare: false !== 0, 30 !== '30'.
			if ( $result['value'] !== $normalised ) {
				$changed[ $name ] = $result['value'];
			}
		}

		return [
			'changed' => $changed,
			'errors'  => $errors,
		];
	}

	/**
	 * Builds the "not ok" validation result.
	 *
	 * @return array{ok: bool, value: null}
	 */
	private static function invalid(): array {
		return [
			'ok'    => false,
			'value' => null,
		];
	}

	/**
	 * Puts a current (file) value in the same shape `validate()` returns, so they compare fairly.
	 *
	 * A null bool becomes false (see `changed()`). A value that is not valid for its type is
	 * returned unchanged, so any valid submitted value counts as a change and replaces it.
	 *
	 * @param string $type    Setting type.
	 * @param mixed  $current Current value read from the file.
	 * @return mixed
	 */
	private static function normalise_current( string $type, $current ) {
		// "Not defined" and "unchecked" mean the same for a switch.
		if ( 'bool' === $type && null === $current ) {
			return false;
		}

		$result = self::validate( $type, $current );

		return $result['ok'] ? $result['value'] : $current;
	}

	/**
	 * Builds the translated message for an invalid value.
	 *
	 * @param string $type  Setting type.
	 * @param string $label Setting label shown to the user.
	 * @return string
	 */
	private static function error_message( string $type, string $label ): string {
		if ( 'memory' === $type ) {
			/* translators: %s: setting label. */
			return sprintf( __( '%s: use digits followed by K, M or G, for example 256M.', 'debug-this' ), $label );
		}

		if ( 'int_or_false' === $type ) {
			/* translators: %s: setting label. */
			return sprintf( __( '%s: use a whole number up to 9 digits, or false.', 'debug-this' ), $label );
		}

		if ( 'token' === $type ) {
			/* translators: %s: setting label. */
			return sprintf( __( '%s: use 16 to 64 characters: letters, digits, "-" and "_".', 'debug-this' ), $label );
		}

		if ( 'core_updates' === $type ) {
			/* translators: %s: setting label. */
			return sprintf( __( '%s: use true, false or minor.', 'debug-this' ), $label );
		}

		/* translators: %s: setting label. */
		return sprintf( __( '%s: use a whole number up to 9 digits.', 'debug-this' ), $label );
	}

	/**
	 * Adds the wp-config constants that other plugins registered, dropping anything malformed.
	 *
	 * Additions only: a name that already exists is never replaced, so a plugin cannot change how a
	 * built-in setting is validated. Each entry needs a plain upper-case constant name, a known type
	 * and text for the label and help. Everything else is ignored (fail closed).
	 *
	 * @param array<string, array{label: string, type: string, help: string}> $base  Built-in wp-config settings.
	 * @param mixed                                                           $extra Value returned by the filter.
	 * @return array<string, array{label: string, type: string, help: string}>
	 */
	private static function merge_extra_settings( array $base, $extra ): array {
		if ( ! is_array( $extra ) ) {
			return $base;
		}

		foreach ( $extra as $name => $setting ) {
			// The name ends up in PHP code (define), so only a plain identifier is accepted.
			if ( ! is_string( $name ) || 1 !== preg_match( '/\A[A-Z][A-Z0-9_]*\z/', $name ) || isset( $base[ $name ] ) ) {
				continue;
			}

			if (
				! is_array( $setting )
				|| ! isset( $setting['label'], $setting['type'], $setting['help'] )
				|| ! is_string( $setting['label'] )
				|| ! is_string( $setting['help'] )
				|| ! in_array( $setting['type'], [ 'bool', 'memory', 'int', 'int_or_false', 'token' ], true )
			) {
				continue;
			}

			$base[ $name ] = [
				'label' => $setting['label'],
				'type'  => $setting['type'],
				'help'  => $setting['help'],
			];
		}

		return $base;
	}
}
