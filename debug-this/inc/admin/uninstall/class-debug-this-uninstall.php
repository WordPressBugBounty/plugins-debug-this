<?php
/**
 * Uninstall functionality of Debug This.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Adds the "Uninstall" tab and removes the plugin data when the plugin is deleted.
 *
 * Removing data is opt-in: the backups table holds copies of wp-config.php (secrets included),
 * so deleting the plugin must never wipe them unless the admin asked for it. The flag is a
 * site option, which on single sites is a plain option and on multisite is network-wide.
 *
 * The cleanup (`run()`) is static and uses literal option names on purpose: it is called from
 * uninstall.php, where the rest of the plugin is not loaded. A unit test keeps the literals in
 * sync with the constants of the classes that own them.
 *
 * Files already written (wp-config.php constants, the .htaccess block, PHP ini lines) are NOT
 * reverted: they are the site's configuration, not plugin data.
 */
class Debug_This_Uninstall {

	/**
	 * Slug of the tab, also the suffix of its render action.
	 *
	 * @var string
	 */
	const TAB_SLUG = 'uninstall';

	/**
	 * Site option holding the "delete everything when the plugin is deleted" choice.
	 *
	 * @var string
	 */
	const OPTION_DELETE_DATA = 'debug_this_delete_data_on_uninstall';

	/**
	 * Action name used by the tab form (admin-post.php) and its nonce.
	 *
	 * @var string
	 */
	const SAVE_ACTION = 'debug_this_save_uninstall';

	/**
	 * Per-site options to delete (mirrors Debug_This_Report_Groups, Debug_This_Versions_Store and Debug_This_File_Versions).
	 *
	 * @var string[]
	 */
	const OPTIONS = [
		'debug_this_hidden_groups',
		'debug_this_db_version',
		'debug_this_file_lock',
		'debug_this_incident_settings',
		'debug_this_incident_notice_state',
		'debug_this_incidents_db_version',
		'debug_this_dropin_version',
	];

	/**
	 * Transient prefixes to delete (the per-tab, per-user notices; mirrors Debug_This_Tab::NOTICE_PREFIX).
	 *
	 * @var string[]
	 */
	const TRANSIENT_PREFIXES = [
		'debug_this_notice_',
	];

	/**
	 * Name of the versions table without the database prefix (mirrors Debug_This_Versions_Store::table()).
	 *
	 * @var string
	 */
	const TABLE_SUFFIX = 'debug_this_file_versions';

	/**
	 * Registers the tab, its render action and the save handler.
	 */
	public function __construct() {
		add_filter( 'debug_this_admin_tabs', [ $this, 'add_tab' ] );
		add_action( 'debug_this_admin_tab_' . self::TAB_SLUG, [ $this, 'render' ] );
		add_action( 'admin_post_' . self::SAVE_ACTION, [ $this, 'handle_save' ] );
	}

	/**
	 * Adds the tab to the admin page navigation.
	 *
	 * On multisite the data is shared by the whole network, so only super admins get the tab.
	 *
	 * @param array $tabs Tabs keyed by slug.
	 * @return array Tabs including this one (unchanged when the user may not use it).
	 */
	public function add_tab( $tabs ): array {
		// A faulty filter chain must not break the page: keep whatever array we were given.
		$tabs = is_array( $tabs ) ? $tabs : [];

		if ( ! $this->can_manage() ) {
			return $tabs;
		}

		$tabs[ self::TAB_SLUG ] = [
			'label'    => __( 'Uninstall', 'debug-this' ),
			'priority' => 90,
			'icon'     => 'dashicons-trash',
		];

		return $tabs;
	}

	/**
	 * Prints the tab: an explanation and the single "delete data on uninstall" checkbox.
	 *
	 * @return void
	 */
	public function render(): void {
		// The page already checks the capability; this stops any other caller of the action.
		if ( ! $this->can_manage() ) {
			return;
		}

		// Read-only flag set by our own redirect, it only toggles a notice.
		if ( isset( $_GET['updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			Debug_This_Admin::render_notice( 'success', __( 'Settings saved.', 'debug-this' ) );
		}

		?>
		<p><?php esc_html_e( 'Choose what happens to the data of Debug This when the plugin is deleted from the Plugins page.', 'debug-this' ); ?></p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ACTION ); ?>" />
			<?php wp_nonce_field( self::SAVE_ACTION ); ?>

			<p>
				<label>
					<input type="checkbox" name="debug_this_delete_data" value="1" <?php checked( self::should_delete_data() ); ?> />
					<?php esc_html_e( 'Delete all Debug This data when the plugin is deleted', 'debug-this' ); ?>
				</label>
			</p>
			<p class="description">
				<?php esc_html_e( 'This removes the settings and every stored backup of wp-config.php, .htaccess and ini files. It cannot be undone.', 'debug-this' ); ?>
			</p>
			<p class="description">
				<?php esc_html_e( 'Changes already written to wp-config.php, .htaccess and ini files are not reverted. Restore a backup first if you want the old content back.', 'debug-this' ); ?>
			</p>

			<?php submit_button( __( 'Save changes', 'debug-this' ) ); ?>
		</form>
		<?php
	}

	/**
	 * Saves the checkbox (admin-post.php handler).
	 *
	 * @return void
	 */
	public function handle_save(): void {
		// Capability first, then the nonce: both must pass before anything is written.
		if ( ! $this->can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'debug-this' ), '', [ 'response' => 403 ] );
		}

