<?php
/**
 * Backups tab: lists every backed-up file and restores, downloads or wipes its versions.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Adds the "Backups" tab to Tools > Debug This.
 *
 * The tab shows one row per managed file with a dropdown of its versions. Nothing here
 * reads or writes a site file directly: a restore is handed to
 * `Debug_This_File_Versions::restore()` (which backs up, writes safely, checks the site and
 * rolls back), a download only streams the content stored in the versions table.
 *
 * Security model:
 * - Every handler checks, in this order: capability (plus super admin on multisite), nonce, input.
 * - The only input is a version id (a positive integer). The browser never sends a path:
 *   the file name and the content always come from the stored row.
 * - Version content is never printed in HTML; it only leaves through the download response.
 * - The download filename is rebuilt from a whitelist of characters, so header injection is impossible.
 */
class Debug_This_Backups_Tab extends Debug_This_Tab {

	/**
	 * Slug of the tab (the `tab` query argument and the render action suffix).
	 *
	 * @var string
	 */
	const TAB_SLUG = 'backups';

	/**
	 * On multisite there is one shared set of files for the whole network, so only super admins may use the tab.
	 *
	 * @var bool
	 */
	const SUPER_ADMIN_ONLY = true;

	/**
	 * Action name (and nonce action) of the restore handler.
	 *
	 * @var string
	 */
	const RESTORE_ACTION = 'debug_this_restore_version';

	/**
	 * Action name (and nonce action) of the download handler.
	 *
	 * @var string
	 */
	const DOWNLOAD_ACTION = 'debug_this_download_version';

	/**
	 * Action name (and nonce action) of the "Delete all backups" handler.
	 *
	 * @var string
	 */
	const DELETE_ACTION = 'debug_this_delete_backups';

	/**
	 * Action name (and nonce action) of the "Delete" (single version) handler.
	 *
	 * @var string
	 */
	const DELETE_VERSION_ACTION = 'debug_this_delete_version';

	/**
	 * Name of the single-version delete nonce field (see RESTORE_NONCE_FIELD).
	 *
	 * @var string
	 */
	const DELETE_VERSION_NONCE_FIELD = '_wpnonce_delete_version';

	/**
	 * Name of the restore nonce field. The Restore and Download buttons live in one form,
	 * so each button has its own nonce field (a nonce is bound to its action).
	 *
	 * @var string
	 */
	const RESTORE_NONCE_FIELD = '_wpnonce_restore';

	/**
	 * Name of the download nonce field (see RESTORE_NONCE_FIELD).
	 *
	 * @var string
	 */
	const DOWNLOAD_NONCE_FIELD = '_wpnonce_download';

