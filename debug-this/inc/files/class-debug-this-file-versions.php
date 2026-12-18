<?php
/**
 * File versions service: saves managed files, verifies the site and rolls back.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Public API for writing and versioning `wp-config.php`, `.htaccess` and PHP ini files.
 *
 * Shared with Debug Pro and Autonomous WP. Every write goes through `save()`:
 * guard → lock → PHP checks → pre-check → baseline → store `pending` → safe write →
 * post-check → decide (keep, roll back, or keep `pending`). `restore()` runs the
 * same flow with the content of an older version, so a restore can be undone.
 *
 * SECURITY: this class does NOT check the current user. It is meant for trusted
 * server-side callers (Autonomous WP may run without a logged-in user). Every admin
 * screen, AJAX or REST handler that reaches it MUST check `manage_options` (and
 * `is_super_admin()` on multisite for writes) and a nonce itself. Paths are always
 * passed through `Debug_This_File_Guard::resolve()` before anything else.
 *
 * Lock: one global lock row (`debug_this_file_lock`) taken and replaced atomically
 * through `Debug_This_Option_Lock` (INSERT IGNORE / compare-and-swap UPDATE), which
 * replaces the plan's `add_option()` wording. The value is `{token}:{unix time}`; it
 * is refreshed right before each site check, before the write and before a
 * rollback, and counts as abandoned 60 s after its last refresh. Accepted limit: a
 * single post-check or rollback that itself takes more than 60 s can let another
 * save take the lock over while this one is still rolling back.
 *
 * Guard scope: `list_versions()` and `restore()` resolve the path through the guard,
 * so the history of a file that no longer exists and cannot be created (a deleted
 * `wp-config.php`) is not listed or restorable through this API; `list_files()` and
 * `get_version()` still return it.
 *
 * Collaborators (store, guard, filesystem, verifier, lock, clock, existence check)
 * are injectable through the constructor so the flow can be unit tested without
 * WordPress. Store, guard and verifier may be a class name (static methods, the
 * production default) or an object exposing the same method names.
 *
 * Messages are plain text (callers escape on output) and only ever contain the
 * root-relative file path, never file contents or absolute paths.
 */
class Debug_This_File_Versions {

	/**
	 * Option holding the global file-write lock.
	 *
	 * @var string
	 */
	const LOCK_OPTION = 'debug_this_file_lock';

	/**
	 * Seconds after the last refresh at which a lock counts as abandoned.
	 *
	 * @var int
	 */
	const LOCK_TTL = 60;

	/**
	 * Note stored on a baseline version (data, so not translated).
	 *
	 * @var string
	 */
	const NOTE_BASELINE = 'baseline: content found on disk before this change';

	/**
	 * Note stored on a version that broke the site and was rolled back.
	 *
	 * @var string
	 */
	const NOTE_AUTO_RESTORED = 'auto-restored after failed site check';

	/**
	 * Note stored when the site was failing before the change too.
	 *
	 * @var string
	 */
	const NOTE_ALREADY_FAILING = 'site was already failing before this change';

	/**
	 * Note stored when the site check failed and the automatic restore failed as well.
	 *
	 * @var string
	 */
	const NOTE_RESTORE_FAILED = 'site check failed; automatic restore failed';

	/**
	 * Note stored when the new content could not be written to disk.
	 *
	 * @var string
	 */
	const NOTE_NOT_WRITTEN = 'the file could not be written';

	/**
	 * Note stored when the lock was lost before the write (nothing written).
	 *
	 * @var string
	 */
	const NOTE_LOCK_LOST = 'not written: the file lock expired';

	/**
	 * Shared instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Versions store: class name or object with the store's method names.
	 *
	 * @var string|object
	 */
	private $store;

	/**
	 * Path guard: class name or object with `resolve()` and `relative()`.
	 *
	 * @var string|object
	 */
	private $guard;

	/**
	 * Filesystem wrapper with `read()`, `write_safely()` and `delete()`.
	 *
	 * @var object
	 */
	private $filesystem;

