<?php
/**
 * Filesystem wrapper: reads, safely writes and deletes files through WP_Filesystem.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Thin wrapper around `WP_Filesystem_Base`.
 *
 * It only ever uses the `direct` method: the feature edits files of the site it
 * runs on, and an FTP/SSH method would need credentials this plugin must never
 * ask for or store. Paths are expected to come from `Debug_This_File_Guard`.
 */
class Debug_This_Filesystem {

	/**
	 * Suffix of the temporary file used by `write_safely()` (the name is `{name}.{random}.dt-tmp`).
	 *
	 * @var string
	 */
	const TEMP_SUFFIX = '.dt-tmp';

	/**
	 * The filesystem object, injected in tests or created lazily.
	 *
	 * @var WP_Filesystem_Base|null
	 */
	private $filesystem;

	/**
	 * Constructor.
	 *
	 * @param WP_Filesystem_Base|null $filesystem Optional filesystem object (used by tests).
	 */
	public function __construct( $filesystem = null ) {
		// Only accept a real filesystem object; anything else falls back to the lazy lookup.
		if ( $filesystem instanceof WP_Filesystem_Base ) {
			$this->filesystem = $filesystem;
		}
	}

	/**
	 * Reads a file.
	 *
	 * @param string $absolute Absolute path, already validated by the file guard.
	 * @return string File contents.
	 * @throws RuntimeException When the file cannot be read.
	 */
	public function read( string $absolute ): string {
		$content = $this->get_filesystem()->get_contents( $absolute );

		// WP_Filesystem returns false on failure; an empty file is a valid empty string.
		if ( false === $content ) {
			throw new RuntimeException( 'The file could not be read.' );
		}

		return (string) $content;
	}

	/**
	 * Writes a file so a crash cannot leave half of it behind.
	 *
	 * The new content goes to `{name}.{random}.dt-tmp` in the same directory (same filesystem,
	 * so the final move is a rename) with the original file's permissions, then the
	 * temp file replaces the target. The temp file is removed on every failure.
	 *
	 * Note: WP_Filesystem_Direct::move() with overwrite deletes the target right
	 * before renaming, so the swap is not a single atomic step. To close that gap the
	 * original content (capped at 1 MB by the file guard) is read first and written
	 * back if the move fails after the target disappeared.
	 *
	 * The temp file sits in the web root next to files such as wp-config.php, so its name
	 * carries random bytes (it cannot be requested by guessing it) and it is created with
	 * umask 0077 (it is never world-readable, even for the moment before the original mode
	 * is applied). Temp files left by an earlier crashed write are removed first.
	 *
	 * Known limit: a newly created file is owned by the PHP user; only the mode is
	 * preserved, not the owner or group.
	 *
	 * @param string $absolute Absolute path, already validated by the file guard.
	 * @param string $content  New file contents.
	 * @return void
	 * @throws RuntimeException When the file cannot be written.
	 */
	public function write_safely( string $absolute, string $content ): void {
		$filesystem = $this->get_filesystem();
		$temp       = $absolute . '.' . bin2hex( random_bytes( 8 ) ) . self::TEMP_SUFFIX;

		// Respect a deliberately read-only file (wp-config.php at 0400/0444 is a common hardening step):
		// move() would delete and replace it with only directory write access. Checked before any temp file.
		if ( file_exists( $absolute ) && ! $filesystem->is_writable( $absolute ) ) {
			throw new RuntimeException( esc_html__( 'The file is read-only; nothing was changed.', 'debug-this' ) );
		}

		// Temp files of an earlier write that crashed would keep the old content (secrets included) in the web root.
		$this->remove_leftovers( $filesystem, $absolute );

		// Keep the original permissions (wp-config.php is often 0600/0640); false means "use the default".
		$mode     = false;
		$original = null;

		if ( is_file( $absolute ) ) {
			clearstatcache( true, $absolute );
			$perms = fileperms( $absolute );
			$mode  = false === $perms ? false : ( $perms & 0777 );

			// Keep the original content in memory so a failed swap can be undone. Fail closed if unreadable.
			$original = $filesystem->get_contents( $absolute );

			if ( false === $original ) {
				throw new RuntimeException( 'The current file could not be read, nothing was changed.' );
			}
		}

		// Step 1: write the temp file next to the target.
		if ( ! $this->put_private( $filesystem, $temp, $content, $mode ) ) {
			$this->discard_temp( $filesystem, $temp );

			throw new RuntimeException( 'The temporary file could not be written.' );
		}

		// Step 2: replace the target with the temp file.
		if ( ! $filesystem->move( $temp, $absolute, true ) ) {
			$this->discard_temp( $filesystem, $temp );

			// Core may have deleted the target before failing: put the original back so it is never lost.
			if ( null !== $original && ! file_exists( $absolute ) ) {
				$restored = $filesystem->put_contents( $absolute, $original, $mode );

				// The target was deleted and rewritten (or is now missing): drop any compiled copy either way.
				$this->invalidate_opcache( $absolute );

				if ( $restored ) {
					throw new RuntimeException( 'The file could not be replaced; the original content was restored.' );
				}

				// Both the swap and the restore failed: say so plainly so the user restores by hand.
				throw new RuntimeException( 'The file could not be replaced and is now missing; restore it from the stored version.' );
			}

			throw new RuntimeException( 'The file could not be replaced.' );
		}

		// The new content is on disk: make sure the next request (the site check) compiles it.
		$this->invalidate_opcache( $absolute );
	}

