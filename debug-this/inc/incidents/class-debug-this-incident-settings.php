<?php
/**
 * Settings of the incident e-mail.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Class Debug_This_Incident_Settings
 *
 * One option holds the on/off switch of the e-mail and the extra recipients. The site admin address
 * always receives the e-mail. The class has no hooks and no output, so the crash-time code can read
 * it safely.
 */
class Debug_This_Incident_Settings {

	/**
	 * Option name of the settings array.
	 *
	 * @var string
	 */
	const OPTION = 'debug_this_incident_settings';

	/**
	 * Most extra recipients accepted.
	 *
	 * @var int
	 */
	const MAX_EMAILS = 10;

	/**
	 * Returns the settings merged over their defaults.
	 *
	 * @return array{email_enabled:bool,emails:string[]}
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, [] );
		$stored = is_array( $stored ) ? $stored : [];

		return [
			// The e-mail is the point of detection, so it starts on.
			'email_enabled' => ! array_key_exists( 'email_enabled', $stored ) || ! empty( $stored['email_enabled'] ),
			'emails'        => isset( $stored['emails'] ) && is_array( $stored['emails'] ) ? array_values( array_filter( $stored['emails'], 'is_string' ) ) : [],
		];
	}

	/**
	 * Whether the incident e-mail is turned on.
	 *
	 * @return bool
	 */
	public static function is_email_enabled(): bool {
		return self::get()['email_enabled'];
	}

	/**
	 * Returns every address that receives incident e-mails: the site admin plus the extras.
	 *
	 * @return string[] Validated, unique addresses.
	 */
	public static function recipients(): array {
		$list = array_merge( [ (string) get_option( 'admin_email' ) ], self::get()['emails'] );
		$seen = [];

		foreach ( $list as $address ) {
			// Validated again at send time: the stored list is never trusted blindly.
			$address = sanitize_email( $address );

			// Addresses are unique ignoring case; the first spelling wins.
			if ( '' !== $address && is_email( $address ) && ! isset( $seen[ strtolower( $address ) ] ) ) {
				$seen[ strtolower( $address ) ] = $address;
			}
		}

		return array_values( $seen );
	}

	/**
	 * Cleans and stores the settings.
	 *
	 * Invalid addresses are dropped (never blocking the save), duplicates and the admin address
	 * are not stored twice, and at most MAX_EMAILS extras are kept.
	 *
	 * @param bool   $enabled Whether the e-mail is on.
	 * @param string $raw     Raw text: addresses separated by commas, spaces or new lines.
	 *
	 * @return void
	 */
	public static function save( bool $enabled, string $raw ): void {
		$admin  = strtolower( (string) get_option( 'admin_email' ) );
		$emails = [];

		foreach ( (array) preg_split( '/[\s,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY ) as $candidate ) {
			$address = sanitize_email( (string) $candidate );
			$key     = strtolower( $address );

			if ( '' !== $address && is_email( $address ) && $key !== $admin && ! isset( $emails[ $key ] ) ) {
				$emails[ $key ] = $address;
			}
		}

		update_option(
			self::OPTION,
			[
				'email_enabled' => $enabled ? 1 : 0,
				'emails'        => array_slice( array_values( $emails ), 0, self::MAX_EMAILS ),
			],
			true
		);
	}
}