	/**
	 * Site verifier: class name or object with `check()`.
	 *
	 * @var string|object
	 */
	private $verifier;

	/**
	 * Lock storage with `read()`, `insert()`, `swap()` and `delete_if()`.
	 *
	 * @var object
	 */
	private $lock;

	/**
	 * Returns the current Unix time.
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Tells whether a path exists on disk.
	 *
	 * @var callable
	 */
	private $exists;

	/**
	 * Whether the current save already wrote the file (picks the right error message).
	 *
	 * @var bool
	 */
	private $written = false;

	/**
	 * Id of the version the current save wrote to disk, 0 before the write.
	 *
	 * Passed with the "unexpected error after the write" result, so the tabs can tell that
	 * the file may have changed (an `error` with version id 0 means nothing was written).
	 *
	 * @var int
	 */
	private $written_version_id = 0;

	/**
	 * Builds the service.
	 *
	 * @param array $collaborators Optional overrides (tests): `store`, `guard`, `filesystem`,
	 *                             `verifier`, `lock` (class names or objects), `clock` and
	 *                             `exists` (callables).
	 */
	public function __construct( array $collaborators = [] ) {
		$this->store      = $collaborators['store'] ?? Debug_This_Versions_Store::class;
		$this->guard      = $collaborators['guard'] ?? Debug_This_File_Guard::class;
		$this->filesystem = $collaborators['filesystem'] ?? new Debug_This_Filesystem();
		$this->verifier   = $collaborators['verifier'] ?? Debug_This_Site_Verifier::class;
		$this->lock       = $collaborators['lock'] ?? new Debug_This_Option_Lock( self::LOCK_OPTION );
		$this->clock      = $collaborators['clock'] ?? 'time';
		$this->exists     = $collaborators['exists'] ?? 'file_exists';
	}

	/**
	 * Returns the shared instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Replaces the shared instance (tests inject one with fake collaborators; null resets).
	 *
	 * @param self|null $instance Instance to share, or null to rebuild the default on next use.
	 * @return void
	 */
	public static function set_instance( ?self $instance ): void {
		self::$instance = $instance;
	}

	/**
	 * Saves new content to a managed file, verifies the site and rolls back on breakage.
	 *
	 * Never throws: every failure is returned as an `error` result.
	 *
	 * No-op rule: when the file already holds exactly `$content` AND that content is the
	 * newest `working` version (same hash), nothing is checked, stored or written, and a
	 * `working` result for that version is returned.
	 *
	 * @param string $path    Absolute or root-relative path of the file.
	 * @param string $content Full new content.
	 * @param array  $options `source` (allow-listed, unknown → `other`), `verify` (default true),
	 *                        `note` (short text), `user_id` (default the current user),
	 *                        `expected_hash` (sha256 of the file content the new content was built from;
	 *                        when set and the file on disk differs, nothing is written).
	 * @return Debug_This_Save_Result
	 */
	public function save( string $path, string $content, array $options = [] ): Debug_This_Save_Result {
		$this->written            = false;
		$this->written_version_id = 0;

		// 1. The path goes through the guard before anything else; a refused path never takes the lock.
		try {
			$absolute = $this->resolve_path( $path );
		} catch ( Throwable $e ) {
			// The guard only throws fixed English sentences without paths, safe to show.
			$reason = $e instanceof RuntimeException ? $e->getMessage() : '';

			/* translators: %s: reason given by the path guard. */
			return $this->error( 0, trim( sprintf( __( 'This file cannot be managed. %s', 'debug-this' ), $reason ) ) );
		}

		try {
			$relative = (string) $this->call( $this->guard, 'relative', $absolute );
			$options  = new Debug_This_Save_Options( $options );

			// 2. One global lock for every file write; a live lock refuses this save.
			$token = $this->acquire_lock();

			if ( '' === $token ) {
				return $this->error( 0, __( 'Another file change is in progress. Wait a minute and try again.', 'debug-this' ) );
			}

			try {
				return $this->run_save( $absolute, $relative, $content, $options, $token );
			} finally {
				// Always released, whatever happened (release never throws).
				$this->release_lock( $token );
			}
		} catch ( Throwable $e ) {
			// Never leak the exception text: it may contain paths or content.
			if ( $this->written ) {
				// Report the written version id: the file on disk may now be that version.
				return $this->error( $this->written_version_id, __( 'An unexpected error stopped the save after the file was written. Check the site and the Backups tab.', 'debug-this' ) );
			}

			return $this->error( 0, __( 'The file could not be saved because of an unexpected error. Nothing was changed.', 'debug-this' ) );
		}
	}

