<?php
/**
 * Fatal error handler used by the wp-content/fatal-error-handler.php drop-in.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Class Debug_This_Fatal_Handler
 *
 * WordPress loads the drop-in before any plugin, so this file is required directly by the drop-in
 * (nothing else of the plugin is loaded yet) and must not depend on any other plugin class until
 * handle() runs. It extends core's handler and calls it afterwards, so core's recovery mode and its
 * technical-difficulties screen keep working exactly as before.
 */
class Debug_This_Fatal_Handler extends WP_Fatal_Error_Handler {

	/**
	 * Files the recording needs, relative to the plugin folder, in load order.
	 *
	 * @var string[]
	 */
	const CRASH_FILES = [
		'inc/incidents/class-debug-this-incident-database.php',
		'inc/incidents/class-debug-this-incident-store.php',
		'inc/incidents/class-debug-this-incident-redactor.php',
		'inc/incidents/class-debug-this-culprit-detector.php',
		'inc/incidents/class-debug-this-incident-settings.php',
		'inc/incidents/class-debug-this-incident-recorder.php',
	];

	/**
	 * Absolute path of the Debug This folder, with a trailing slash.
	 *
	 * @var string
	 */
	private string $plugin_path;

	/**
	 * Remembers where the plugin lives, so its classes can be loaded on demand.
	 *
	 * @param string $plugin_path Absolute path of the Debug This folder.
	 */
	public function __construct( string $plugin_path ) {
		// The drop-in is built at wp-settings.php:69, before formatting.php loads, so trailingslashit()
		// does not exist yet. Plain PHP does the same job: strip any trailing slashes, add exactly one.
		$this->plugin_path = rtrim( $plugin_path, '/\\' ) . '/';
	}

	/**
	 * Runs on shutdown: records the incident first, then lets core show its error screen.
	 *
	 * @return void
	 */
	public function handle() {
		// Same guards as core: our own sandboxed checks and maintenance mode are not crashes to react to.
		if ( ! ( defined( 'WP_SANDBOX_SCRAPING' ) && WP_SANDBOX_SCRAPING ) && ! wp_is_maintenance_mode() ) {
			$this->record();
		}

		parent::handle();
	}

	/**
	 * Core only treats some types as crashes; E_CORE_ERROR is added on top.
	 *
	 * @param array $error Result of error_get_last().
	 *
	 * @return bool
	 */
	protected function should_handle_error( $error ) {
		if ( isset( $error['type'] ) && E_CORE_ERROR === $error['type'] ) {
			return true;
		}

		return parent::should_handle_error( $error );
	}

	/**
	 * Hands the error to the recorder, and never lets a problem in it escape.
	 *
	 * @return void
	 */
	private function record(): void {
		$error = error_get_last();

		if ( null === $error || ! $this->should_handle_error( $error ) ) {
			return;
		}

		// A handled error never replaces error_get_last(), so core still sees the ORIGINAL fatal
		// afterwards. Without this, a notice inside the recording would hide the crash from core.
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Intentional: shields error_get_last() for core's handler.
			static function (): bool {
				return true;
			}
		);

		try {
			// The plugin may not have loaded yet when the crash happened early.
			if ( ! class_exists( 'Debug_This_Incident_Recorder', false ) ) {
				foreach ( self::CRASH_FILES as $relative ) {
					require_once $this->plugin_path . $relative;
				}
			}

			Debug_This_Incident_Recorder::record( $error );
		} catch ( \Throwable $e ) {
			// The safety net must never turn one failure into two: nothing is rethrown and nothing is
			// shown to the visitor. The problem goes to the PHP error log, though, so incidents never
			// vanish without a trace. error_log() is plain PHP, so it also works this early.
			error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Intentional: the only safe place to report a failure inside the crash handler.
				sprintf(
					'Debug This: recording failed (%1$s: %2$s in %3$s:%4$d).',
					get_class( $e ),
					$e->getMessage(),
					$e->getFile(),
					$e->getLine()
				)
			);
		}

		restore_error_handler();
	}
}
