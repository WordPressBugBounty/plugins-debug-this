<?php
/**
 * File guard: decides which files the Configurations and Backups feature may touch.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Static path guard.
 *
 * Every file path that reaches the filesystem (from an admin screen or from a
 * trusted API caller) is first passed through `resolve()`. It defeats `..`
 * traversal and symlink escapes by comparing canonical (`realpath()`) paths, and
 * it only accepts regular files that live inside the WordPress root, plus the
 * `wp-config.php` location core also supports (one level above the root).
 *
 * The WordPress root and the plugin root come from the overridable
 * `get_root()` and `get_plugin_root()` methods, so unit tests can point the
 * guard at a temporary directory (the `ABSPATH` constant cannot be redefined).
 */
class Debug_This_File_Guard {

	/**
	 * Largest file (in bytes) the feature will read or write: 1 MB.
	 *
	 * @var int
	 */
	const MAX_BYTES = 1048576;

	/**
	 * Basenames that may be created when they do not exist yet (`$allow_new`).
	 *
	 * @var string[]
	 */
	const CREATABLE_BASENAMES = [ '.user.ini', 'php.ini', '.htaccess' ];

	/**
	 * Returns the path of wp-config.php, using the same rule as WordPress core.
	 *
	 * Core uses `ABSPATH . 'wp-config.php'` when it exists. Otherwise it accepts
	 * the file one level above the root, but only when no `wp-settings.php` sits
	 * beside it (that would mean the parent folder is another WordPress install,
	 * not a deliberate "config above the web root" setup).
	 *
	 * @return string Absolute path (not canonicalised); the in-root path when neither location exists.
	 */
	public static function get_wp_config_path(): string {
		// Root without a trailing slash, so the joins below are predictable.
		$root       = rtrim( static::get_root(), '/\\' );
		$in_root    = $root . '/wp-config.php';
		$parent_dir = dirname( $root );

		// Core's rule: in-root file wins outright.
		if ( file_exists( $in_root ) ) {
			return $in_root;
		}

		// Parent location: only when the file exists and the parent is not a WP install itself.
		if ( file_exists( $parent_dir . '/wp-config.php' ) && ! file_exists( $parent_dir . '/wp-settings.php' ) ) {
			return $parent_dir . '/wp-config.php';
		}

		// Neither exists: report the conventional location.
		return $in_root;
	}

	/**
	 * Resolves a caller-supplied path to a safe, canonical absolute path.
	 *
	 * Accepts an absolute path or one relative to the WordPress root. Throws when
	 * the target is outside the root (and is not the wp-config.php location),
	 * inside this plugin's folder, not a regular file, or larger than `MAX_BYTES`.
	 *
	 * With `$allow_new` a file that does not exist yet is accepted when its parent
	 * directory is inside the root and its basename is one of `CREATABLE_BASENAMES`.
	 *
	 * This method does not check the current user: callers must do that.
	 *
	 * @param string $path      Absolute or root-relative path.
	 * @param bool   $allow_new Whether a missing `.user.ini`, `php.ini` or `.htaccess` is accepted.
	 * @return string Canonical absolute path.
	 * @throws RuntimeException When the path is not allowed.
	 */
	public static function resolve( string $path, bool $allow_new = false ): string {
		// Empty paths and NUL bytes (classic path-truncation trick) are never valid.
		if ( '' === $path || false !== strpos( $path, "\0" ) ) {
			throw new RuntimeException( 'Invalid file path.' );
		}

		// Canonical root: all containment checks compare real paths on both sides.
		$root = static::get_real_root();

		// Build the candidate: absolute input is used as is, anything else hangs off the root.
		if ( static::is_absolute( $path ) ) {
			$candidate = $path;
		} else {
			$candidate = $root . '/' . ltrim( $path, '/\\' );
		}

		// realpath() collapses `..` and follows symlinks; false means the file does not exist.
		$real = realpath( $candidate );

		if ( false === $real ) {
			// A missing file is only acceptable for the creatable basenames.
			if ( ! $allow_new ) {
				throw new RuntimeException( 'The file does not exist.' );
			}

			$real = static::resolve_new_file( $candidate, $root );
		} else {
			$real = static::normalize( $real );

			// Must be a regular file (realpath already followed symlinks; this rejects directories and devices).
			if ( ! is_file( $real ) ) {
				throw new RuntimeException( 'The path is not a regular file.' );
			}

			// Inside the root, or exactly the wp-config.php location core supports.
			if ( ! static::is_inside( $real, $root ) && ! static::is_wp_config( $real ) ) {
				throw new RuntimeException( 'The file is outside the WordPress root.' );
			}

			// Size cap: the contents are stored in the database and sent to the browser.
			$size = filesize( $real );

			if ( false === $size || $size > static::MAX_BYTES ) {
				throw new RuntimeException( 'The file is larger than the 1 MB limit.' );
			}
		}

		// This plugin's own code is never editable through this feature.
		if ( static::is_inside( $real, static::get_real_plugin_root() ) ) {
			throw new RuntimeException( 'The plugin\'s own folder cannot be managed.' );
		}

		return $real;
	}

