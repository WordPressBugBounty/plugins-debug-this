<?php
/**
 * Versions store: keeps every saved version of a managed file in the database.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Static data layer for the `debug_this_file_versions` table.
 *
 * Contents live in the database (not on disk) so nothing backup-related is ever
 * reachable through the web server. All queries go through `$wpdb->prepare()` or
 * `$wpdb` helpers that escape their input.
 *
 * Rows are returned as arrays keyed by the column names. Methods that list rows
 * never return the `content` column, only `get()`, `latest()` and
 * `latest_working()` do.
 *
 * Copies of wp-config.php are encrypted in the content column (see `Debug_This_Protected_Files`) and
 * decrypted on the way out. A copy that cannot be decrypted comes back without `content` and with
 * `content_unreadable` set to true.
 */
class Debug_This_Versions_Store {

	/**
	 * Row key set (to true) when the content of a protected file cannot be decrypted. Documented in docs/hooks.md.
	 *
	 * @var string
	 */
	const UNREADABLE_KEY = 'content_unreadable';

	/**
	 * Schema version of the table, stored in the `debug_this_db_version` option.
	 *
	 * @var string
	 */
	const DB_VERSION = '1';

	/**
	 * Option holding the installed schema version.
	 *
	 * @var string
	 */
	const DB_VERSION_OPTION = 'debug_this_db_version';

	/**
	 * Statuses a version can have.
	 *
	 * @var string[]
	 */
	const STATUSES = [ 'pending', 'working', 'failed' ];

	/**
	 * Default number of versions kept per file.
	 *
	 * @var int
	 */
	const KEEP = 20;

	/**
	 * Longest file path the `file_path` column (and its index) can hold.
	 *
	 * 191 characters keeps the (file_path, version) index within the 767-byte
	 * limit of older utf8mb4 MySQL/MariaDB setups.
	 *
	 * @var int
	 */
	const MAX_PATH_LENGTH = 191;

	/**
	 * Longest note the `note` column can hold.
	 *
	 * @var int
	 */
	const MAX_NOTE_LENGTH = 255;

	/**
	 * Columns returned by the list methods: everything except the (large) content.
	 *
	 * @var string
	 */
	const META_COLUMNS = 'id, file_path, version, content_hash, status, source, user_id, created_at, verified_at, note';

	/**
	 * Returns the full table name.
	 *
	 * `base_prefix` (not `prefix`) so a multisite network shares one history for
	 * the one shared wp-config.php.
	 *
	 * @return string
	 */
	public static function table(): string {
		return self::db()->base_prefix . 'debug_this_file_versions';
	}

	/**
	 * Creates or upgrades the table when the stored schema version differs.
	 *
	 * Meant for `admin_init`, so plugin updates (which do not re-run activation)
	 * still create the table. The option check makes it a cheap no-op afterwards.
	 *
	 * @return void
	 */
	public static function maybe_install(): void {
		// Already on the current schema: nothing to do.
		if ( self::DB_VERSION === get_option( self::DB_VERSION_OPTION ) ) {
			return;
		}

		// dbDelta() lives in an admin include that is not always loaded.
		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$table   = self::table();
		$collate = self::db()->get_charset_collate();

		// dbDelta() is picky: two spaces after PRIMARY KEY, one column per line.
		$sql = "CREATE TABLE {$table} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	file_path varchar(191) NOT NULL,
	version int(10) unsigned NOT NULL,
	content longblob NOT NULL,
	content_hash char(64) NOT NULL,
	status varchar(10) NOT NULL DEFAULT 'pending',
	source varchar(20) NOT NULL DEFAULT 'other',
	user_id bigint(20) unsigned NOT NULL DEFAULT 0,
	created_at datetime NOT NULL,
	verified_at datetime DEFAULT NULL,
	note varchar(255) NOT NULL DEFAULT '',
	PRIMARY KEY  (id),
	KEY file_version (file_path,version)
) {$collate};";

		dbDelta( $sql );

