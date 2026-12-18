<?php
/**
 * Storage of incidents.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

// The queries below use the table name from $wpdb->prefix (never user input) and prepare every value.
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
/**
 * Class Debug_This_Incident_Store
 *
 * Keeps the incidents (capped) and the heavy data of each fix proposal in the custom table owned by
 * Debug_This_Incident_Database, and a tiny autoloaded "notice state" option so the admin notice costs
 * no extra query on a healthy request.
 *
 * Lite only writes the status "detected". Add-ons (Debug Pro) move an incident through the other
 * statuses with update(): deactivated, proposed, applied, reverted, rejected, reactivated, dismissed,
 * autonomous_fixed and autonomous_failed.
 */
class Debug_This_Incident_Store {

	/**
	 * Autoloaded option holding the data the admin notice needs.
	 *
	 * @var string
	 */
	const NOTICE_OPTION = 'debug_this_incident_notice_state';

	/**
	 * Most incidents kept.
	 *
	 * @var int
	 */
	const MAX_INCIDENTS = 50;

	/**
	 * A repeat of the same error inside this window is counted on the existing incident.
	 *
	 * @var int
	 */
	const REPEAT_WINDOW = 6 * HOUR_IN_SECONDS;

	/**
	 * Statuses of incidents that still need attention (the Debug This menu badge counts them).
	 *
	 * The closed ones are applied, reactivated, dismissed and autonomous_fixed.
	 *
	 * @var string[]
	 */
	const UNRESOLVED_STATUSES = [ 'detected', 'deactivated', 'proposed', 'rejected', 'reverted', 'autonomous_failed' ];

	/**
	 * Incident fields that have their own (indexable) column. Every other field lives in the data JSON.
	 *
	 * Values are the %d / %s placeholder used when the column is written.
	 *
	 * @var array<string,string>
	 */
	const COLUMNS = [
		'hash'         => '%s',
		'status'       => '%s',
		'time'         => '%d',
		'last_time'    => '%d',
		'count'        => '%d',
		'action'       => '%s',
		'culprit_type' => '%s',
		'culprit_slug' => '%s',
	];

