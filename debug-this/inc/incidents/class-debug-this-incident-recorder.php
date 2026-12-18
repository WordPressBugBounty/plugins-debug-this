<?php
/**
 * Crash-time recording: turns a fatal error into a stored incident.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Class Debug_This_Incident_Recorder
 *
 * Runs inside the shutdown function of a request that died with a PHP fatal error, so it does the
 * minimum and nothing slow or risky: classify the error, save the incident, tell add-ons about it.
 * Lite never changes the site here. No HTTP request and no e-mail happen in this request either:
 * the e-mail is queued for WP-Cron, because the failing plugin may be the very one that sends mail.
 *
 * Add-ons (Debug Pro) listen to the `debug_this_incident_recorded` action to deactivate the culprit
 * and write the outcome back through Debug_This_Incident_Store::update().
 */
class Debug_This_Incident_Recorder {

	/**
	 * Error types that count as a crash.
	 *
	 * @var int[]
	 */
	const HANDLED_TYPES = [ E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_RECOVERABLE_ERROR, E_USER_ERROR ];

	/**
	 * Cron hook that sends the e-mail of an incident.
	 *
	 * @var string
	 */
	const HOOK_EMAIL = 'debug_this_send_incident_email';

	/**
	 * Records the error that ended the request.
	 *
	 * @param array{type?:int,message?:string,file?:string,line?:int} $error Result of error_get_last().
	 *
	 * @return void
	 */
	public static function record( array $error ): void {
		// WP-CLI has no visitors to protect, and core's handler skips it too.
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return;
		}

		$type = (int) ( $error['type'] ?? 0 );

		if ( ! in_array( $type, self::HANDLED_TYPES, true ) ) {
			return;
		}

		$message = (string) ( $error['message'] ?? '' );
		$file    = (string) ( $error['file'] ?? '' );
		$line    = (int) ( $error['line'] ?? 0 );
		$culprit = Debug_This_Culprit_Detector::detect( $file );

		// Lite only states the facts. The reason says why no culprit can be blamed, if that is so;
		// an add-on that acts on the incident replaces it with its own outcome.
		$reason = '';

		if ( '' === $culprit['type'] ) {
			$reason = $culprit['reason'];
		} elseif ( self::is_resource_error( $message ) ) {
			// A memory or time limit says little about the file itself, which may be perfectly fine.
			$reason = 'resource_limit';
		}

		$now      = time();
		$incident = [
			'id'                => '',
			'hash'              => md5( $culprit['type'] . '|' . $culprit['slug'] . '|' . $file . '|' . $line . '|' . $message ),
			'time'              => $now,
			'last_time'         => $now,
			'count'             => 1,
			'error_type'        => self::type_label( $type ),
			'message'           => substr( Debug_This_Incident_Redactor::redact_text( $message ), 0, 2000 ),
			'file'              => self::relative_path( $file ),
			'line'              => $line,
			'url'               => self::request_path(),
			'culprit_type'      => $culprit['type'],
			'culprit_slug'      => $culprit['slug'],
			'culprit_name'      => $culprit['name'],
			'culprit_version'   => $culprit['version'],
			'culprit_basename'  => $culprit['basename'],
			'culprit_active'    => $culprit['active'],
			'culprit_protected' => $culprit['protected'],
			'action'            => 'none',
			'reason'            => $reason,
			'previous'          => [],
			'status'            => 'detected',
			'emailed_at'        => 0,
			'email_pending'     => false,
		];

		$stored   = Debug_This_Incident_Store::add_or_bump( $incident );
		$incident = $stored['incident'];

