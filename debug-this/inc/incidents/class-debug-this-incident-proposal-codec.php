<?php
/**
 * Incident proposal codec: turns an AI proposal into the encrypted value stored with an incident, and back.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Internal (not public API): proposal array <-> stored string, bound to the incident id.
 *
 * Why: a proposal holds the full source of up to three files, with their real secrets, and the owner (or
 * Autonomous WP, unattended) later writes it into a plugin or theme file. It is therefore stored encrypted
 * and authenticated through `Debug_This_Field_Cipher`, and a plain-text proposal found anywhere is never trusted.
 *
 * The stored value is the cipher's text of `{"v":1,"proposal":{...}}`. `v` is the inner shape version: a new
 * shape gets `v` 2, and `open()` keeps a mapper for every older one. An unknown `v` reads as unreadable, never
 * as a partial value. The incident id is bound by the cipher, so it is not repeated in the envelope.
 *
 * This class is referenced only from the payload methods of `Debug_This_Incident_Store`, never from the crash path.
 */
final class Debug_This_Incident_Proposal_Codec {

	/**
	 * Cipher context of an incident proposal. Permanent: never rename it or change its meaning.
	 *
	 * @var string
	 */
	const CONTEXT = 'debug_this_incident_proposal';

	/**
	 * Inner shape version written by this release.
	 *
	 * @var int
	 */
	const VERSION = 1;

	/**
	 * Shape of an incident id (12 hexadecimal characters, see `Debug_This_Incident_Store`).
	 *
	 * @var string
	 */
	const ID_PATTERN = '/^[a-f0-9]{12}$/D';

	/**
	 * Payload keys that are derived from the proposal column and must never be trusted from the payload JSON.
	 *
	 * @var string[]
	 */
	const DERIVED_KEYS = [ 'proposal', 'proposal_unreadable', 'proposal_stored' ];

	/**
	 * Encrypts a proposal for the incident's `proposal` column.
	 *
	 * @param string              $id       Incident id.
	 * @param array<string,mixed> $proposal Proposal (cause, explanation, files, hashes, ...).
	 * @return string|null The value to store, or null when the id is invalid or encryption is not possible.
	 */
	public static function seal( string $id, array $proposal ): ?string {
		if ( 1 !== preg_match( self::ID_PATTERN, $id ) ) {
			return null;
		}

		// Same flags as the payload encoder: malware with invalid UTF-8 must not make the seal fail.
		$json = wp_json_encode(
			[
				'v'        => self::VERSION,
				'proposal' => $proposal,
			],
			JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR
		);

		if ( ! is_string( $json ) ) {
			return null;
		}

		return Debug_This_Field_Cipher::encrypt( $json, self::CONTEXT, $id );
	}

	/**
	 * Decrypts a stored proposal.
	 *
	 * @param string $id     Incident id.
	 * @param string $stored Value read from the `proposal` column.
	 * @return array<string,mixed>|null The proposal, or null when it cannot be read (other keys, changed value,
	 *                                  another incident, unknown shape version).
	 */
	public static function open( string $id, string $stored ): ?array {
		if ( 1 !== preg_match( self::ID_PATTERN, $id ) ) {
			return null;
		}

		$json = Debug_This_Field_Cipher::decrypt( $stored, self::CONTEXT, $id );

		if ( null === $json ) {
			return null;
		}

		$data = json_decode( $json, true );

		// Strict check on the shape version: a future shape is unreadable here, never a partial value.
		if ( ! is_array( $data ) || 1 !== ( $data['v'] ?? null ) || ! is_array( $data['proposal'] ?? null ) ) {
			return null;
		}

		return $data['proposal'];
	}

	/**
	 * Removes every proposal-derived key from a payload.
	 *
	 * @param array<string,mixed> $payload Payload array.
	 * @return array<string,mixed>
	 */
	public static function strip( array $payload ): array {
		return array_diff_key( $payload, array_flip( self::DERIVED_KEYS ) );
	}

	/**
	 * Adds the decrypted proposal (or the unreadable flag) to a payload read from the database.
	 *
	 * @param string              $id      Incident id.
	 * @param array<string,mixed> $payload Payload decoded from the `payload` column.
	 * @param string|null         $stored  Value of the `proposal` column.
	 * @return array<string,mixed>
	 */
	public static function attach( string $id, array $payload, ?string $stored ): array {
		// A plain-text proposal, or a planted flag, in the payload JSON is never trusted.
		$payload = self::strip( $payload );

		if ( null === $stored || '' === $stored ) {
			return $payload;
		}

		$proposal = self::open( $id, $stored );

		if ( null === $proposal ) {
			$payload['proposal_unreadable'] = true;
		} else {
			$payload['proposal'] = $proposal;
		}

		return $payload;
	}
}