		// dbDelta() reports no failure, so check the table really exists. Without it the option
		// is left untouched and the next admin request tries again instead of never retrying.
		$db    = self::db();
		$found = $db->get_var( $db->prepare( 'SHOW TABLES LIKE %s', $db->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Schema check, must not be cached.

		if ( $table !== $found ) {
			return;
		}

		// Remember the schema version so this runs once per schema change.
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * Stores a new version of a file and prunes old ones.
	 *
	 * The version number is max + 1 for that path. Concurrent writers are
	 * serialised by the global file-write lock in the service, not here.
	 *
	 * @param string $path    Normalised path relative to the WordPress root.
	 * @param string $content Full file contents.
	 * @param string $status  One of `pending`, `working`, `failed`.
	 * @param string $source  Who wrote it (`configurations`, `restore`, `pro`, `autonomous`; anything else becomes `other`).
	 * @param int    $user_id User id, 0 when not a logged-in user.
	 * @param string $note    Short free text.
	 * @return int New row id, 0 on failure.
	 */
	public static function insert( string $path, string $content, string $status, string $source, int $user_id, string $note = '' ): int {
		// Fail closed on anything the table cannot store faithfully.
		if ( '' === $path || strlen( $path ) > self::MAX_PATH_LENGTH || ! in_array( $status, self::STATUSES, true ) ) {
			return 0;
		}

		// Secret-bearing files (wp-config.php) are stored encrypted; when that is not possible nothing is stored.
		$stored = Debug_This_Protected_Files::seal( $path, $content );

		if ( null === $stored ) {
			return 0;
		}

		$wpdb  = self::db();
		$table = self::table();
		$now   = gmdate( 'Y-m-d H:i:s' );

		// Next version for this path (NULL, so 0, when the file has no versions yet).
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Table name is prefix + constant; no caching wanted for a version counter.
		$max = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(version) FROM `{$table}` WHERE file_path = %s", $path ) );

		$data = [
			'file_path'    => $path,
			'version'      => $max + 1,
			'content'      => $stored,
			// The hash is always of the plain content, so "is the disk the newest working version" keeps working.
			'content_hash' => hash( 'sha256', $content ),
			'status'       => $status,
			'source'       => self::normalise_source( $source ),
			'user_id'      => max( 0, $user_id ),
			'created_at'   => $now,
			// A version stored as already working (a baseline) is verified by definition.
			'verified_at'  => 'working' === $status ? $now : null,
			'note'         => self::normalise_note( $note ),
		];

		// A failing insert (for example content above max_allowed_packet) returns false.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$inserted = $wpdb->insert( $table, $data, [ '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s' ] );

		if ( false === $inserted || 0 === (int) $wpdb->insert_id ) {
			return 0;
		}

		// Keep the table small: drop what falls outside the retention window.
		self::prune( $path );

		return (int) $wpdb->insert_id;
	}

	/**
	 * Returns one version, including its content.
	 *
	 * @param int $id Row id.
	 * @return array|null Row, or null when not found.
	 */
	public static function get( int $id ): ?array {
		$wpdb  = self::db();
		$table = self::table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Table name is prefix + constant.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $id ), ARRAY_A );

		return is_array( $row ) ? self::normalise_row( $row ) : null;
	}

	/**
	 * Returns the newest version of a file (any status), including its content.
	 *
	 * @param string $path Normalised path.
	 * @return array|null
	 */
	public static function latest( string $path ): ?array {
		return self::find_newest( $path, false, true );
	}

	/**
	 * Returns the newest `working` version of a file, including its content.
	 *
	 * @param string $path Normalised path.
	 * @return array|null
	 */
	public static function latest_working( string $path ): ?array {
		return self::find_newest( $path, true, true );
	}

	/**
	 * Lists the versions of a file, newest first, without their content.
	 *
	 * @param string $path Normalised path.
	 * @return array[]
	 */
	public static function list_for_file( string $path ): array {
		$wpdb  = self::db();
		$table = self::table();
		$cols  = self::META_COLUMNS;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Table and column list are constants.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT {$cols} FROM `{$table}` WHERE file_path = %s ORDER BY version DESC", $path ), ARRAY_A );

		return is_array( $rows ) ? array_map( [ self::class, 'normalise_row' ], $rows ) : [];
	}

	/**
	 * Lists every managed file with its newest and newest working version.
	 *
	 * Row shape: `[ 'file_path' => string, 'latest' => array, 'latest_working' => array|null ]`,
	 * the version arrays carry no `content`.
	 *
	 * @return array[]
	 */
	public static function list_files(): array {
		$wpdb  = self::db();
		$table = self::table();

		// One entry per distinct path, in a stable order. No user input in this query.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- Constant query, no input.
		$paths = $wpdb->get_col( "SELECT DISTINCT file_path FROM `{$table}` ORDER BY file_path ASC" );

		$files = [];

		foreach ( (array) $paths as $path ) {
			$latest = self::find_newest( (string) $path, false, false );

			// A path with no row cannot happen after the DISTINCT query, but never emit a half row.
			if ( null === $latest ) {
				continue;
			}

			$files[] = [
				'file_path'      => (string) $path,
				'latest'         => $latest,
				'latest_working' => self::find_newest( (string) $path, true, false ),
			];
		}

		return $files;
	}