		try {
			/**
			 * Fires after an incident was stored, still inside the request that crashed.
			 *
			 * Debug Pro uses it to switch the culprit off and to write the outcome back with
			 * Debug_This_Incident_Store::update(). It fires for a repeat of a known error too
			 * ($is_new is false), because the culprit may have been switched on again meanwhile.
			 * Callbacks must be fast, must not send e-mail or make HTTP requests, and any exception
			 * they throw is caught so the recording can finish.
			 *
			 * @param array<string,mixed> $incident The stored incident.
			 * @param bool                $is_new   Whether this crash created the incident (false: a repeat).
			 */
			do_action( 'debug_this_incident_recorded', $incident, $stored['is_new'] );
		} catch ( \Throwable $e ) {
			// A faulty add-on must not stop the e-mail and the notice. Plain error_log() works this early.
			error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Intentional: the only safe place to report a failure inside the crash handler.
				sprintf(
					'Debug This: an incident add-on failed (%1$s: %2$s in %3$s:%4$d).',
					get_class( $e ),
					$e->getMessage(),
					$e->getFile(),
					$e->getLine()
				)
			);
		}

		// An add-on may have changed the row (action, status), so the e-mail and the notice use the fresh one.
		$fresh    = Debug_This_Incident_Store::get( (string) $incident['id'] );
		$incident = null !== $fresh ? $fresh : $incident;

		self::maybe_queue_email( $incident, $stored['is_new'], $now );

		if ( $stored['is_new'] ) {
			Debug_This_Incident_Store::raise_notice( $incident );
		}
	}

	/**
	 * Queues the incident e-mail: one per distinct error per hour.
	 *
	 * A repeat inside that hour only raises the counter. An e-mail that is still queued counts as
	 * sent, so a burst of repeats cannot queue it twice.
	 *
	 * @param array<string,mixed> $incident The incident (fresh from the store).
	 * @param bool                $is_new   Whether this crash created the incident.
	 * @param int                 $now      Unix time of the crash.
	 *
	 * @return void
	 */
	private static function maybe_queue_email( array $incident, bool $is_new, int $now ): void {
		if ( ! Debug_This_Incident_Settings::is_email_enabled() ) {
			return;
		}

		$due = $is_new || ( empty( $incident['email_pending'] ) && ( $now - (int) ( $incident['emailed_at'] ?? 0 ) ) >= HOUR_IN_SECONDS );

		if ( ! $due ) {
			return;
		}

		Debug_This_Incident_Store::update( (string) $incident['id'], [ 'email_pending' => true ] );
		Debug_This_Incident_Store::set_pending_mail( true );
		wp_schedule_single_event( $now + 5, self::HOOK_EMAIL, [ (string) $incident['id'] ] );
	}

	/**
	 * Whether the message is a memory-limit or time-limit fatal.
	 *
	 * @param string $message The error message.
	 *
	 * @return bool
	 */
	private static function is_resource_error( string $message ): bool {
		return false !== stripos( $message, 'Allowed memory size' ) || false !== stripos( $message, 'Maximum execution time' );
	}

	/**
	 * Returns a readable label for an error type.
	 *
	 * @param int $type PHP error constant.
	 *
	 * @return string
	 */
	private static function type_label( int $type ): string {
		$labels = [
			E_ERROR             => 'Fatal error',
			E_PARSE             => 'Parse error',
			E_CORE_ERROR        => 'Core error',
			E_COMPILE_ERROR     => 'Compile error',
			E_RECOVERABLE_ERROR => 'Recoverable fatal error',
			E_USER_ERROR        => 'User error',
		];

		return $labels[ $type ] ?? 'Error';
	}

	/**
	 * Shortens an absolute path to one relative to wp-content (or the site root).
	 *
	 * Keeps the server's folder layout out of the stored incident and the e-mails.
	 *
	 * @param string $file Absolute path.
	 *
	 * @return string
	 */
	private static function relative_path( string $file ): string {
		$path = wp_normalize_path( $file );

		// wp-content first, then the site root. PHP reports the REAL path of the failing file, so
		// each base is tried as configured and with its symlinks resolved; otherwise a symlinked
		// wp-content would never match and the folder would be lost.
		foreach ( [ WP_CONTENT_DIR, ABSPATH ] as $base ) {
			foreach ( array_unique( [ $base, (string) realpath( $base ) ] ) as $candidate ) {
				if ( '' === $candidate ) {
					continue;
				}

				$prefix = trailingslashit( wp_normalize_path( $candidate ) );

				if ( 0 === strpos( $path, $prefix ) ) {
					return substr( $path, strlen( $prefix ) );
				}
			}
		}

		return basename( $path );
	}

	/**
	 * Returns the path of the failing request, without the query string.
	 *
	 * Query strings can carry tokens and keys, so they are never stored.
	 *
	 * @return string
	 */
	private static function request_path(): string {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below, and only the path is kept.

		if ( ! is_string( $uri ) ) {
			return '';
		}

		$path = wp_parse_url( $uri, PHP_URL_PATH );

		return is_string( $path ) ? substr( sanitize_text_field( $path ), 0, 200 ) : '';
	}
}