	/**
	 * Returns a path relative to the WordPress root, always with `/` separators.
	 *
	 * The wp-config.php that lives one level above the root is returned as
	 * `../wp-config.php`. Anything else outside the root throws.
	 *
	 * @param string $absolute Absolute path (normally the output of `resolve()`).
	 * @return string Root-relative path.
	 * @throws RuntimeException When the path is outside the root and is not the wp-config.php location.
	 */
	public static function relative( string $absolute ): string {
		$root = static::get_real_root();

		// Prefer the canonical form; fall back to the cleaned input for files that do not exist.
		$real     = realpath( $absolute );
		$absolute = static::normalize( false === $real ? $absolute : $real );

		// The usual case: a file below the root.
		if ( 0 === strpos( $absolute, $root . '/' ) ) {
			return substr( $absolute, strlen( $root ) + 1 );
		}

		// The parent-directory wp-config.php gets a fixed, readable key.
		if ( static::is_wp_config( $absolute ) ) {
			return '../wp-config.php';
		}

		throw new RuntimeException( 'The file is outside the WordPress root.' );
	}

	/**
	 * Returns the WordPress root. Overridable so tests can use a temporary directory.
	 *
	 * @return string The raw root path (ABSPATH).
	 */
	protected static function get_root(): string {
		return ABSPATH;
	}

	/**
	 * Returns this plugin's root folder. Overridable for tests.
	 *
	 * Taken from DEBUG_THIS_PATH (defined by the main plugin file), without its trailing slash.
	 *
	 * @return string Plugin root path.
	 */
	protected static function get_plugin_root(): string {
		return rtrim( DEBUG_THIS_PATH, '/\\' );
	}

	/**
	 * Returns the canonical root without a trailing slash.
	 *
	 * @return string Canonical root.
	 * @throws RuntimeException When the root cannot be resolved.
	 */
	protected static function get_real_root(): string {
		$real = realpath( static::get_root() );

		// Fail closed: without a trustworthy root nothing can be validated.
		if ( false === $real ) {
			throw new RuntimeException( 'The WordPress root could not be resolved.' );
		}

		return static::normalize( $real );
	}

	/**
	 * Returns the canonical plugin root without a trailing slash.
	 *
	 * @return string Canonical plugin root.
	 * @throws RuntimeException When the plugin root cannot be resolved.
	 */
	protected static function get_real_plugin_root(): string {
		$real = realpath( static::get_plugin_root() );

		// Fail closed: if the plugin folder is unknown, its protection cannot be guaranteed.
		if ( false === $real ) {
			throw new RuntimeException( 'The plugin folder could not be resolved.' );
		}

		return static::normalize( $real );
	}

