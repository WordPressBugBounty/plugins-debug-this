<?php
/**
 * Reports tab: chooses which groups of reports are listed.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Class Debug_This_Reports_Tab
 *
 * One checkbox per group of reports. A checked group is listed in the admin bar and in the debug window
 * sidebar. The groups the user unchecked are stored (not the shown ones), so groups added by future
 * extensions are visible by default and a fresh install behaves exactly as before.
 */
class Debug_This_Reports_Tab extends Debug_This_Tab {

	/**
	 * Slug of the tab.
	 *
	 * @var string
	 */
	const TAB_SLUG = 'reports';

	/**
	 * On multisite the tab shows server details and network-wide data, so only super admins may use it.
	 *
	 * @var bool
	 */
	const SUPER_ADMIN_ONLY = true;

	/**
	 * Action name used by the form (admin-post.php) and its nonce.
	 *
	 * @var string
	 */
	const SAVE_ACTION = 'debug_this_save_reports';

	/**
	 * Registers the tab, its content and the save handler.
	 */
	public function __construct() {
		parent::__construct();

		// The form posts to admin-post.php, so the save can redirect before any output.
		add_action( 'admin_post_' . self::SAVE_ACTION, [ $this, 'handle_save' ] );
	}

	/**
	 * Returns the tab definition (label, order and icon).
	 *
	 * @return array{label:string,priority:int,icon:string}
	 */
	public static function get_definition(): array {
		return [
			'label'    => __( 'Reports', 'debug-this' ),
			'priority' => 30,
			'icon'     => 'dashicons-chart-bar',
		];
	}

	/**
	 * Prints the tab: one checkbox per group of reports.
	 *
	 * @return void
	 */
	public function render(): void {
		$groups = Debug_This_Report_Groups::get_known();
		// array_flip() makes a set: the group names are the KEYS, the values are meaningless (get_hidden() returns strings only).
		// Test membership with isset( $hidden[ $group ] ), not in_array().
		$hidden = array_flip( Debug_This_Report_Groups::get_hidden() );

		$this->render_notice();

		?>
		<p><?php esc_html_e( 'Choose which groups of reports are listed in the admin bar menu and in the debug window sidebar.', 'debug-this' ); ?></p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ACTION ); ?>" />
			<?php wp_nonce_field( self::SAVE_ACTION ); ?>

			<table class="widefat striped" style="max-width:600px;">
				<tbody>
					<?php foreach ( $groups as $group => $count ) { ?>
						<tr>
							<td>
								<label>
									<input
										type="checkbox"
										name="debug_this_groups[]"
										value="<?php echo esc_attr( $group ); ?>"
										<?php checked( ! isset( $hidden[ $group ] ) ); ?>
									/>
									<?php echo esc_html( $group ); ?>
								</label>
							</td>
							<td>
								<?php
								/* translators: %d: number of reports in the group. */
								echo esc_html( sprintf( _n( '%d report', '%d reports', $count, 'debug-this' ), $count ) );
								?>
							</td>
						</tr>
					<?php } ?>
				</tbody>
			</table>

			<?php submit_button( __( 'Save changes', 'debug-this' ) ); ?>
		</form>
		<?php
	}

	/**
	 * Saves the tab (admin-post.php handler).
	 *
	 * Unchecked groups are stored as hidden (see Debug_This_Report_Groups).
	 *
	 * @return void
	 */
	public function handle_save(): void {
		// Capability first, then the nonce: both must pass before anything is written.
		$this->authorize( self::SAVE_ACTION );

		// Nonce was verified above; the values are sanitized and then matched against a whitelist.
		$checked = isset( $_POST['debug_this_groups'] ) && is_array( $_POST['debug_this_groups'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			? array_map( 'sanitize_text_field', wp_unslash( $_POST['debug_this_groups'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			: [];

		// Every known group that was not checked is hidden; unknown posted values are ignored.
		Debug_This_Report_Groups::save_visible( $checked );

		$this->finish( 'success', __( 'Settings saved.', 'debug-this' ) );
	}
}
