<?php
/**
 * Wires the incident detection into WordPress.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Class Debug_This_Incidents
 *
 * Registers the hooks of the incident feature: the e-mail cron handler and the fallback capture
 * (both needed on every request, front end and cron included), plus the admin-side housekeeping
 * (table, drop-in, pending e-mail). Lite only detects, stores and e-mails incidents: switching a
 * culprit off or fixing it belongs to add-ons that listen to `debug_this_incident_recorded`.
 */
class Debug_This_Incidents {

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function __construct() {
		// The cron event that sends the e-mail runs on any request, so this is not admin-only.
		Debug_This_Incident_Mailer::register_hooks();

		// Fallback for fatals the drop-in cannot see (for example when the drop-in could not be written).
		add_filter( 'wp_php_error_message', [ $this, 'fallback_capture' ], 10, 2 );

		if ( is_admin() ) {
			add_action( 'admin_init', [ $this, 'admin_init' ] );

			// The notice on every admin screen, and its dismiss link.
			new Debug_This_Incident_Notice();
		}
	}

	/**
	 * Plugin activation: creates the table and writes the drop-in.
	 *
	 * @return void
	 */
	public static function activate(): void {
		Debug_This_Incident_Database::install();
		Debug_This_Incident_Dropin::install();
	}

	/**
	 * Plugin deactivation: removes the drop-in, but only when it is ours.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		Debug_This_Incident_Dropin::uninstall();
	}

	/**
	 * Admin housekeeping, for users who can manage options only.
	 *
	 * @return void
	 */
	public function admin_init(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// One autoloaded option read when the table is current.
		Debug_This_Incident_Database::maybe_upgrade();

		// Writes the drop-in after an update or when it went missing, and takes over the old Debug Pro one.
		Debug_This_Incident_Dropin::maybe_refresh();

		// Without WP-Cron nothing would send the queued e-mail, so it is sent here.
		if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON && Debug_This_Incident_Store::notice_state()['pending_mail'] ) {
			Debug_This_Incident_Mailer::flush_pending();
		}
	}

	/**
	 * Records the fatal error that core is about to show its error page for.
	 *
	 * Used only when our drop-in is not in place; otherwise the drop-in already recorded it and a
	 * second record would count the same crash twice.
	 *
	 * @param mixed $message The error page message (returned unchanged).
	 * @param mixed $error   Result of error_get_last(), or null.
	 *
	 * @return mixed The unchanged message.
	 */
	public function fallback_capture( $message, $error ) {
		if ( ! is_array( $error ) || Debug_This_Incident_Dropin::is_ours( false ) ) {
			return $message;
		}

		// A handled error never replaces error_get_last(), so core still sees the ORIGINAL fatal afterwards.
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Intentional: shields error_get_last() for core's handler.
			static function (): bool {
				return true;
			}
		);

		try {
			Debug_This_Incident_Recorder::record( $error );
		} catch ( \Throwable $e ) {
			// The safety net must never turn one failure into two.
			unset( $e );
		}

		restore_error_handler();

		return $message;
	}
}
