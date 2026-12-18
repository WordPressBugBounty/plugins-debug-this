<?php
/**
 * E-mail about a caught incident.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Class Debug_This_Incident_Mailer
 *
 * Sends a plain-text e-mail to the site admin and the extra recipients. Nothing is sent from the
 * crashing request: the recorder only queues a WP-Cron event, because the failing plugin may be the
 * very one that handles mail. All text passes through the redactor, never contains request bodies,
 * cookies or query strings, and is plain text so nothing can inject markup.
 *
 * The "what was done" line is read from the incident when the mail is sent (5 seconds after the
 * crash), so an outcome that Debug Pro wrote meanwhile is part of the message.
 */
class Debug_This_Incident_Mailer {

	/**
	 * Registers the cron handler that sends the e-mail of one incident.
	 *
	 * @return void
	 */
	public static function register_hooks(): void {
		add_action( Debug_This_Incident_Recorder::HOOK_EMAIL, [ self::class, 'send_incident' ] );
	}

	/**
	 * Cron handler: sends the "an error was caught" e-mail of one incident.
	 *
	 * @param mixed $id Incident id.
	 *
	 * @return void
	 */
	public static function send_incident( $id ): void {
		$incident = Debug_This_Incident_Store::get( is_string( $id ) ? $id : '' );

		if ( null === $incident || empty( $incident['email_pending'] ) ) {
			return;
		}

		$lines = [
			__( 'A PHP fatal error was caught on your site.', 'debug-this' ),
			'',
			self::row( __( 'Time', 'debug-this' ), self::format_time( (int) $incident['time'] ) ),
			self::row( __( 'Plugin or theme', 'debug-this' ), self::culprit_text( $incident ) ),
			self::row( __( 'Error', 'debug-this' ), $incident['error_type'] . ': ' . $incident['message'] ),
			self::row( __( 'File', 'debug-this' ), $incident['file'] . ' (' . __( 'line', 'debug-this' ) . ' ' . (int) $incident['line'] . ')' ),
			self::row( __( 'Request', 'debug-this' ), '' !== (string) $incident['url'] ? $incident['url'] : '-' ),
			self::row( __( 'What was done', 'debug-this' ), Debug_This_Incident_Labels::action( $incident ) ),
			self::row( __( 'Times it happened', 'debug-this' ), (string) (int) $incident['count'] ),
			'',
			__( 'Review it here:', 'debug-this' ),
			Debug_This_Admin::get_tab_url( 'incidents' ),
		];

		$sent = self::deliver(
			/* translators: %s: plugin or theme name. */
			sprintf( __( 'Fatal error in %s', 'debug-this' ), '' !== (string) $incident['culprit_name'] ? $incident['culprit_name'] : __( 'your site', 'debug-this' ) ),
			implode( "\n", $lines )
		);

		// A failed send stays pending, so the next admin page load can retry it.
		if ( $sent ) {
			Debug_This_Incident_Store::update(
				$incident['id'],
				[
					'email_pending' => false,
					'emailed_at'    => time(),
				]
			);
		}

		self::refresh_pending_flag();
	}

	/**
	 * Sends queued e-mails when WP-Cron is disabled (admin_init fallback).
	 *
	 * @return void
	 */
	public static function flush_pending(): void {
		foreach ( Debug_This_Incident_Store::all() as $incident ) {
			if ( ! empty( $incident['email_pending'] ) ) {
				self::send_incident( (string) $incident['id'] );
			}
		}
	}

	/**
	 * Sends one message to every valid recipient.
	 *
	 * @param string $subject Subject (one line).
	 * @param string $body    Plain-text body.
	 *
	 * @return bool Whether WordPress accepted the message.
	 */
	private static function deliver( string $subject, string $body ): bool {
		// Turned off by the owner: the message counts as handled, so it does not stay pending forever.
		if ( ! Debug_This_Incident_Settings::is_email_enabled() ) {
			return true;
		}

		$recipients = Debug_This_Incident_Settings::recipients();

		if ( empty( $recipients ) ) {
			return false;
		}

		$site    = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
		$subject = '[' . $site . '] Debug This: ' . $subject;

		// One line only, so nothing can inject a header through the subject.
		$subject = trim( (string) preg_replace( '/[\r\n]+/', ' ', Debug_This_Incident_Redactor::redact_text( $subject ) ) );

		return (bool) wp_mail( $recipients, $subject, Debug_This_Incident_Redactor::redact_text( $body ) );
	}

	/**
	 * Clears the "mail waiting" flag when no incident is waiting any more.
	 *
	 * @return void
	 */
	private static function refresh_pending_flag(): void {
		foreach ( Debug_This_Incident_Store::all() as $incident ) {
			if ( ! empty( $incident['email_pending'] ) ) {
				return;
			}
		}

		Debug_This_Incident_Store::set_pending_mail( false );
	}

	/**
	 * Formats one "Label: value" line.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 *
	 * @return string
	 */
	private static function row( string $label, string $value ): string {
		return $label . ': ' . $value;
	}

	/**
	 * Formats a time in the site's timezone.
	 *
	 * @param int $time Unix time.
	 *
	 * @return string
	 */
	private static function format_time( int $time ): string {
		return wp_date( 'Y-m-d H:i:s T', $time );
	}

	/**
	 * Describes the culprit: name, slug and version.
	 *
	 * @param array<string,mixed> $incident An incident.
	 *
	 * @return string
	 */
	private static function culprit_text( array $incident ): string {
		if ( '' === (string) $incident['culprit_slug'] ) {
			return __( 'Not identified', 'debug-this' );
		}

		$version = '' !== (string) $incident['culprit_version'] ? ' v' . $incident['culprit_version'] : '';

		return $incident['culprit_name'] . ' (' . $incident['culprit_type'] . ': ' . $incident['culprit_slug'] . ')' . $version;
	}
}
