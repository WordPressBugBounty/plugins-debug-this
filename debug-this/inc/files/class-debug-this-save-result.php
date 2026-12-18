<?php
/**
 * Save result: the small value object every file write returns.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Immutable outcome of `Debug_This_File_Versions::save()` / `restore()`.
 *
 * This is the contract Debug Pro and Autonomous WP build on:
 * - `status`      `working` (saved and verified, or nothing to change), `failed` (the change broke
 *                 the site and was rolled back), `pending` (saved but not confirmed: `verify`
 *                 was off, or the site was already failing before the change) or `error`
 *                 (nothing usable happened, see `message`).
 * - `version_id`  Row id of the version this result is about, 0 when none was stored.
 * - `rolled_back` True when the file was put back automatically.
 * - `message`     Human-readable, translated, plain text (callers escape it on output).
 */
final class Debug_This_Save_Result {

	/**
	 * Statuses a result can have.
	 *
	 * @var string[]
	 */
	const STATUSES = [ 'working', 'failed', 'pending', 'error' ];

	/**
	 * Outcome: `working`, `failed`, `pending` or `error`.
	 *
	 * @var string
	 */
	public readonly string $status;

	/**
	 * Row id of the version concerned, 0 when none.
	 *
	 * @var int
	 */
	public readonly int $version_id;

	/**
	 * Whether the file was restored automatically.
	 *
	 * @var bool
	 */
	public readonly bool $rolled_back;

	/**
	 * Human-readable message (plain text, not escaped).
	 *
	 * @var string
	 */
	public readonly string $message;

	/**
	 * Builds the result.
	 *
	 * @param string $status      One of `STATUSES`; anything else becomes `error` (fail closed).
	 * @param int    $version_id  Row id, negative values become 0.
	 * @param bool   $rolled_back Whether the file was restored automatically.
	 * @param string $message     Human-readable message.
	 */
	public function __construct( string $status, int $version_id = 0, bool $rolled_back = false, string $message = '' ) {
		// An unknown status must never look like a success to a caller.
		$this->status      = in_array( $status, self::STATUSES, true ) ? $status : 'error';
		$this->version_id  = max( 0, $version_id );
		$this->rolled_back = $rolled_back;
		$this->message     = $message;
	}
}