	/**
	 * Returns every incident, newest first.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function all(): array {
		global $wpdb;

		// The heavy payload column is never selected here.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT ' . self::select_columns() . ' FROM ' . Debug_This_Incident_Database::table() . ' ORDER BY last_time DESC, seq DESC LIMIT %d',
				self::MAX_INCIDENTS
			),
			ARRAY_A
		);

		return is_array( $rows ) ? array_map( [ self::class, 'hydrate' ], $rows ) : [];
	}

	/**
	 * Returns one page of incidents.
	 *
	 * @param int $page     1-based page number.
	 * @param int $per_page Rows per page.
	 *
	 * @return array{items:array<int,array<string,mixed>>,total:int}
	 */
	public static function page( int $page, int $per_page ): array {
		global $wpdb;

		$per_page = max( 1, $per_page );
		$rows     = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT ' . self::select_columns() . ' FROM ' . Debug_This_Incident_Database::table() . ' ORDER BY last_time DESC, seq DESC LIMIT %d OFFSET %d',
				$per_page,
				max( 0, $page - 1 ) * $per_page
			),
			ARRAY_A
		);

		return [
			'items' => is_array( $rows ) ? array_map( [ self::class, 'hydrate' ], $rows ) : [],
			'total' => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Debug_This_Incident_Database::table() ),
		];
	}

	/**
	 * Finds one incident.
	 *
	 * @param string $id Incident id.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function get( string $id ): ?array {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT ' . self::select_columns() . ' FROM ' . Debug_This_Incident_Database::table() . ' WHERE id = %s', $id ),
			ARRAY_A
		);

		return is_array( $row ) ? self::hydrate( $row ) : null;
	}

	/**
	 * Adds a new incident, or counts a repeat on the existing one.
	 *
	 * @param array<string,mixed> $incident The new incident (without an id).
	 *
	 * @return array{incident:array<string,mixed>,is_new:bool}
	 */
	public static function add_or_bump( array $incident ): array {
		global $wpdb;

		// A plugin update only replaces files, so the table may not exist yet when the first crash comes
		// in before any normal request ran the upgrade. This is one autoloaded option read when current.
		Debug_This_Incident_Database::maybe_upgrade();

		$table = Debug_This_Incident_Database::table();
		$now   = time();

		// The same error again (same culprit, file, line and message) is one incident with a counter.
		$existing_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE hash = %s AND last_time > %d ORDER BY last_time DESC, seq DESC LIMIT 1",
				(string) $incident['hash'],
				$now - self::REPEAT_WINDOW
			)
		);

		if ( is_string( $existing_id ) && '' !== $existing_id ) {
			// The increment happens inside MySQL, so two simultaneous repeats both get counted.
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table} SET `count` = `count` + 1, last_time = %d WHERE id = %s",
					$now,
					$existing_id
				)
			);

			$existing = self::get( $existing_id );

			if ( null !== $existing ) {
				return [
					'incident' => $existing,
					'is_new'   => false,
				];
			}
		}

		// random_int() is plain PHP on purpose: wp_rand() lives in pluggable.php, which WordPress loads
		// AFTER the plugins, so it does not exist yet when a plugin crashes while loading. Calling it
		// there would throw an Error and the incident would never be saved.
		$incident['id'] = substr( md5( $incident['hash'] . $now . random_int( 0, PHP_INT_MAX ) ), 0, 12 );

		// A failed insert must not break the recovery: the caller still gets the incident back.
		self::insert_row( $incident );

		// Drop the oldest incidents (their payload is a column, so it goes with them) over the cap.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE seq NOT IN ( SELECT seq FROM ( SELECT seq FROM {$table} ORDER BY last_time DESC, seq DESC LIMIT %d ) AS keep_rows )",
				self::MAX_INCIDENTS
			)
		);

		return [
			'incident' => $incident,
			'is_new'   => true,
		];
	}

	/**
	 * Merges fields into an incident.
	 *
	 * @param string              $id    Incident id.
	 * @param array<string,mixed> $patch Fields to set.
	 *
	 * @return bool Whether the incident exists.
	 */
	public static function update( string $id, array $patch ): bool {
		global $wpdb;

		// The id is the key and is never changed.
		unset( $patch['id'] );

		$current = self::get( $id );

		if ( null === $current ) {
			return false;
		}

		// Fields with their own column are written there; everything else is merged into the data JSON.
		$set     = [];
		$formats = [];
		$extra   = [];

		foreach ( $patch as $key => $value ) {
			if ( isset( self::COLUMNS[ $key ] ) ) {
				$set[ $key ] = self::column_value( (string) $key, $value );
				$formats[]   = self::COLUMNS[ $key ];
			} else {
				$extra[ $key ] = $value;
			}
		}

		if ( ! empty( $extra ) ) {
			// "$current" already holds the stored data fields next to the columns, so splitting it again
			// gives the merged JSON without a second read.
			$set['data'] = self::encode( array_diff_key( array_merge( $current, $extra ), self::COLUMNS, [ 'id' => true ] ) );
			$formats[]   = '%s';
		}

		if ( empty( $set ) ) {
			return true;
		}

		return false !== $wpdb->update( Debug_This_Incident_Database::table(), $set, [ 'id' => $id ], $formats, [ '%s' ] );
	}

	/**
	 * Counts the recovery actions taken on a plugin or theme since a moment.
	 *
	 * Used as the loop guard: a culprit that keeps crashing stops being switched off automatically.
	 *
	 * @param string $type  "plugin" or "theme".
	 * @param string $slug  Folder name.
	 * @param int    $since Unix time.
	 *
	 * @return int
	 */
	public static function count_actions_since( string $type, string $slug, int $since ): int {
		global $wpdb;

		$table = Debug_This_Incident_Database::table();

		// Every repeat of an incident was an action too, so the counter is summed (at least 1 per row).
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE( SUM( CASE WHEN `count` > 1 THEN `count` ELSE 1 END ), 0 ) FROM {$table} WHERE culprit_type = %s AND culprit_slug = %s AND action <> %s AND last_time >= %d",
				$type,
				$slug,
				'none',
				$since
			)
		);
	}

	/**
	 * Stores the heavy data of an incident (proposal, applied files).
	 *
	 * The AI proposal never goes into the `payload` column: the `proposal` key is encrypted into its own
	 * column (see Debug_This_Incident_Proposal_Codec). The `proposal` key of `$data` means:
	 * - a non-empty array: seal it into the column; when it cannot be sealed nothing is written and false is returned;
	 * - null or an empty array: clear the column;
	 * - absent: leave the column alone, so an unrelated save never erases an unreadable proposal.
	 * Keys that are derived on read (`proposal_unreadable`, `proposal_stored`) are never written.
	 *
	 * Does nothing for an unknown id: the payload is a column of the incident row.
	 *
	 * @param string              $id   Incident id.
	 * @param array<string,mixed> $data Data to keep.
	 *
	 * @return bool False when the proposal could not be encrypted or the write failed; nothing is stored then.
	 */
	public static function save_payload( string $id, array $data ): bool {
		global $wpdb;

		$set     = [ 'payload' => self::encode( Debug_This_Incident_Proposal_Codec::strip( $data ) ) ];
		$formats = [ '%s' ];

		if ( array_key_exists( 'proposal', $data ) ) {
			if ( is_array( $data['proposal'] ) && ! empty( $data['proposal'] ) ) {
				$sealed = Debug_This_Incident_Proposal_Codec::seal( $id, $data['proposal'] );

				// Never store a proposal in plain text because encryption failed.
				if ( null === $sealed ) {
					return false;
				}

				$set['proposal'] = $sealed;
			} else {
				// wpdb writes null as SQL NULL.
				$set['proposal'] = null;
			}

			$formats[] = '%s';
		}

		$result = $wpdb->update( Debug_This_Incident_Database::table(), $set, [ 'id' => $id ], $formats, [ '%s' ] );

		return false !== $result;
	}

	/**
	 * Reads the heavy data of an incident, with its AI proposal decrypted.
	 *
	 * `proposal` is set when the stored proposal could be read, and `proposal_unreadable` is true when one is
	 * stored but cannot be read (other security keys, a changed value). A plain-text `proposal` found in the
	 * payload JSON is never returned.
	 *
	 * @param string $id Incident id.
	 *
	 * @return array<string,mixed>
	 */
	public static function get_payload( string $id ): array {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT payload, proposal FROM ' . Debug_This_Incident_Database::table() . ' WHERE id = %s', $id ), ARRAY_A );

		if ( ! is_array( $row ) ) {
			return [];
		}

		$json = $row['payload'] ?? null;
		$data = is_string( $json ) && '' !== $json ? json_decode( $json, true ) : [];
		$data = is_array( $data ) ? $data : [];

		$stored = isset( $row['proposal'] ) ? (string) $row['proposal'] : null;

		return Debug_This_Incident_Proposal_Codec::attach( $id, $data, $stored );
	}

	/**
	 * Returns the admin notice state.
	 *
	 * @return array{count:int,incident:string,culprit:string,time:int,action:string,pending_mail:bool}
	 */
	public static function notice_state(): array {
		$state = get_option( self::NOTICE_OPTION, [] );
		$state = is_array( $state ) ? $state : [];

		return [
			'count'        => isset( $state['count'] ) ? (int) $state['count'] : 0,
			'incident'     => isset( $state['incident'] ) ? preg_replace( '/[^a-f0-9]/', '', (string) $state['incident'] ) : '',
			'culprit'      => isset( $state['culprit'] ) ? (string) $state['culprit'] : '',
			'time'         => isset( $state['time'] ) ? (int) $state['time'] : 0,
			'action'       => isset( $state['action'] ) ? (string) $state['action'] : '',
			'pending_mail' => ! empty( $state['pending_mail'] ),
		];
	}

	/**
	 * Raises the notice: one more undismissed incident.
	 *
	 * @param array<string,mixed> $incident The new incident.
	 *
	 * @return void
	 */
	public static function raise_notice( array $incident ): void {
		$state = self::notice_state();

		self::write_notice(
			[
				'count'        => $state['count'] + 1,
				'incident'     => (string) ( $incident['id'] ?? '' ),
				'culprit'      => (string) ( $incident['culprit_name'] ?? '' ),
				'time'         => (int) ( $incident['time'] ?? time() ),
				'action'       => (string) ( $incident['action'] ?? 'none' ),
				'pending_mail' => $state['pending_mail'],
			]
		);
	}

	/**
	 * Dismisses the notice for everyone.
	 *
	 * @return void
	 */
	public static function clear_notice(): void {
		$state = self::notice_state();

		self::write_notice(
			[
				'count'        => 0,
				'incident'     => '',
				'culprit'      => '',
				'time'         => 0,
				'action'       => '',
				'pending_mail' => $state['pending_mail'],
			]
		);
	}

	/**
	 * Marks whether an e-mail is waiting to be sent.
	 *
	 * The flag lives in the autoloaded notice option, so checking it costs no extra query.
	 *
	 * @param bool $pending Whether a mail is waiting.
	 *
	 * @return void
	 */
	public static function set_pending_mail( bool $pending ): void {
		$state                 = self::notice_state();
		$state['pending_mail'] = $pending;

		self::write_notice( $state );
	}

	/**
	 * Counts the incidents that still need attention.
	 *
	 * One COUNT(*) on the indexed status column. It feeds the Debug This menu badge, which runs on
	 * every admin request, so it must stay a single cheap query.
	 *
	 * @return int
	 */
	public static function count_unresolved(): int {
		global $wpdb;

		$table        = Debug_This_Incident_Database::table();
		$placeholders = implode( ', ', array_fill( 0, count( self::UNRESOLVED_STATUSES ), '%s' ) );

		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status IN ( {$placeholders} )", self::UNRESOLVED_STATUSES )
		);
	}

	/**
	 * Saves the notice state (autoloaded).
	 *
	 * @param array<string,mixed> $state The state to store.
	 *
	 * @return void
	 */
	private static function write_notice( array $state ): void {
		update_option( self::NOTICE_OPTION, $state, true );
	}

	/**
	 * Inserts one incident row.
	 *
	 * @param array<string,mixed> $incident Incident including its id.
	 *
	 * @return bool Whether the row was written.
	 */
	private static function insert_row( array $incident ): bool {
		global $wpdb;

		$now = time();

		// Columns first, with defaults for anything the incident does not carry.
		$row      = [ 'id' => (string) $incident['id'] ];
		$formats  = [ '%s' ];
		$defaults = [
			'status'    => 'detected',
			'time'      => $now,
			'last_time' => $now,
			'count'     => 1,
			'action'    => 'none',
		];

		foreach ( self::COLUMNS as $key => $format ) {
			$row[ $key ] = self::column_value( $key, $incident[ $key ] ?? ( $defaults[ $key ] ?? '' ) );
			$formats[]   = $format;
		}

		// Every other field goes into the data JSON; the columns and the id are not stored twice.
		$row['data'] = self::encode( array_diff_key( $incident, self::COLUMNS, [ 'id' => true ] ) );
		$formats[]   = '%s';

		return false !== $wpdb->insert( Debug_This_Incident_Database::table(), $row, $formats );
	}

	/**
	 * Turns a stored row back into the incident array the callers know.
	 *
	 * @param array<string,mixed> $row Row from the table (without the payload).
	 *
	 * @return array<string,mixed>
	 */
	private static function hydrate( array $row ): array {
		$data = isset( $row['data'] ) && is_string( $row['data'] ) ? json_decode( $row['data'], true ) : [];

		// The columns win over the JSON, so a field can never be out of sync with its index.
		return array_merge(
			is_array( $data ) ? $data : [],
			[
				'id'           => (string) $row['id'],
				'hash'         => (string) $row['hash'],
				'status'       => (string) $row['status'],
				'time'         => (int) $row['time'],
				'last_time'    => (int) $row['last_time'],
				'count'        => (int) $row['count'],
				'action'       => (string) $row['action'],
				'culprit_type' => (string) $row['culprit_type'],
				'culprit_slug' => (string) $row['culprit_slug'],
			]
		);
	}

	/**
	 * Casts and trims a value to what its column holds.
	 *
	 * @param string $column Column name from COLUMNS.
	 * @param mixed  $value  Raw value.
	 *
	 * @return int|string
	 */
	private static function column_value( string $column, $value ) {
		// Numbers (time, last_time, count) are never negative.
		if ( '%d' === self::COLUMNS[ $column ] ) {
			return max( 0, (int) $value );
		}

		// Strings are cut to the column width, so a strict-mode server never rejects the row.
		$limits = [
			'hash'         => 32,
			'status'       => 32,
			'action'       => 32,
			'culprit_type' => 10,
			'culprit_slug' => 191,
		];

		return substr( (string) $value, 0, $limits[ $column ] );
	}

	/**
	 * Encodes data for a JSON column.
	 *
	 * Invalid UTF-8 (error messages can contain it) is replaced instead of making the encoding fail.
	 *
	 * @param array<string,mixed> $data Data to encode.
	 *
	 * @return string
	 */
	private static function encode( array $data ): string {
		$json = wp_json_encode( $data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR );

		return is_string( $json ) ? $json : '{}';
	}

	/**
	 * Returns the column list of every read that does not need the payload.
	 *
	 * @return string
	 */
	private static function select_columns(): string {
		return 'id, hash, status, `time`, last_time, `count`, action, culprit_type, culprit_slug, data';
	}

	/**
	 * Deletes incidents by id.
	 *
	 * One DELETE for the whole list. The heavy payload is a column of the row, so it goes with it.
	 *
	 * @param string[] $ids Incident ids.
	 *
	 * @return int How many rows were deleted.
	 */
	public static function delete_many( array $ids ): int {
		global $wpdb;

		// Only non-empty strings can be ids; this also re-indexes the list for prepare().
		$ids = array_values( array_filter( array_map( 'strval', $ids ), 'strlen' ) );

		if ( empty( $ids ) ) {
			return 0;
		}

		// One %s per id keeps every value prepared, whatever the number of ids is.
		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%s' ) );
		$deleted      = $wpdb->query(
			$wpdb->prepare( 'DELETE FROM ' . Debug_This_Incident_Database::table() . " WHERE id IN ( {$placeholders} )", $ids )
		);

		return false === $deleted ? 0 : (int) $deleted;
	}

	/**
	 * Reads the heavy data (applied files, autonomous result) of several incidents at once.
	 *
	 * One query for the whole list instead of one get_payload() per row. Incidents without a payload or a
	 * proposal (the ones Debug Pro never touched) are left out of the result.
	 *
	 * It never loads or decrypts a proposal, so a list page holds no file source in memory. The only proposal
	 * information it returns is `proposal_stored` (true when the incident has one); the opened incident's
	 * proposal is read with get_payload().
	 *
	 * @param string[] $ids Incident ids.
	 *
	 * @return array<string,array<string,mixed>> Payloads keyed by incident id.
	 */
	public static function get_payloads( array $ids ): array {
		global $wpdb;

		// Only non-empty strings can be ids; this also re-indexes the list for prepare().
		$ids = array_values( array_filter( array_map( 'strval', $ids ), 'strlen' ) );

		if ( empty( $ids ) ) {
			return [];
		}

		// One %s per id keeps every value prepared, whatever the number of ids is.
		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%s' ) );
		$rows         = $wpdb->get_results(
			$wpdb->prepare( 'SELECT id, payload, ( proposal IS NOT NULL ) AS has_proposal FROM ' . Debug_This_Incident_Database::table() . " WHERE ( payload IS NOT NULL OR proposal IS NOT NULL ) AND id IN ( {$placeholders} )", $ids ),
			ARRAY_A
		);

		$payloads = [];

		foreach ( is_array( $rows ) ? $rows : [] as $row ) {
			$data = json_decode( (string) $row['payload'], true );
			$data = is_array( $data ) ? $data : [];

			// A plain-text proposal or a planted flag in the payload JSON is never trusted; the flag below is ours.
			$data = Debug_This_Incident_Proposal_Codec::strip( $data );

			// MySQL returns the boolean as '1' or '0'.
			if ( ! empty( $row['has_proposal'] ) ) {
				$data['proposal_stored'] = true;
			}

			// A corrupt or empty payload is skipped instead of breaking the list.
			if ( ! empty( $data ) ) {
				$payloads[ (string) $row['id'] ] = $data;
			}
		}

		return $payloads;
	}

	/**
	 * Returns the 1-based page on which an incident is listed.
	 *
	 * The list is sorted by "last_time DESC, seq DESC", so the position of an incident is the number of
	 * rows that sort before it. A self-join does this in one prepared query, without loading any rows.
	 *
	 * @param string $id       Incident id.
	 * @param int    $per_page Rows per page (the same value given to page()).
	 *
	 * @return int Page number; 1 when the incident does not exist.
	 */
	public static function page_of( string $id, int $per_page ): int {
		global $wpdb;

		$table = Debug_This_Incident_Database::table();

		// "b" is the wanted incident; "a" counts every row that is shown above it.
		$before = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} a INNER JOIN {$table} b ON b.id = %s WHERE a.last_time > b.last_time OR ( a.last_time = b.last_time AND a.seq > b.seq )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table name is built by the plugin, not by the user.
				$id
			)
		);

		// Rows above it, divided by the page size, give the zero-based page.
		return (int) floor( $before / max( 1, $per_page ) ) + 1;
	}

	/**
	 * Tells whether this site can store an AI proposal (it must be encrypted, never kept in plain text).
	 *
	 * Public and stable: add-ons call it before asking an AI for a fix. The cipher is referenced only here and in
	 * the payload methods above, never on the crash path.
	 *
	 * @return bool
	 */
	public static function can_store_proposals(): bool {
		return Debug_This_Field_Cipher::is_available();
	}
}