	/**
	 * Restores an older version by saving its content as a new version (source `restore`).
	 *
	 * Runs the full `save()` flow, so a restore is verified and can itself be undone.
	 *
	 * @param int   $version_id Row id of the version to restore.
	 * @param array $options    `verify`, `note` and `user_id` as for `save()`; the source is fixed.
	 * @return Debug_This_Save_Result
	 */
	public function restore( int $version_id, array $options = [] ): Debug_This_Save_Result {
		try {
			$row = $this->call( $this->store, 'get', $version_id );
		} catch ( Throwable $e ) {
			$row = null;
		}

		// A wp-config.php copy that cannot be decrypted (the security keys changed since it was saved) is
		// never written back: say why instead of reporting it as missing.
		if ( Debug_This_Versions_Store::is_unreadable( $row ) ) {
			return $this->error( 0, __( 'This backup can no longer be restored: it was encrypted with security keys that are no longer in wp-config.php.', 'debug-this' ) );
		}

		// The file to write always comes from the stored row, never from the caller.
		if ( ! is_array( $row ) || ! isset( $row['file_path'], $row['content'] ) ) {
			return $this->error( 0, __( 'The version to restore was not found.', 'debug-this' ) );
		}

		$restored = sprintf( 'restored from version %d', (int) ( $row['version'] ?? 0 ) );
		$caller   = isset( $options['note'] ) && is_scalar( $options['note'] ) ? trim( (string) $options['note'] ) : '';

		$options['source'] = 'restore';
		$options['note']   = $this->combine_notes( $caller, $restored );

		return $this->save( (string) $row['file_path'], (string) $row['content'], $options );
	}

	/**
	 * Lists the versions of a file, newest first, without their content.
	 *
	 * @param string $path Absolute or root-relative path.
	 * @return array[] Empty when the path is not allowed.
	 */
	public function list_versions( string $path ): array {
		try {
			$relative = (string) $this->call( $this->guard, 'relative', $this->resolve_path( $path ) );

			return (array) $this->call( $this->store, 'list_for_file', $relative );
		} catch ( Throwable $e ) {
			return [];
		}
	}