	/**
	 * Changes the status of a version, and optionally its note.
	 *
	 * `verified_at` is set to now for `working` and cleared for the other statuses.
	 * An empty note leaves the existing note untouched.
	 *
	 * @param int    $id     Row id.
	 * @param string $status One of `pending`, `working`, `failed`.
	 * @param string $note   Optional new note.
	 * @return bool True when the query ran, false on an invalid status or a database error.
	 */
	public static function set_status( int $id, string $status, string $note = '' ): bool {
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return false;
		}

		$data   = [
			'status'      => $status,
			'verified_at' => 'working' === $status ? gmdate( 'Y-m-d H:i:s' ) : null,
		];
		$format = [ '%s', '%s' ];

		// Only overwrite the note when a new one is given.
		if ( '' !== $note ) {
			$data['note'] = self::normalise_note( $note );
			$format[]     = '%s';
		}

		// update() returns the affected rows (0 when nothing changed, still a success) or false on error.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$result = self::db()->update( self::table(), $data, [ 'id' => $id ], $format, [ '%d' ] );

		return false !== $result;
	}

	/**
	 * Deletes every stored version (the "Delete all backups" button).
	 *
	 * @return int Number of deleted rows.
	 */
	public static function delete_all(): int {
		$table = self::table();

		// No user input in this query.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- Constant query, no input.
		$deleted = self::db()->query( "DELETE FROM `{$table}`" );

		return is_int( $deleted ) ? $deleted : 0;
	}

	/**
	 * Deletes the versions of a file that fall outside the retention window.
	 *
	 * @param string $path Normalised path.
	 * @param int    $keep Versions to keep.
	 * @return int Number of deleted rows.
	 */
	public static function prune( string $path, int $keep = self::KEEP ): int {
		$wpdb  = self::db();
		$table = self::table();

		// Only the columns the selection needs, never the content.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Table name is prefix + constant.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, version, status FROM `{$table}` WHERE file_path = %s ORDER BY version DESC", $path ), ARRAY_A );

		$ids = self::select_prunable( is_array( $rows ) ? $rows : [], $keep );

		if ( [] === $ids ) {
			return 0;
		}

		// One %d placeholder per id keeps the IN() list fully prepared.
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery -- Placeholders are generated, ids are passed to prepare().
		$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE id IN ({$placeholders})", $ids ) );

		return is_int( $deleted ) ? $deleted : 0;
	}

	/**
	 * Picks the ids to delete so that at most `$keep` rows of a file remain.
	 *
	 * The newest rows are kept, and the newest `working` row is always kept even
	 * when it is older than the window (it then takes the place of the oldest
	 * kept row, so the file never has more than `$keep` rows). Pure function: no
	 * WordPress or database calls.
	 *
	 * @param array[] $rows Rows of one file, each with `id`, `version` and `status`, in any order.
	 * @param int     $keep Number of rows to keep (at least 1).
	 * @return int[] Ids to delete.
	 */
	public static function select_prunable( array $rows, int $keep ): array {
		$keep = max( 1, $keep );

		// Nothing to do while the file fits in the window.
		if ( count( $rows ) <= $keep ) {
			return [];
		}

		// Newest first, regardless of how the caller ordered the rows.
		usort(
			$rows,
			static function ( $a, $b ) {
				return (int) $b['version'] <=> (int) $a['version'];
			}
		);

		// The newest working row is the one recovery depends on: never delete it.
		$protected_id = null;
		foreach ( $rows as $row ) {
			if ( 'working' === $row['status'] ) {
				$protected_id = (int) $row['id'];
				break;
			}
		}

		// Ids of the newest rows that make up the window.
		$kept = array_map( 'intval', array_column( array_slice( $rows, 0, $keep ), 'id' ) );

		// The protected row fell out of the window: swap it in for the oldest kept row.
		if ( null !== $protected_id && ! in_array( $protected_id, $kept, true ) ) {
			array_pop( $kept );
			$kept[] = $protected_id;
		}

		$delete = [];
		foreach ( $rows as $row ) {
			if ( ! in_array( (int) $row['id'], $kept, true ) ) {
				$delete[] = (int) $row['id'];
			}
		}

		return $delete;
	}

	/**
	 * Finds the newest version of a path, optionally only a working one.
	 *
	 * @param string $path         Normalised path.
	 * @param bool   $working_only Restrict to status `working`.
	 * @param bool   $with_content Include the content column.
	 * @return array|null
	 */
	private static function find_newest( string $path, bool $working_only, bool $with_content ): ?array {
		$wpdb  = self::db();
		$table = self::table();
		$cols  = $with_content ? '*' : self::META_COLUMNS;

		// The status filter is a literal, so the only parameter is the path.
		$status_sql = $working_only ? "AND status = 'working'" : '';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Table, columns and status filter are constants.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT {$cols} FROM `{$table}` WHERE file_path = %s {$status_sql} ORDER BY version DESC LIMIT 1", $path ), ARRAY_A );

		return is_array( $row ) ? self::normalise_row( $row ) : null;
	}

	/**
	 * Casts the numeric columns of a database row to integers.
	 *
	 * `$wpdb` returns every value as a string.
	 *
	 * @param array $row Raw row.
	 * @return array
	 */
	private static function normalise_row( array $row ): array {
		foreach ( [ 'id', 'version', 'user_id' ] as $column ) {
			if ( isset( $row[ $column ] ) ) {
				$row[ $column ] = (int) $row[ $column ];
			}
		}

		return self::reveal_content( $row );
	}

	/**
	 * Restricts the source to the allow-list; anything unknown is stored as `other`.
	 *
	 * @param string $source Requested source.
	 * @return string
	 */
	public static function normalise_source( string $source ): string {
		/**
		 * Filters the accepted version sources.
		 *
		 * @param string[] $sources Allowed source slugs (each at most 20 characters).
		 */
		$allowed = (array) apply_filters( 'debug_this_version_sources', [ 'configurations', 'restore', 'pro', 'autonomous' ] );

		return ( in_array( $source, $allowed, true ) && strlen( $source ) <= 20 ) ? $source : 'other';
	}

	/**
	 * Makes a note safe and short enough for the `note` column.
	 *
	 * @param string $note Raw note.
	 * @return string
	 */
	private static function normalise_note( string $note ): string {
		// Plain text only: tags and line breaks are stripped.
		$note = sanitize_text_field( $note );

		return function_exists( 'mb_substr' ) ? mb_substr( $note, 0, self::MAX_NOTE_LENGTH ) : substr( $note, 0, self::MAX_NOTE_LENGTH );
	}

	/**
	 * Returns the global `$wpdb` instance.
	 *
	 * A single accessor keeps the class testable: unit tests set a mock on `$GLOBALS['wpdb']`.
	 *
	 * @return \wpdb
	 */
	private static function db() {
		return $GLOBALS['wpdb'];
	}

	/**
	 * Deletes a single stored version (the "Delete" button of the Backups tab).
	 *
	 * Only the row is removed: the live file on disk is never touched.
	 *
	 * @param int $id Row id.
	 * @return bool True when a row was deleted, false for an invalid id, an unknown id or a database error.
	 */
	public static function delete( int $id ): bool {
		// A non-positive id can never match a row; skip the query.
		if ( $id < 1 ) {
			return false;
		}

		// delete() returns the number of deleted rows (0 when the id does not exist) or false on error.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$deleted = self::db()->delete( self::table(), [ 'id' => $id ], [ '%d' ] );

		return is_int( $deleted ) && $deleted > 0;
	}

	/**
	 * Turns the stored content of a row back into plain text.
	 *
	 * When a protected file's content cannot be decrypted (the security keys changed, the value was modified,
	 * or it is plain text in a protected row) the `content` key is removed and `content_unreadable` is set,
	 * so no caller can mistake the stored value for file content. Rows are plain arrays because that is the
	 * contract add-ons read (see docs/hooks.md); `is_unreadable()` hides the flag from this plugin's own callers.
	 *
	 * @param array $row Row with `file_path`, and `content` when it was selected.
	 * @return array
	 */
	private static function reveal_content( array $row ): array {
		if ( ! isset( $row['content'], $row['file_path'] ) ) {
			return $row;
		}

		$plain = Debug_This_Protected_Files::open( (string) $row['file_path'], (string) $row['content'] );

		if ( null === $plain ) {
			unset( $row['content'] );
			$row[ self::UNREADABLE_KEY ] = true;

			return $row;
		}

		$row['content'] = $plain;

		return $row;
	}

	/**
	 * Tells whether a row came back without content because it could not be decrypted.
	 *
	 * @param mixed $row Row from `get()`, `latest()` or `latest_working()`, or whatever a failed lookup returned.
	 * @return bool
	 */
	public static function is_unreadable( $row ): bool {
		return is_array( $row ) && ! empty( $row[ self::UNREADABLE_KEY ] );
	}
}
