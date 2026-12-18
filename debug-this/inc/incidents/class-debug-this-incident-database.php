<?php
/**
 * Database table of the incidents: schema and upgrades.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Class Debug_This_Incident_Database
 *
 * Owns the incidents table. The table is created with dbDelta() on activation, on admin requests
 * and right before the first write, whenever the stored schema version differs from DB_VERSION.
 * That way a plugin update that only replaced the files still gets the table, and a fatal error
 * never meets a missing table.
 */
class Debug_This_Incident_Database {

	/**
	 * Current schema version. Raise it whenever the CREATE TABLE statement changes.
	 *
	 * @var string
	 */
	const DB_VERSION = '1';

	/**
	 * Autoloaded option holding the installed schema version (so the check costs no query).
	 *
	 * @var string
	 */
	const VERSION_OPTION = 'debug_this_incidents_db_version';

	/**
	 * Suffix of the table name, after the site's table prefix.
	 *
	 * @var string
	 */
	const TABLE_SUFFIX = 'debug_this_incidents';

	/**
	 * Returns the full (prefixed) name of the incidents table.
	 *
	 * @return string
	 */
	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . self::TABLE_SUFFIX;
	}

	/**
	 * Makes sure the table exists when the stored schema version is outdated.
	 *
	 * Cheap on every request: the version lives in an autoloaded option, so a healthy site pays no query.
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		if ( self::DB_VERSION === get_option( self::VERSION_OPTION, '' ) ) {
			return;
		}

		self::install();
	}

	/**
	 * Creates or updates the table and stores the schema version.
	 *
	 * The version is stored only when the table exists, so a failed creation is retried on a later
	 * request instead of being forgotten.
	 *
	 * @return void
	 */
	public static function install(): void {
		global $wpdb;

		// dbDelta() lives in wp-admin, which is not loaded on a front-end request.
		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		// dbDelta() is picky: one field per line, two spaces after PRIMARY KEY, KEY (not INDEX).
		// time and count are non-reserved MySQL words, so they need no quotes here (queries do quote them).
		// "seq" gives a stable insertion order for incidents that share a timestamp, "id" is the public
		// 12-character incident id, and "data"/"payload" hold everything that is never filtered on. "proposal"
		// holds the AI proposal, always encrypted (see Debug_This_Incident_Proposal_Codec).
		$sql = "CREATE TABLE {$table} (
			seq BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			id CHAR(12) NOT NULL,
			hash CHAR(32) NOT NULL,
			status VARCHAR(32) NOT NULL DEFAULT 'detected',
			time BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			last_time BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			count INT(10) UNSIGNED NOT NULL DEFAULT 1,
			action VARCHAR(32) NOT NULL DEFAULT 'none',
			culprit_type VARCHAR(10) NOT NULL DEFAULT '',
			culprit_slug VARCHAR(191) NOT NULL DEFAULT '',
			data LONGTEXT NULL,
			payload LONGTEXT NULL,
			proposal LONGTEXT NULL,
			PRIMARY KEY  (seq),
			UNIQUE KEY id (id),
			KEY hash_time (hash,last_time),
			KEY status (status),
			KEY last_time (last_time),
			KEY culprit (culprit_type,culprit_slug,last_time)
		) {$charset};";

		dbDelta( $sql );

		// Never trust dbDelta() blindly: without the table there is nothing to store the version for.
		if ( ! self::table_exists() ) {
			return;
		}

		update_option( self::VERSION_OPTION, self::DB_VERSION, true );
	}

	/**
	 * Checks whether the incidents table exists.
	 *
	 * @return bool
	 */
	public static function table_exists(): bool {
		global $wpdb;

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema check, runs only while the stored version is outdated.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Drops the table and forgets its schema version (used by the uninstall cleanup).
	 *
	 * @return void
	 */
	public static function drop(): void {
		global $wpdb;

		// The table name comes from $wpdb->prefix and a constant, never from user input, and identifiers cannot be prepared.
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Uninstall cleanup of our own table.

		delete_option( self::VERSION_OPTION );
	}
}