	/**
	 * Deletes a file (used to remove a file a failed save just created).
	 *
	 * A file that is already gone counts as deleted.
	 *
	 * @param string $absolute Absolute path, already validated by the file guard.
	 * @return void
	 * @throws RuntimeException When the file cannot be deleted.
	 */
	public function delete( string $absolute ): void {
		// Nothing to do when the file does not exist (and no dangling link is left).
		if ( ! file_exists( $absolute ) && ! is_link( $absolute ) ) {
			return;
		}

		// Type 'f' makes WP_Filesystem treat the path as a file, never as a directory to empty.
		if ( ! $this->get_filesystem()->delete( $absolute, false, 'f' ) ) {
			throw new RuntimeException( 'The file could not be deleted.' );
		}

		// A deleted PHP file must not keep running from the opcode cache.
		$this->invalidate_opcache( $absolute );
	}

	/**
	 * Removes the temp file after a failed write, falling back to a native unlink.
	 *
	 * @param WP_Filesystem_Base $filesystem Filesystem object.
	 * @param string             $temp       Temp file path.
	 * @return void
	 */
	private function discard_temp( $filesystem, string $temp ): void {
		// Ignore the result: this is best-effort cleanup while another error is being reported.
		$filesystem->delete( $temp, false, 'f' );

		// Last resort so no temp file is ever left behind (it may hold secrets such as DB credentials).
		if ( file_exists( $temp ) || is_link( $temp ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- WP is not guaranteed loaded; last-resort cleanup.
			unlink( $temp );
		}
	}

	/**
	 * Returns the `direct` filesystem object, initialising it on first use.
	 *
	 * @return WP_Filesystem_Base
	 * @throws RuntimeException When the direct method is not available.
	 */
	private function get_filesystem() {
		global $wp_filesystem;

		// Injected (tests) or already resolved on a previous call.
		if ( $this->filesystem instanceof WP_Filesystem_Base ) {
			return $this->filesystem;
		}

		// WP_Filesystem() lives in an admin include that is not loaded on front-end/API requests.
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		// Force `direct` (late priority beats FS_METHOD and other filters), then remove the override.
		$force_direct = static function () {
			return 'direct';
		};

		add_filter( 'filesystem_method', $force_direct, PHP_INT_MAX );
		$ready = WP_Filesystem( false, false, true );
		remove_filter( 'filesystem_method', $force_direct, PHP_INT_MAX );

		// Fail closed unless we really got the direct method.
		if ( ! $ready || ! ( $wp_filesystem instanceof WP_Filesystem_Base ) || 'direct' !== $wp_filesystem->method ) {
			throw new RuntimeException( 'The direct filesystem method is not available.' );
		}

		$this->filesystem = $wp_filesystem;

		return $this->filesystem;
	}

	/**
	 * Drops the compiled copy of a PHP file from the opcode cache (best effort, never throws).
	 *
	 * Why: the service runs its site check over a loopback request milliseconds after the
	 * write. With opcache's default `revalidate_freq=2` (or `validate_timestamps=0`) that
	 * request would still run the OLD compiled wp-config.php, so a broken file could be
	 * marked `working` and a rollback could keep serving the broken one. Invalidating
	 * forces the next request to compile what is really on disk.
	 *
	 * Best effort: when opcache is missing, disabled or locked by `opcache.restrict_api`,
	 * nothing happens and the write result stands. Only `.php` files are compiled, so
	 * `.htaccess` and ini files are skipped.
	 *
	 * @param string $absolute Absolute path of the file just written, restored or deleted.
	 * @return void
	 */
	private function invalidate_opcache( string $absolute ): void {
		// Only PHP files live in the opcode cache.
		if ( '.php' !== strtolower( substr( $absolute, -4 ) ) ) {
			return;
		}

		try {
			// Preferred: core's helper (wp-admin/includes/file.php, loaded with WP_Filesystem() in
			// get_filesystem()); it already handles restrict_api and the wp_opcache_invalidate_file filter.
			if ( function_exists( 'wp_opcache_invalidate' ) ) {
				wp_opcache_invalidate( $absolute, true );
				return;
			}

			// Fallback without core's helper: skip when opcache is off or the API is restricted to
			// another path, which would otherwise raise a warning instead of invalidating.
			if ( ! function_exists( 'opcache_invalidate' ) || ! filter_var( ini_get( 'opcache.enable' ), FILTER_VALIDATE_BOOLEAN ) ) {
				return;
			}

			$restrict = (string) ini_get( 'opcache.restrict_api' );

			if ( '' !== $restrict && 0 !== stripos( __FILE__, $restrict ) ) {
				return;
			}

			opcache_invalidate( $absolute, true );
		} catch ( Throwable $e ) {
			// A cache problem (for example a throwing filter callback) must never turn a
			// completed write into an error: the file on disk is already correct.
			return;
		}
	}

	/**
	 * Writes a file that nobody but the PHP user can read, then applies the wanted mode.
	 *
	 * WP_Filesystem_Direct sets the mode only after it has written the content, so the file would
	 * exist with the default umask (usually 0644) for a moment. The umask is tightened around the call.
	 *
	 * @param WP_Filesystem_Base $filesystem Filesystem object.
	 * @param string             $path       File to write.
	 * @param string             $content    Contents.
	 * @param int|false          $mode       Final mode, or false for the default.
	 * @return bool Whether the file was written.
	 */
	private function put_private( $filesystem, string $path, string $content, $mode ): bool {
		$previous = umask( 0077 );

		try {
			return (bool) $filesystem->put_contents( $path, $content, $mode );
		} finally {
			umask( $previous );
		}
	}

	/**
	 * Deletes the temp files that an earlier crashed write left next to a target.
	 *
	 * Only names of the form `{target name}.{16 hex characters}.dt-tmp` are touched. Callers hold the
	 * versions lock while writing, so no running write owns one of these.
	 *
	 * @param WP_Filesystem_Base $filesystem Filesystem object.
	 * @param string             $absolute   Absolute path of the target file.
	 * @return void
	 */
	private function remove_leftovers( $filesystem, string $absolute ): void {
		$dir     = dirname( $absolute );
		$entries = is_dir( $dir ) ? scandir( $dir ) : false;

		if ( false === $entries ) {
			return;
		}

		// The pattern is built from the target's own name, quoted, so no other file can match.
		$pattern = '/^' . preg_quote( basename( $absolute ), '/' ) . '\.[a-f0-9]{16}' . preg_quote( self::TEMP_SUFFIX, '/' ) . '$/D';

		foreach ( $entries as $entry ) {
			if ( 1 === preg_match( $pattern, $entry ) ) {
				$filesystem->delete( $dir . '/' . $entry, false, 'f' );
			}
		}
	}
}
