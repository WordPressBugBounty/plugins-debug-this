<?php
/**
 * Save options: the validated options of one file save or restore.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Immutable, normalised options of `Debug_This_File_Versions::save()` / `restore()`.
 *
 * Callers (the admin handlers, Debug Pro, Autonomous WP) pass a loose array; this class turns it into a
 * typed value once, so the save flow never re-checks the shape of an option.
 *
 * Accepted keys of the array:
 * - `source`        Allow-listed version source (see `Debug_This_Versions_Store::normalise_source()`), else `other`.
 * - `verify`        Check the site before and after the write. On unless explicitly turned off.
 * - `note`          Short text stored with the version.
 * - `user_id`       Author of the version. An explicit value wins (Autonomous WP passes 0), else the current user.
 * - `expected_hash` sha256 of the file content the new content was built from. When set and the file on disk
 *                   differs, nothing is written.
 */
final class Debug_This_Save_Options {

	/**
	 * Version source: `configurations`, `restore`, `pro`, `autonomous` or `other`.
	 *
	 * @var string
	 */
	public readonly string $source;

	/**
	 * Whether the site is checked before and after the write.
	 *
	 * @var bool
	 */
	public readonly bool $verify;

	/**
	 * Short text stored with the version.
	 *
	 * @var string
	 */
	public readonly string $note;

	/**
	 * Author of the version, 0 for none.
	 *
	 * @var int
	 */
	public readonly int $user_id;

	/**
	 * Lowercase sha256 of the content the change was built from, or null when no check was requested.
	 *
	 * @var string|null
	 */
	public readonly ?string $expected_hash;

	/**
	 * Normalises the raw options.
	 *
	 * @param array $options Raw options, see the class comment for the keys.
	 */
	public function __construct( array $options ) {
		$source = isset( $options['source'] ) && is_string( $options['source'] ) ? $options['source'] : '';

		// User id: explicit value wins (Autonomous WP passes 0); otherwise the logged-in user, if any.
		if ( isset( $options['user_id'] ) ) {
			$user_id = max( 0, (int) $options['user_id'] );
		} else {
			$user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		}

		// Null means "not requested". A value that is set but not a string becomes '', which never equals
		// a sha256 hex digest, so a malformed hash fails the save instead of silently skipping the check.
		$expected_hash = null;

		if ( isset( $options['expected_hash'] ) ) {
			$expected_hash = is_string( $options['expected_hash'] ) ? strtolower( trim( $options['expected_hash'] ) ) : '';
		}

		// The store owns the allow-list rule (and its filter) and re-checks it, so both always agree.
		$this->source = Debug_This_Versions_Store::normalise_source( $source );
		// Verification is on unless explicitly turned off.
		$this->verify        = (bool) ( $options['verify'] ?? true );
		$this->note          = isset( $options['note'] ) && is_scalar( $options['note'] ) ? trim( (string) $options['note'] ) : '';
		$this->user_id       = $user_id;
		$this->expected_hash = $expected_hash;
	}
}
