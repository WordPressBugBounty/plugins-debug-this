<?php
/**
 * Option lock: the atomic storage behind the global file-write lock.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Atomic primitives on one row of the options table.
 *
 * Replaces the plan's `add_option()` wording: core's `add_option()` checks with
 * `get_option()` and then runs `INSERT ... ON DUPLICATE KEY UPDATE`, so two saves
 * started at the same moment could both "win". Here every write is a single SQL
 * statement whose affected-row count says whether this request won:
 * - take:    `INSERT IGNORE` (the unique `option_name` key makes it fail when held);
 * - replace: compare-and-swap `UPDATE ... WHERE option_value = <old>`;
 * - release: `DELETE ... WHERE option_value = <ours>`.
 *
 * Values are plain strings (no serialisation) so the comparisons are exact.
 * After each write the options object cache is cleared so `get_option()` elsewhere
 * never sees a stale lock. The service decides tokens and expiry; this class only
 * stores.
 *
 * Table: the MAIN site's options table (`$wpdb->base_prefix . 'options'`), not
 * `$wpdb->options` (this supersedes the earlier wording). On multisite the network
 * shares one `wp-config.php` and one versions table (also `base_prefix`), so the
 * lock must be network-wide too; on single-site installs both names are identical.
 * Accepted limit: `wp_cache_delete()` clears the current site's `options` cache
 * group, so on a subsite the main site's cached copy of this option may stay stale
 * for `get_option()` callers; the lock itself never reads through the cache.
 */
class Debug_This_Option_Lock {

	/**
	 * Option name of the lock row.
	 *
	 * @var string
	 */
	private $option;

	/**
	 * Constructor.
	 *
	 * @param string $option Option name of the lock row.
	 */
	public function __construct( string $option = 'debug_this_file_lock' ) {
		$this->option = $option;
	}

	/**
	 * Reads the current lock value straight from the database (no cache).
	 *
	 * @return string|null Stored value, null when the lock is free.
	 */
	public function read(): ?string {
		$wpdb  = $this->db();
		$table = $this->table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- A lock must bypass the cache; the table name comes from $wpdb->base_prefix.
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM `{$table}` WHERE option_name = %s LIMIT 1", $this->option ) );

		return null === $value ? null : (string) $value;
	}

	/**
	 * Takes the lock when it is free.
	 *
	 * @param string $value Value to store.
	 * @return bool True only when this call created the row.
	 */
	public function insert( string $value ): bool {
		$wpdb  = $this->db();
		$table = $this->table();

		// INSERT IGNORE affects 0 rows when the row exists: the unique key is the mutex.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Atomic lock; the table name comes from $wpdb->base_prefix.
		$result = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `{$table}` (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $this->option, $value ) );
		$won    = false !== $result && 1 === (int) $wpdb->rows_affected;

		$this->flush_cache();

		return $won;
	}

	/**
	 * Replaces the value only if it still equals `$old` (compare-and-swap).
	 *
	 * @param string $old Value read before.
	 * @param string $new_value Value to store.
	 * @return bool True when the swap happened (or the row still holds an identical value).
	 */
	public function swap( string $old, string $new_value ): bool {
		// MySQL reports 0 affected rows for an UPDATE that changes nothing, so an
		// identical value (refresh within the same second) is confirmed by a read.
		if ( $old === $new_value ) {
			return $this->read() === $old;
		}

		$wpdb  = $this->db();
		$table = $this->table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Atomic compare-and-swap; the table name comes from $wpdb->base_prefix.
		$result = $wpdb->query( $wpdb->prepare( "UPDATE `{$table}` SET option_value = %s WHERE option_name = %s AND option_value = %s", $new_value, $this->option, $old ) );
		$won    = false !== $result && 1 === (int) $wpdb->rows_affected;

		$this->flush_cache();

		return $won;
	}

	/**
	 * Deletes the lock only if it still holds `$value`.
	 *
	 * @param string $value Value this request stored.
	 * @return bool True when the row was deleted.
	 */
	public function delete_if( string $value ): bool {
		$wpdb  = $this->db();
		$table = $this->table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Release only our own lock; the table name comes from $wpdb->base_prefix.
		$result = $wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE option_name = %s AND option_value = %s", $this->option, $value ) );
		$done   = false !== $result && 1 === (int) $wpdb->rows_affected;

		$this->flush_cache();

		return $done;
	}

	/**
	 * Clears the cached option and the "not an option" list after a direct write.
	 *
	 * @return void
	 */
	private function flush_cache(): void {
		// Guarded so the class also works where the cache API is not loaded (unit tests).
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $this->option, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
	}

	/**
	 * Returns the global `$wpdb` (tests set a fake on `$GLOBALS['wpdb']`).
	 *
	 * @return \wpdb
	 */
	private function db() {
		return $GLOBALS['wpdb'];
	}

	/**
	 * Returns the lock table: the main site's options table, shared by the whole network.
	 *
	 * @return string
	 */
	public function table(): string {
		return $this->db()->base_prefix . 'options';
	}
}