	/**
	 * Registers the tab, its render action, the three handlers and the script.
	 */
	public function __construct() {
		parent::__construct();
		add_action( 'admin_post_' . self::RESTORE_ACTION, [ $this, 'handle_restore' ] );
		add_action( 'admin_post_' . self::DOWNLOAD_ACTION, [ $this, 'handle_download' ] );
		add_action( 'admin_post_' . self::DELETE_ACTION, [ $this, 'handle_delete_all' ] );
		add_action( 'admin_post_' . self::DELETE_VERSION_ACTION, [ $this, 'handle_delete_version' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
	}

	/**
	 * Returns the tab definition (label, order and icon).
	 *
	 * @return array{label:string,priority:int,icon:string}
	 */
	public static function get_definition(): array {
		return [
			'label'    => __( 'Backups', 'debug-this' ),
			'priority' => 50,
			'icon'     => 'dashicons-backup',
		];
	}

	/**
	 * Loads the confirmation script, only on Tools > Debug This > Backups.
	 *
	 * @return void
	 */
	public function enqueue_assets(): void {
		if ( ! $this->is_screen() ) {
			return;
		}

		// The confirmation text lives in data attributes, so no inline JavaScript is needed.
		wp_enqueue_script(
			'debug-this-admin-js',
			DEBUG_THIS_URL . 'assets/js/debug-this-admin.js',
			[],
			DEBUG_THIS_VERSION,
			true
		);
	}

	/**
	 * Prints the tab: the last notice, the table of files and the "Delete all backups" form.
	 *
	 * @return void
	 */
	public function render(): void {
		$files = Debug_This_File_Versions::instance()->list_files();

		?>
		<div class="debug-this-backups">
			<?php $this->render_notice(); ?>

			<p>
				<?php esc_html_e( 'Every change made from this plugin keeps a copy of the file here first. Pick a version and restore it, or download it to keep it offline.', 'debug-this' ); ?>
			</p>
			<p>
				<?php esc_html_e( 'Backups contain everything the file contains, including secrets such as the database password and the security salts. Treat them like the live file.', 'debug-this' ); ?>
			</p>

			<?php if ( [] === $files ) { ?>
				<p><em><?php esc_html_e( 'No backups yet. A file appears here after it is saved from the Configurations tab.', 'debug-this' ); ?></em></p>
			<?php } else { ?>
				<?php
				// Only when a wp-config.php backup exists, so the notice is never noise.
				if ( $this->has_encrypted_files( $files ) ) {
					Debug_This_Admin::render_notice(
						'info',
						__( 'Backups of wp-config.php are stored encrypted in the database. The key comes from AUTH_KEY and AUTH_SALT in wp-config.php, which are never stored in the database. If you change those security keys, the older wp-config.php backups can no longer be restored or downloaded. A copy you download is not encrypted.', 'debug-this' )
					);
				}
				?>
				<?php $this->render_table( $files ); ?>
				<?php $this->render_delete_form(); ?>
			<?php } ?>
		</div>
		<?php
	}

	/**
	 * Restores a version (admin-post.php handler).
	 *
	 * Flow: capability, nonce, version id, then the versions service does everything else.
	 * Only the id is sent to the service: the file and the content come from the stored row.
	 *
	 * @return void
	 */
	public function handle_restore(): void {
		// Capability first (plus super admin on multisite), then the nonce.
		$this->authorize( self::RESTORE_ACTION, self::RESTORE_NONCE_FIELD );

		$version_id = $this->get_posted_version_id();

		// A missing or malformed id can only come from a forged request: do not call the service.
		if ( 0 === $version_id ) {
			$this->finish( 'error', __( 'The version to restore was not found.', 'debug-this' ) );
		}

		// Only the id and the user are passed: the service reads the path and content from the row.
		$result = Debug_This_File_Versions::instance()->restore(
			$version_id,
			[ 'user_id' => get_current_user_id() ]
		);

		$notice = $this->notice_from_result( $result );

		$this->finish( $notice['type'], $notice['message'], $notice['details'] );
	}

	/**
	 * Sends a version to the browser as a file download (admin-post.php handler).
	 *
	 * Flow: capability, nonce, version id, read the row, send. The filename is built from the stored
	 * path and version number only. Nothing is printed before the headers.
	 *
	 * @return void
	 */
	public function handle_download(): void {
		$this->authorize( self::DOWNLOAD_ACTION, self::DOWNLOAD_NONCE_FIELD );

		$version_id = $this->get_posted_version_id();
		$row        = $version_id > 0 ? Debug_This_File_Versions::instance()->get_version( $version_id ) : null;

		// An encrypted copy whose keys changed cannot be read: explain it instead of a misleading 404.
		if ( Debug_This_Versions_Store::is_unreadable( $row ) ) {
			wp_die( esc_html__( 'This backup can no longer be downloaded: it was encrypted with security keys that are no longer in wp-config.php.', 'debug-this' ), '', [ 'response' => 410 ] );
		}

		// Unknown id: a plain 404 page, no file and no stored content leaves.
		if ( null === $row || ! isset( $row['file_path'], $row['content'] ) ) {
			wp_die( esc_html__( 'The backup version was not found.', 'debug-this' ), '', [ 'response' => 404 ] );
		}

		$this->send_download( $this->build_download_filename( $row ), (string) $row['content'] );
	}

	/**
	 * Deletes every stored version (admin-post.php handler of "Delete all backups").
	 *
	 * @return void
	 */
	public function handle_delete_all(): void {
		$this->authorize( self::DELETE_ACTION );

		$deleted = $this->delete_all_versions();

		if ( 1 > $deleted ) {
			$this->finish( 'info', __( 'There were no backups to delete.', 'debug-this' ) );
		}

		$this->finish(
			'success',
			sprintf(
				/* translators: %d: number of deleted backup versions. */
				_n( '%d backup version was deleted.', '%d backup versions were deleted.', $deleted, 'debug-this' ),
				$deleted
			)
		);
	}

	/**
	 * Reads the posted version id.
	 *
	 * Only a plain run of digits is accepted (no sign, no decimals, no spaces). Anything else,
	 * including 0, reads as 0, which every caller treats as "not found". Call after the nonce check.
	 *
	 * @return int Positive version row id, 0 when missing or malformed.
	 */
	protected function get_posted_version_id(): int {
		// The nonce was verified by authorize(); the value is validated as digits below.
		$raw = isset( $_POST['version_id'] ) && is_string( $_POST['version_id'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			? sanitize_text_field( wp_unslash( $_POST['version_id'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			: '';

		// ctype_digit() is strict on strings; the length cap keeps the cast far from integer overflow.
		if ( '' === $raw || 12 < strlen( $raw ) || ! ctype_digit( $raw ) ) {
			return 0;
		}

		return (int) $raw;
	}

	/**
	 * Deletes every stored version (overridable so tests do not need a database).
	 *
	 * @return int Number of deleted rows.
	 */
	protected function delete_all_versions(): int {
		return Debug_This_Versions_Store::delete_all();
	}

	/**
	 * Builds the download file name from a stored row: `{basename}.v{version}.{Ymd-His UTC}.bak`.
	 *
	 * The base name comes from the stored path (never from the request). It goes through
	 * `sanitize_file_name()` and then a strict whitelist, so quotes, backslashes, CR/LF and any
	 * other character that could break out of the header are replaced. The `.bak` suffix stops
	 * the saved file from being run by accident.
	 *
	 * @param array $row Version row with `file_path`, `version` and `created_at` (UTC).
	 * @return string Safe ASCII file name.
	 */
	protected function build_download_filename( array $row ): string {
		// Basename first: a stored path such as "../x" can never add directories to the name.
		$base = sanitize_file_name( basename( (string) ( $row['file_path'] ?? '' ) ) );

		// Whitelist on top of core's cleaning: header values must be plain ASCII without quotes or control characters.
		$base = preg_replace( '/[^A-Za-z0-9._-]+/', '_', $base );
		$base = is_string( $base ) && '' !== trim( $base, '._-' ) ? $base : 'file';

		return sprintf(
			'%1$s.v%2$d.%3$s.bak',
			$base,
			(int) ( $row['version'] ?? 0 ),
			gmdate( 'Ymd-His', $this->to_timestamp( (string) ( $row['created_at'] ?? '' ) ) )
		);
	}

	/**
	 * Returns the response headers of a download.
	 *
	 * Kept separate from sending so tests can read them. `attachment` plus `nosniff` stop the
	 * browser from rendering the file, and the no-cache headers keep secrets out of shared caches.
	 *
	 * @param string $filename Safe file name from build_download_filename().
	 * @param int    $length   Content length in bytes.
	 * @return string[] Header lines.
	 */
	protected function get_download_headers( string $filename, int $length ): array {
		return [
			'Content-Type: application/octet-stream',
			'Content-Disposition: attachment; filename="' . $filename . '"',
			'X-Content-Type-Options: nosniff',
			'Cache-Control: no-store, no-cache, must-revalidate, max-age=0',
			'Pragma: no-cache',
			'Content-Length: ' . $length,
		];
	}

	/**
	 * Sends the file to the browser and ends the request.
	 *
	 * Overridable so tests can capture the call instead of sending real headers and exiting.
	 * Any buffered output (notices, stray whitespace) is discarded first, otherwise it would
	 * corrupt the file and block the headers.
	 *
	 * @param string $filename Safe file name.
	 * @param string $content  Raw file content.
	 * @return void
	 */
	protected function send_download( string $filename, string $content ): void {
		// Drop every output buffer; stop if one cannot be removed so the loop can never spin forever.
		while ( ob_get_level() > 0 ) {
			if ( ! ob_end_clean() ) {
				break;
			}
		}

		// Once output has started the headers can no longer be set: refuse instead of leaking a broken file.
		if ( headers_sent() ) {
			wp_die( esc_html__( 'The download could not be started because the page had already started sending output.', 'debug-this' ), '', [ 'response' => 500 ] );
		}

		foreach ( $this->get_download_headers( $filename, strlen( $content ) ) as $header ) {
			header( $header );
		}

		// Raw file bytes by design: escaping would corrupt the download. The headers above make
		// the browser save it as an opaque attachment and never render it.
		echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Converts a UTC `Y-m-d H:i:s` database value to a Unix timestamp.
	 *
	 * @param string $utc Date as stored (UTC).
	 * @return int Timestamp, 0 when the value is empty or cannot be read.
	 */
	protected function to_timestamp( string $utc ): int {
		if ( '' === $utc ) {
			return 0;
		}

		// The database value carries no zone, so say it is UTC explicitly.
		$time = strtotime( $utc . ' UTC' );

		return false === $time ? 0 : $time;
	}

	/**
	 * Formats a UTC database date in the site timezone.
	 *
	 * @param string|null $utc Date as stored (UTC).
	 * @return string Plain text (escape on output).
	 */
	protected function format_date( ?string $utc ): string {
		$time = $this->to_timestamp( (string) $utc );

		if ( 0 === $time ) {
			return __( 'Unknown date', 'debug-this' );
		}

		// wp_date() converts the timestamp to the timezone set in Settings > General.
		$date = wp_date( 'Y-m-d H:i', $time );

		return is_string( $date ) ? $date : __( 'Unknown date', 'debug-this' );
	}

	/**
	 * Returns the label of a version status.
	 *
	 * @param string $status `pending`, `working` or `failed`.
	 * @param bool   $verbose Whether to explain a failed status (used in the dropdown).
	 * @return string Plain text (escape on output).
	 */
	protected function status_label( string $status, bool $verbose = false ): string {
		if ( 'working' === $status ) {
			return __( 'Working', 'debug-this' );
		}

		if ( 'failed' === $status ) {
			return $verbose
				? __( 'FAILED - the site stopped answering with this version', 'debug-this' )
				: __( 'Failed', 'debug-this' );
		}

		if ( 'pending' === $status ) {
			return __( 'Pending', 'debug-this' );
		}

		return __( 'Unknown', 'debug-this' );
	}

	/**
	 * Turns the restore result into a notice (the shared outcome logic lives in the base class).
	 *
	 * @param Debug_This_Save_Result $result Result of the restore.
	 * @return array{type: string, message: string, details: string[]}
	 */
	protected function notice_from_result( Debug_This_Save_Result $result ): array {
		return $this->result_notice(
			$result,
			[
				'working'     => __( 'The version was restored and the site still answers.', 'debug-this' ),
				'rolled_back' => __( 'The version was NOT restored: the site stopped answering after the restore, so the previous file was put back automatically.', 'debug-this' ),
				'failed'      => __( 'The restored version broke the site and the previous file could NOT be put back automatically. Restore it by hand now.', 'debug-this' ),
				'pending'     => __( 'The version was restored but could not be confirmed as working (status: pending).', 'debug-this' ),
				'incomplete'  => __( 'The restore did not finish cleanly. The file may have been changed: check the site and read the details below.', 'debug-this' ),
				'none'        => __( 'The version was not restored.', 'debug-this' ),
			]
		);
	}

	/**
	 * Prints the table: one row per managed file.
	 *
	 * @param array[] $files Rows from `Debug_This_File_Versions::list_files()`.
	 * @return void
	 */
	protected function render_table( array $files ): void {
		// One nonce per button: both buttons share a form, but a nonce is bound to its action.
		$restore_nonce  = wp_create_nonce( self::RESTORE_ACTION );
		$download_nonce = wp_create_nonce( self::DOWNLOAD_ACTION );
		$delete_nonce   = wp_create_nonce( self::DELETE_VERSION_ACTION );

		?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'File', 'debug-this' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Latest backup', 'debug-this' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Latest working backup', 'debug-this' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Actions', 'debug-this' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				foreach ( array_values( $files ) as $index => $file ) {
					// Skip a malformed row instead of printing a broken one.
					if ( ! is_array( $file ) || ! isset( $file['file_path'], $file['latest'] ) || ! is_string( $file['file_path'] ) || ! is_array( $file['latest'] ) ) {
						continue;
					}

					$this->render_row( (int) $index, $file, $restore_nonce, $download_nonce, $delete_nonce );
				}
				?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Prints the row of one file.
	 *
	 * @param int    $index          Row position, used to build unique element ids.
	 * @param array  $file           `file_path`, `latest` and `latest_working` as returned by the service.
	 * @param string $restore_nonce  Nonce for the restore action.
	 * @param string $download_nonce Nonce for the download action.
	 * @param string $delete_nonce   Nonce for the single-version delete action.
	 * @return void
	 */
	protected function render_row( int $index, array $file, string $restore_nonce, string $download_nonce, string $delete_nonce = '' ): void {
		$latest         = $file['latest'];
		$latest_working = isset( $file['latest_working'] ) && is_array( $file['latest_working'] ) ? $file['latest_working'] : null;
		$versions       = Debug_This_File_Versions::instance()->list_versions( $file['file_path'] );
		$select_id      = 'debug-this-backups-version-' . $index;
		$note           = isset( $latest['note'] ) && is_string( $latest['note'] ) ? $latest['note'] : '';

		?>
		<tr>
			<td><code><?php echo esc_html( $file['file_path'] ); ?></code></td>
			<td>
				<?php echo esc_html( $this->format_date( $latest['created_at'] ?? null ) ); ?>
				&middot;
				<strong><?php echo esc_html( $this->status_label( (string) ( $latest['status'] ?? '' ) ) ); ?></strong>
				<?php if ( '' !== $note ) { ?>
					<br /><span class="description"><?php echo esc_html( $note ); ?></span>
				<?php } ?>
			</td>
			<td>
				<?php
				if ( null === $latest_working ) {
					esc_html_e( 'None', 'debug-this' );
				} else {
					echo esc_html( $this->format_date( $latest_working['created_at'] ?? null ) );
				}
				?>
			</td>
			<td class="text-right">
				<?php if ( [] === $versions ) { ?>
					<em><?php esc_html_e( 'No versions available.', 'debug-this' ); ?></em>
				<?php } else { ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php
						// Hidden inputs without an id: wp_nonce_field() would repeat the same id in every row.
						?>
						<input type="hidden" name="<?php echo esc_attr( self::RESTORE_NONCE_FIELD ); ?>" value="<?php echo esc_attr( $restore_nonce ); ?>" />
						<input type="hidden" name="<?php echo esc_attr( self::DOWNLOAD_NONCE_FIELD ); ?>" value="<?php echo esc_attr( $download_nonce ); ?>" />
						<input type="hidden" name="<?php echo esc_attr( self::DELETE_VERSION_NONCE_FIELD ); ?>" value="<?php echo esc_attr( $delete_nonce ); ?>" />

						<label class="screen-reader-text" for="<?php echo esc_attr( $select_id ); ?>">
							<?php
							/* translators: %s: file path. */
							echo esc_html( sprintf( __( 'Version of %s', 'debug-this' ), $file['file_path'] ) );
							?>
						</label>
						<select id="<?php echo esc_attr( $select_id ); ?>" name="version_id">
							<?php foreach ( $versions as $version ) { ?>
								<?php $this->render_version_option( $version ); ?>
							<?php } ?>
						</select>

						<?php
						// The buttons carry the action name: the browser submits the clicked button's name and value.
						// The confirmation text is read by assets/js/debug-this-admin.js (no inline JavaScript).
						?>
						<button type="submit" class="button" name="action" value="<?php echo esc_attr( self::RESTORE_ACTION ); ?>" data-debug-this-confirm="<?php echo esc_attr__( 'Restore the selected version? The current file is replaced (a backup of it is kept) and the site is checked afterwards.', 'debug-this' ); ?>">
							<?php esc_html_e( 'Restore', 'debug-this' ); ?>
						</button>
						<button type="submit" class="button" name="action" value="<?php echo esc_attr( self::DOWNLOAD_ACTION ); ?>" data-debug-this-confirm="<?php echo esc_attr__( 'This file contains secrets such as the database password and the security salts. Download it only to a computer you trust and keep it safe. Continue?', 'debug-this' ); ?>">
							<?php esc_html_e( 'Download', 'debug-this' ); ?>
						</button>
						<?php // Deletes only the selected stored copy: the live file is never touched. ?>
						<button type="submit" class="button" name="action" value="<?php echo esc_attr( self::DELETE_VERSION_ACTION ); ?>" data-debug-this-confirm="<?php echo esc_attr__( 'Delete the selected backup version? This cannot be undone, and this version can no longer be restored. The live file is not changed.', 'debug-this' ); ?>">
							<?php esc_html_e( 'Delete', 'debug-this' ); ?>
						</button>
					</form>
				<?php } ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Prints one `<option>` of the version dropdown: `vN · date · status`.
	 *
	 * The value is the version row id (an integer), the only thing a handler accepts.
	 *
	 * @param array $version Version row without content.
	 * @return void
	 */
	protected function render_version_option( array $version ): void {
		// A row without a usable id could never be restored, so it is not offered.
		$id = isset( $version['id'] ) ? (int) $version['id'] : 0;

		if ( $id < 1 ) {
			return;
		}

		$status = isset( $version['status'] ) && is_string( $version['status'] ) ? $version['status'] : '';
		$note   = isset( $version['note'] ) && is_string( $version['note'] ) ? $version['note'] : '';

		// Failed versions are labelled loudly: restoring one is allowed but rarely a good idea.
		$label = sprintf(
			'v%1$d · %2$s · %3$s',
			(int) ( $version['version'] ?? 0 ),
			$this->format_date( isset( $version['created_at'] ) ? (string) $version['created_at'] : null ),
			$this->status_label( $status, true )
		);

		?>
		<option value="<?php echo esc_attr( (string) $id ); ?>"<?php echo '' !== $note ? ' title="' . esc_attr( $note ) . '"' : ''; ?>><?php echo esc_html( $label ); ?></option>
		<?php
	}

	/**
	 * Prints the "Delete all backups" form.
	 *
	 * @return void
	 */
	protected function render_delete_form(): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::DELETE_ACTION ); ?>" />
			<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( self::DELETE_ACTION ) ); ?>" />
			<p class="description">
				<?php esc_html_e( 'Backups hold copies of your site files, including secrets. Delete them when you no longer need them.', 'debug-this' ); ?>
			</p>
			<p class="submit">
				<button type="submit" class="button button-secondary" data-debug-this-confirm="<?php echo esc_attr__( 'Delete ALL backups? This cannot be undone, and earlier versions can no longer be restored.', 'debug-this' ); ?>">
					<?php esc_html_e( 'Delete all backups', 'debug-this' ); ?>
				</button>
			</p>
		</form>
		<?php
	}

	/**
	 * Deletes one stored version (admin-post.php handler of the row "Delete" button).
	 *
	 * Flow: capability, nonce, version id, delete the row. Only the id is read from the request.
	 * The live file on disk is never touched, only the stored copy is removed.
	 *
	 * @return void
	 */
	public function handle_delete_version(): void {
		$this->authorize( self::DELETE_VERSION_ACTION, self::DELETE_VERSION_NONCE_FIELD );

		$version_id = $this->get_posted_version_id();

		// A missing or malformed id can only come from a forged request: nothing to delete.
		if ( 0 === $version_id ) {
			$this->finish( 'error', __( 'The version to delete was not found.', 'debug-this' ) );
		}

		if ( ! $this->delete_version( $version_id ) ) {
			$this->finish( 'error', __( 'The version could not be deleted. It may have been removed already.', 'debug-this' ) );
		}

		$this->finish( 'success', __( 'The backup version was deleted.', 'debug-this' ) );
	}

	/**
	 * Deletes one stored version (overridable so tests do not need a database).
	 *
	 * @param int $version_id Version row id.
	 * @return bool True when a row was deleted.
	 */
	protected function delete_version( int $version_id ): bool {
		return Debug_This_Versions_Store::delete( $version_id );
	}

	/**
	 * Tells whether any listed file has its backups stored encrypted.
	 *
	 * @param array[] $files Rows from `Debug_This_File_Versions::list_files()`.
	 * @return bool
	 */
	protected function has_encrypted_files( array $files ): bool {
		foreach ( $files as $file ) {
			if ( is_array( $file ) && isset( $file['file_path'] ) && is_string( $file['file_path'] ) && Debug_This_Protected_Files::protects( $file['file_path'] ) ) {
				return true;
			}
		}

		return false;
	}
}