		check_admin_referer( self::SAVE_ACTION );

		// Nonce was verified above; only the exact value "1" counts as checked.
		$checked = isset( $_POST['debug_this_delete_data'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['debug_this_delete_data'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		if ( $checked ) {
			update_site_option( self::OPTION_DELETE_DATA, '1' );
		} else {
			// Unchecked means "keep the default": remove the row instead of storing a "0".
			delete_site_option( self::OPTION_DELETE_DATA );
		}

		wp_safe_redirect( add_query_arg( 'updated', '1', Debug_This_Admin::get_tab_url( self::TAB_SLUG ) ) );
		exit;
	}

	/**
	 * Tells whether the admin chose to delete the data when the plugin is deleted.
	 *
	 * Static because uninstall.php calls it without an instance.
	 *
	 * @return bool
	 */
	public static function should_delete_data(): bool {
		return '1' === (string) get_site_option( self::OPTION_DELETE_DATA, '0' );
	}

	/**
	 * Deletes every option, transient and table created by the plugin.
	 *
	 * On multisite the per-site options and transients are removed from every site, then the
	 * network-wide pieces (the flag and the shared versions table) once.
	 *
	 * @return void
	 */
	public static function run(): void {
		if ( is_multisite() ) {
			// number => 0 lifts the default limit of 100 sites; ids only keeps memory low.
			$site_ids = get_sites(
				[
					'fields' => 'ids',
					'number' => 0,
				]
			);

			foreach ( $site_ids as $site_id ) {
				// One-off, runs once when the plugin is deleted. The switch is needed so delete_option() clears
				// each site's own object cache and Debug_This_Incident_Database::drop() uses that site's prefix.
				switch_to_blog( (int) $site_id );
				self::delete_site_data();
				restore_current_blog();
			}
		} else {
			self::delete_site_data();
		}

		// Shared by the whole install (base_prefix), so these run once, not per site.
		delete_site_option( self::OPTION_DELETE_DATA );
		self::drop_table();

		// The fatal-error drop-in is one file for the whole install; only our own (marked) file is removed.
		if ( class_exists( 'Debug_This_Incident_Dropin' ) ) {
			Debug_This_Incident_Dropin::uninstall();
		}
	}

	/**
	 * Deletes the options and transients of the current site.
	 *
	 * @return void
	 */
	private static function delete_site_data(): void {
		global $wpdb;

		// A fixed, short list (see OPTIONS) deleted once at uninstall. delete_option() is kept over a single
		// DELETE ... IN () so the alloptions/notoptions cache is cleared too; a persistent object cache would
		// otherwise keep serving the removed values.
		foreach ( self::OPTIONS as $option ) {
			delete_option( $option );
		}

		// The incidents table is per site (it uses the site's own prefix), so it goes with the site data.
		if ( class_exists( 'Debug_This_Incident_Database' ) ) {
			Debug_This_Incident_Database::drop();
		}

		// Transients live in the options table; match both the value and the timeout row.
		foreach ( self::TRANSIENT_PREFIXES as $prefix ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One-off cleanup, caching makes no sense; the LIKE patterns are escaped and prepared.
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core table name.
					$wpdb->esc_like( '_transient_' . $prefix ) . '%',
					$wpdb->esc_like( '_transient_timeout_' . $prefix ) . '%'
				)
			);
		}
	}

	/**
	 * Drops the file versions table.
	 *
	 * @return void
	 */
	private static function drop_table(): void {
		global $wpdb;

		// Same name as Debug_This_Versions_Store::table(): prefix + constant, never user input.
		$table = $wpdb->base_prefix . self::TABLE_SUFFIX;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Schema change; identifiers cannot be prepared and the name is built from trusted parts.
		$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
	}

	/**
	 * Tells whether the current user may use this tab and its handler.
	 *
	 * `manage_options`, and on multisite also a super admin, because the data belongs to the whole network.
	 *
	 * @return bool
	 */
	protected function can_manage(): bool {
		if ( ! current_user_can( Debug_This_Admin::CAPABILITY ) ) {
			return false;
		}

		return ! is_multisite() || is_super_admin();
	}
}