	/**
	 * Validates a file that does not exist yet and returns its would-be canonical path.
	 *
	 * @param string $candidate Absolute candidate path (not canonical).
	 * @param string $root      Canonical root.
	 * @return string Canonical parent directory plus the basename.
	 * @throws RuntimeException When the file may not be created.
	 */
	protected static function resolve_new_file( string $candidate, string $root ): string {
		$basename = basename( $candidate );

		// Only the known config files may be created; strict comparison, no case folding.
		if ( ! in_array( $basename, static::CREATABLE_BASENAMES, true ) ) {
			throw new RuntimeException( 'The file does not exist.' );
		}

		// A dangling symlink looks "missing" to realpath(); creating through it would escape the root.
		if ( is_link( $candidate ) ) {
			throw new RuntimeException( 'The path is a broken symlink.' );
		}

		// The parent must exist; realpath() also resolves symlinks and `..` in the directory part.
		$parent = realpath( dirname( $candidate ) );

		if ( false === $parent ) {
			throw new RuntimeException( 'The parent directory does not exist.' );
		}

		$parent = static::normalize( $parent );

		// The parent directory must be the root or below it.
		if ( ! static::is_inside( $parent, $root ) ) {
			throw new RuntimeException( 'The file is outside the WordPress root.' );
		}

		return $parent . '/' . $basename;
	}

	/**
	 * Whether a canonical path equals the wp-config.php location core supports.
	 *
	 * @param string $real Canonical, normalised path.
	 * @return bool
	 */
	protected static function is_wp_config( string $real ): bool {
		$config = realpath( static::get_wp_config_path() );

		// A non-existent wp-config.php can never match.
		if ( false === $config ) {
			return false;
		}

		return static::normalize( $config ) === $real;
	}

	/**
	 * Whether `$path` is `$dir` itself or lives below it (both canonical, normalised).
	 *
	 * The trailing slash on both sides stops `/var/www-evil` matching `/var/www`.
	 * On case-insensitive filesystems (macOS, Windows) `realpath()` does not fix the
	 * case of what the caller typed, so both sides are lower-cased there; otherwise
	 * `PLUGINS/DEBUG-THIS/x.php` would slip past the plugin-folder protection.
	 *
	 * @param string $path Canonical path.
	 * @param string $dir  Canonical directory without trailing slash.
	 * @return bool
	 */
	protected static function is_inside( string $path, string $dir ): bool {
		$path = $path . '/';
		$dir  = $dir . '/';

		// Fold case only when the volume holding $dir ignores it, so Linux keeps exact matching.
		if ( static::is_case_insensitive( $dir ) ) {
			$path = static::fold_case( $path );
			$dir  = static::fold_case( $dir );
		}

		return 0 === strpos( $path, $dir );
	}

	/**
	 * Whether the filesystem holding an existing directory ignores letter case.
	 *
	 * Probe: the same path with its case changed still exists only on a
	 * case-insensitive volume. Costs one stat per call, no caching so tests and
	 * mixed mounts stay correct.
	 *
	 * @param string $dir Existing directory path.
	 * @return bool
	 */
	protected static function is_case_insensitive( string $dir ): bool {
		// Upper-case the path (or lower-case it when it is already upper-case) to get a different spelling.
		$changed = static::fold_case( $dir ) === $dir ? strtoupper( $dir ) : static::fold_case( $dir );

		// Paths without letters cannot be probed; treat them as case-sensitive.
		if ( $changed === $dir ) {
			return false;
		}

		return file_exists( $changed );
	}

	/**
	 * Lower-cases a path for comparison (multibyte-aware when available).
	 *
	 * @param string $path Path to fold.
	 * @return string
	 */
	protected static function fold_case( string $path ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $path, 'UTF-8' ) : strtolower( $path );
	}

	/**
	 * Whether a path is absolute (Unix `/...` or a Windows drive / UNC path).
	 *
	 * @param string $path Path to test.
	 * @return bool
	 */
	protected static function is_absolute( string $path ): bool {
		return 1 === preg_match( '#^(/|\\\\|[A-Za-z]:[/\\\\])#', $path );
	}

	/**
	 * Normalises separators: backslashes to `/`, duplicate slashes collapsed, no trailing slash.
	 *
	 * @param string $path Path to clean.
	 * @return string
	 */
	protected static function normalize( string $path ): string {
		$path = str_replace( '\\', '/', $path );
		$path = (string) preg_replace( '#/+#', '/', $path );

		// Keep a lone "/" intact, strip the trailing slash otherwise.
		return '/' === $path ? $path : rtrim( $path, '/' );
	}
}