	/**
	 * Returns one version including its content.
	 *
	 * @param int $id Row id.
	 * @return array|null Null when not found.
	 */
	public function get_version( int $id ): ?array {
		try {
			$row = $this->call( $this->store, 'get', $id );
		} catch ( Throwable $e ) {
			return null;
		}

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Lists every managed file with its newest and newest working version.
	 *
	 * @return array[] Rows `['file_path', 'latest', 'latest_working']` without content.
	 */
	public function list_files(): array {
		try {
			return (array) $this->call( $this->store, 'list_files' );
		} catch ( Throwable $e ) {
			return [];
		}
	}

	/**
	 * Sets the status of a version (used by callers that saved with `verify = false`).
	 *
	 * @param int    $id     Row id.
	 * @param string $status `pending`, `working` or `failed`.
	 * @return bool
	 */
	public function set_status( int $id, string $status ): bool {
		// Reject anything outside the three statuses before touching the store.
		if ( ! in_array( $status, [ 'pending', 'working', 'failed' ], true ) ) {
			return false;
		}

		try {
			return (bool) $this->call( $this->store, 'set_status', $id, $status );
		} catch ( Throwable $e ) {
			return false;
		}
	}

	/**
	 * Runs the site check now.
	 *
	 * @return array{ok:bool, detail:string}
	 */
	public function verify_now(): array {
		return $this->check_site();
	}

	/**
	 * Runs the save flow while the lock is held.
	 *
	 * @param string                  $absolute Canonical absolute path.
	 * @param string                  $relative Root-relative path (stored and shown).
	 * @param string                  $content  New content.
	 * @param Debug_This_Save_Options $options  Normalised options.
	 * @param string                  $token    Lock token.
	 * @return Debug_This_Save_Result
	 */
	private function run_save( string $absolute, string $relative, string $content, Debug_This_Save_Options $options, string $token ): Debug_This_Save_Result {
		// PHP gates first: pure checks, so a rejected save costs no loopback and no baseline row.
		if ( '.php' === strtolower( substr( $absolute, -4 ) ) ) {
			// An empty wp-config.php takes the whole site down: never write one.
			if ( '' === trim( $content ) ) {
				/* translators: %s: file path relative to the WordPress root. */
				return $this->error( 0, sprintf( __( 'The new content of %s is empty. Nothing was changed.', 'debug-this' ), $relative ) );
			}

			if ( ! Debug_This_Wpconfig_Editor::is_valid_php( $content ) ) {
				/* translators: %s: file path relative to the WordPress root. */
				return $this->error( 0, sprintf( __( 'The new content of %s has a PHP syntax error. Nothing was changed.', 'debug-this' ), $relative ) );
			}
		}

		// What is on disk now (null for a file this save will create) and the newest known-good version.
		$exists  = (bool) call_user_func( $this->exists, $absolute );
		$current = $exists ? (string) $this->call( $this->filesystem, 'read', $absolute ) : null;

		// Lost-update guard, checked here because the lock is held: nobody can change the file between this
		// read and the write below. A file that does not exist yet counts as empty content.
		if ( null !== $options->expected_hash && ! hash_equals( $options->expected_hash, hash( 'sha256', $current ?? '' ) ) ) {
			/* translators: %s: file path relative to the WordPress root. */
			return $this->error( 0, sprintf( __( '%s changed while it was being saved. Nothing was changed; reload the page and try again.', 'debug-this' ), $relative ) );
		}

		$working = $this->call( $this->store, 'latest_working', $relative );
		$working = is_array( $working ) ? $working : null;

		// Is the content on disk exactly the newest working version?
		$working_matches = null !== $current && null !== $working
			&& hash_equals( (string) ( $working['content_hash'] ?? '' ), hash( 'sha256', $current ) );

		// No-op: same content on disk and it is the newest working version, so there is nothing to do.
		if ( $working_matches && $current === $content ) {
			return new Debug_This_Save_Result(
				'working',
				(int) $working['id'],
				false,
				/* translators: %s: file path relative to the WordPress root. */
				sprintf( __( 'No changes: %s already has this content.', 'debug-this' ), $relative )
			);
		}

		// Pre-check: learn whether the site already fails, so a failure afterwards is judged fairly.
		$pre_ok = true;

		if ( $options->verify ) {
			// Lost lock (another save took it over): stop before any request or row.
			if ( ! $this->refresh_lock( $token ) ) {
				/* translators: %s: file path relative to the WordPress root. */
				return $this->error( 0, sprintf( __( 'The file lock expired before %s could be written. Nothing was changed; try again.', 'debug-this' ), $relative ) );
			}

			$pre_ok = $this->check_site()['ok'];
		}

		// Id of the version holding the pre-write disk content (the rollback target), 0 when none.
		$restore_id = $working_matches ? (int) $working['id'] : 0;

		// Baseline: the disk content is not the newest working version (first touch, edited
		// outside the tool, or a pending/failed version left on disk). Stored first so a
		// rollback always returns to exactly what was on disk. `working` because this request
		// runs with that file in place, unless the pre-check just saw the site failing.
		// Skipped for a file that does not exist yet: there is nothing to keep.
		if ( null !== $current && ! $working_matches ) {
			$baseline_status = $pre_ok ? 'working' : 'pending';
			$baseline_id     = (int) $this->call( $this->store, 'insert', $relative, $current, $baseline_status, $options->source, 0, self::NOTE_BASELINE );

			// Without the baseline there would be nothing safe to roll back to: fail closed.
			if ( 0 === $baseline_id ) {
				/* translators: %s: file path relative to the WordPress root. */
				return $this->error( 0, sprintf( __( 'The current content of %s could not be backed up. Nothing was changed.', 'debug-this' ), $relative ) );
			}

			$restore_id = $baseline_id;
		}

		// Store the new content first: if the database refuses it, the file is not written (fail closed).
		$version_id = (int) $this->call( $this->store, 'insert', $relative, $content, 'pending', $options->source, $options->user_id, $options->note );

		if ( 0 === $version_id ) {
			/* translators: %s: file path relative to the WordPress root. */
			return $this->error( 0, sprintf( __( 'The new version of %s could not be stored, so the file was not changed.', 'debug-this' ), $relative ) );
		}

		// Refresh the lock before writing; if another save took it over meanwhile, stop here.
		if ( ! $this->refresh_lock( $token ) ) {
			$recorded = $this->mark( $version_id, 'failed', self::NOTE_LOCK_LOST, $options->note );

			/* translators: %s: file path relative to the WordPress root. */
			$message = sprintf( __( 'The file lock expired before %s could be written. Nothing was changed; try again.', 'debug-this' ), $relative );

			return $this->error( $version_id, $this->with_record_notice( $message, $recorded ) );
		}

		try {
			$this->call( $this->filesystem, 'write_safely', $absolute, $content );
		} catch ( Throwable $e ) {
			// The new content never reached the disk: the stored version must not look pending forever.
			$recorded = $this->mark( $version_id, 'failed', self::NOTE_NOT_WRITTEN, $options->note );

			// The filesystem wrapper throws fixed sentences without paths (e.g. "the file is now missing").
			$reason = $e instanceof RuntimeException ? $e->getMessage() : '';

			/* translators: 1: file path relative to the WordPress root, 2: reason. */
			$message = trim( sprintf( __( 'The file %1$s could not be written. %2$s', 'debug-this' ), $relative, $reason ) );

			return $this->error( $version_id, $this->with_record_notice( $message, $recorded ) );
		}

		$this->written            = true;
		$this->written_version_id = $version_id;

		// Caller-run verification: no checks, no rollback, the caller reports the outcome later.
		if ( ! $options->verify ) {
			return new Debug_This_Save_Result(
				'pending',
				$version_id,
				false,
				/* translators: %s: file path relative to the WordPress root. */
				sprintf( __( '%s was saved without a site check. The version stays pending until its outcome is reported.', 'debug-this' ), $relative )
			);
		}

		// Post-check. The write already happened, so a lost lock must not stop the decision below.
		$this->refresh_lock( $token );
		$post = $this->check_site();

		if ( $post['ok'] ) {
			$recorded = $this->mark( $version_id, 'working', '', '' );

			/* translators: %s: file path relative to the WordPress root. */
			$message = sprintf( __( '%s was saved and the site still answers.', 'debug-this' ), $relative );

			// When the record cannot be updated it stays pending: report that honestly.
			return new Debug_This_Save_Result( $recorded ? 'working' : 'pending', $version_id, false, $this->with_record_notice( $message, $recorded ) );
		}

		// The site was already failing before: this change is not proven guilty, keep it and warn.
		if ( ! $pre_ok ) {
			$recorded = $this->mark( $version_id, 'pending', self::NOTE_ALREADY_FAILING, $options->note );

			/* translators: 1: file path relative to the WordPress root, 2: site check detail. */
			$message = sprintf( __( '%1$s was saved, but the site was already failing before this change, so it was not rolled back. Site check: %2$s', 'debug-this' ), $relative, $post['detail'] );

			return new Debug_This_Save_Result( 'pending', $version_id, false, $this->with_record_notice( $message, $recorded ) );
		}

		// The change broke a working site: put the file back.
		return $this->roll_back( $absolute, $relative, $version_id, $current, $restore_id, $post['detail'], $token, $options->note );
	}

	/**
	 * Puts the file back after a change broke the site.
	 *
	 * The goal is exactly what was on disk before the write. A file this save created
	 * is deleted, whatever history the path has (older versions were not on disk).
	 * Otherwise: the newest `working` version (by the baseline rule it holds the
	 * pre-write disk content); if that lookup fails, the content read before the write.
	 *
	 * @param string      $absolute    Canonical absolute path.
	 * @param string      $relative    Root-relative path.
	 * @param int         $version_id  Id of the version that broke the site.
	 * @param string|null $previous    Content read before the write (null for a new file).
	 * @param int         $restore_id  Id of the version holding `$previous`, 0 when none.
	 * @param string      $detail      Site check detail.
	 * @param string      $token       Lock token.
	 * @param string      $caller_note Note given by the caller.
	 * @return Debug_This_Save_Result
	 */
	private function roll_back( string $absolute, string $relative, int $version_id, ?string $previous, int $restore_id, string $detail, string $token, string $caller_note ): Debug_This_Save_Result {
		// Keep the lock alive: the rollback is part of this save.
		$this->refresh_lock( $token );

		$created = null === $previous;
		$working = null;

		// A created file has nothing to restore: older history was not on disk before this save.
		if ( ! $created ) {
			// The new version is still `pending`, so this is the newest version proven to work.
			// A failing lookup must not prevent the best-effort rollback below.
			try {
				$working = $this->call( $this->store, 'latest_working', $relative );
			} catch ( Throwable $e ) {
				$working = null;
			}

			$working = is_array( $working ) && isset( $working['content'] ) ? $working : null;
		}

		try {
			if ( $created ) {
				$this->call( $this->filesystem, 'delete', $absolute );
			} elseif ( null !== $working ) {
				$this->call( $this->filesystem, 'write_safely', $absolute, (string) $working['content'] );
			} else {
				$this->call( $this->filesystem, 'write_safely', $absolute, (string) $previous );
			}
		} catch ( Throwable $e ) {
			$recorded = $this->mark( $version_id, 'failed', self::NOTE_RESTORE_FAILED, $caller_note );

			// Tell the user exactly what to restore or delete by hand.
			if ( $created ) {
				/* translators: %s: file path relative to the WordPress root. */
				$message = sprintf( __( 'The new file %s broke the site and could not be removed. Delete it by hand.', 'debug-this' ), $relative );
			} elseif ( null !== $working ) {
				/* translators: 1: file path relative to the WordPress root, 2: version number, 3: version id. */
				$message = sprintf( __( 'The change to %1$s broke the site and the automatic restore failed. Restore version %2$d (id %3$d) by hand from the Backups tab.', 'debug-this' ), $relative, (int) ( $working['version'] ?? 0 ), (int) ( $working['id'] ?? 0 ) );
			} else {
				/* translators: 1: file path relative to the WordPress root, 2: version id. */
				$message = sprintf( __( 'The change to %1$s broke the site and the automatic restore failed. Restore the version with id %2$d by hand from the Backups tab.', 'debug-this' ), $relative, $restore_id );
			}

			return $this->error( $version_id, $this->with_record_notice( $message, $recorded ) );
		}

		$recorded = $this->mark( $version_id, 'failed', self::NOTE_AUTO_RESTORED, $caller_note );

		if ( $created ) {
			/* translators: 1: file path relative to the WordPress root, 2: site check detail. */
			$message = sprintf( __( 'The new file %1$s broke the site, so it was removed again. Site check: %2$s', 'debug-this' ), $relative, $detail );
		} else {
			/* translators: 1: file path relative to the WordPress root, 2: site check detail. */
			$message = sprintf( __( 'The change to %1$s broke the site, so the previous content was restored automatically. Site check: %2$s', 'debug-this' ), $relative, $detail );
		}

		return new Debug_This_Save_Result( 'failed', $version_id, true, $this->with_record_notice( $message, $recorded ) );
	}

	/**
	 * Resolves a caller path through the guard.
	 *
	 * Creating a missing file is allowed only for `.user.ini`, `php.ini` and `.htaccess`
	 * (the guard checks the basename again on its side).
	 *
	 * @param string $path Caller path.
	 * @return string Canonical absolute path.
	 * @throws RuntimeException When the guard refuses the path.
	 */
	private function resolve_path( string $path ): string {
		$basename  = basename( str_replace( '\\', '/', $path ) );
		$allow_new = in_array( $basename, [ '.user.ini', 'php.ini', '.htaccess' ], true );

		return (string) $this->call( $this->guard, 'resolve', $path, $allow_new );
	}

	/**
	 * Takes the global file-write lock.
	 *
	 * A free lock is taken with an atomic insert. A held lock not refreshed for
	 * `LOCK_TTL` seconds belongs to a crashed save and is taken over with a
	 * compare-and-swap on the exact stale value, so of several racing saves only one wins.
	 *
	 * @return string Lock token, empty when the lock is held (or the takeover race was lost).
	 */
	private function acquire_lock(): string {
		// A random token, so a save only ever refreshes or releases its own lock.
		$token = bin2hex( random_bytes( 16 ) );
		$value = $this->lock_value( $token );

		if ( $this->call( $this->lock, 'insert', $value ) ) {
			return $token;
		}

		$held = $this->call( $this->lock, 'read' );

		// Released between our insert and read: one more atomic try.
		if ( null === $held ) {
			return $this->call( $this->lock, 'insert', $value ) ? $token : '';
		}

		// A live lock refuses this save.
		if ( ! $this->is_stale( (string) $held ) ) {
			return '';
		}

		return $this->call( $this->lock, 'swap', (string) $held, $value ) ? $token : '';
	}

	/**
	 * Refreshes the lock timestamp so a slow verify does not let the lock expire.
	 *
	 * @param string $token Lock token.
	 * @return bool False when the lock no longer belongs to this save.
	 */
	private function refresh_lock( string $token ): bool {
		$held   = $this->call( $this->lock, 'read' );
		$parsed = null === $held ? null : $this->parse_lock( (string) $held );

		// Never recreate or overwrite a lock another save took over.
		if ( null === $parsed || ! hash_equals( $parsed['token'], $token ) ) {
			return false;
		}

		// Compare-and-swap: fails if someone replaced the value since our read.
		return (bool) $this->call( $this->lock, 'swap', (string) $held, $this->lock_value( $token ) );
	}

	/**
	 * Releases the lock if it is still this save's. Never throws.
	 *
	 * @param string $token Lock token.
	 * @return void
	 */
	private function release_lock( string $token ): void {
		try {
			$held   = $this->call( $this->lock, 'read' );
			$parsed = null === $held ? null : $this->parse_lock( (string) $held );

			// Only delete our own lock: a takeover after a stale lock belongs to someone else.
			if ( null !== $parsed && hash_equals( $parsed['token'], $token ) ) {
				$this->call( $this->lock, 'delete_if', (string) $held );
			}
		} catch ( Throwable $e ) {
			// Nothing sensible to do: the TTL frees the lock eventually.
			return;
		}
	}

	/**
	 * Tells whether a stored lock value is abandoned.
	 *
	 * @param string $held Stored lock value.
	 * @return bool True when malformed, older than `LOCK_TTL`, or dated implausibly far in the future.
	 */
	private function is_stale( string $held ): bool {
		$parsed = $this->parse_lock( $held );

		// A malformed value can never be refreshed by its owner: treat it as abandoned.
		if ( null === $parsed ) {
			return true;
		}

		$age = $this->now() - $parsed['time'];

		// A timestamp far in the future (clock change) must not block saves forever.
		return $age > self::LOCK_TTL || $age < -self::LOCK_TTL;
	}

	/**
	 * Builds the stored lock value `{token}:{unix time}`.
	 *
	 * @param string $token Lock token.
	 * @return string
	 */
	private function lock_value( string $token ): string {
		return $token . ':' . $this->now();
	}

	/**
	 * Parses a stored lock value.
	 *
	 * @param string $value Stored value.
	 * @return array{token:string, time:int}|null Null when malformed.
	 */
	private function parse_lock( string $value ): ?array {
		if ( ! preg_match( '/^([A-Za-z0-9_-]{1,64}):(\d{1,12})$/', $value, $matches ) ) {
			return null;
		}

		return [
			'token' => $matches[1],
			'time'  => (int) $matches[2],
		];
	}

	/**
	 * Changes a version's status, combining the caller's note with the system note.
	 *
	 * @param int    $id          Row id.
	 * @param string $status      New status.
	 * @param string $system_note System note, empty to keep the stored note.
	 * @param string $caller_note Note given by the caller.
	 * @return bool False when the record could not be updated.
	 */
	private function mark( int $id, string $status, string $system_note, string $caller_note ): bool {
		$note = '' === $system_note ? '' : $this->combine_notes( $caller_note, $system_note );

		try {
			return (bool) $this->call( $this->store, 'set_status', $id, $status, $note );
		} catch ( Throwable $e ) {
			return false;
		}
	}

	/**
	 * Joins a caller note and a system note (the store caps the length).
	 *
	 * @param string $caller_note Caller note, may be empty.
	 * @param string $system_note System note.
	 * @return string
	 */
	private function combine_notes( string $caller_note, string $system_note ): string {
		return '' === $caller_note ? $system_note : $caller_note . '; ' . $system_note;
	}

	/**
	 * Appends a warning when the version record could not be updated.
	 *
	 * @param string $message  Message.
	 * @param bool   $recorded Whether the status update succeeded.
	 * @return string
	 */
	private function with_record_notice( string $message, bool $recorded ): string {
		if ( $recorded ) {
			return $message;
		}

		return $message . ' ' . __( 'The version record could not be updated.', 'debug-this' );
	}

	/**
	 * Runs the site verifier, failing closed on anything unexpected.
	 *
	 * @return array{ok:bool, detail:string}
	 */
	private function check_site(): array {
		try {
			$result = $this->call( $this->verifier, 'check' );
		} catch ( Throwable $e ) {
			$result = null;
		}

		if ( ! is_array( $result ) ) {
			return [
				'ok'     => false,
				'detail' => __( 'The site check could not be completed.', 'debug-this' ),
			];
		}

		return [
			'ok'     => ! empty( $result['ok'] ),
			'detail' => (string) ( $result['detail'] ?? '' ),
		];
	}

	/**
	 * Returns the current time from the injected clock.
	 *
	 * @return int
	 */
	private function now(): int {
		return (int) call_user_func( $this->clock );
	}

	/**
	 * Calls a method on a collaborator given as a class name (static) or an object.
	 *
	 * @param string|object $collaborator Class name or object.
	 * @param string        $method       Method name.
	 * @param mixed         ...$args      Arguments.
	 * @return mixed
	 */
	private function call( $collaborator, string $method, ...$args ) {
		return call_user_func_array( [ $collaborator, $method ], $args );
	}

	/**
	 * Builds an `error` result.
	 *
	 * @param int    $version_id Version concerned, 0 when none.
	 * @param string $message    Message.
	 * @return Debug_This_Save_Result
	 */
	private function error( int $version_id, string $message ): Debug_This_Save_Result {
		return new Debug_This_Save_Result( 'error', $version_id, false, $message );
	}
}
