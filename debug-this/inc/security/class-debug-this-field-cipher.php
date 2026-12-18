<?php
/**
 * Field cipher: public API that encrypts and authenticates a value for one purpose and one record.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Static, pure cipher for values stored in the database (string in, string out). Public, stable API:
 * Debug This uses it for its own data, and add-ons call it directly (see docs/hooks.md, "Encryption at rest").
 *
 * Why: anyone who can read a table (SQL injection in another plugin, a leaked dump, a staging copy) must not
 * read what is stored there, and anyone who can write it must not be able to plant a value that the site then
 * trusts. The value is encrypted and authenticated (AEAD) with a key derived from `AUTH_KEY` and `AUTH_SALT`,
 * which live in wp-config.php on disk and never in the database.
 *
 * Primitives: XChaCha20-Poly1305 (libsodium) with a fresh random nonce per value, and HKDF-SHA256 for the key.
 * Nothing is invented here.
 *
 * Context and binding:
 * - The context names the purpose (chosen by the caller, for example `debug_this_incident_proposal`). Each
 *   context gets its own key, so values of one purpose can never be read as another.
 * - The binding is the id of the record the value belongs to. A value only decrypts with the binding it was
 *   encrypted with, so a ciphertext copied to another record is rejected.
 * Both are part of the authenticated data, which is not stored.
 *
 * Stored format: `dtfld1:` followed by base64( nonce (24 bytes) . ciphertext . tag (16 bytes) ).
 *
 * Fail closed: every failure (missing salts, wrong key, context or binding, modified value, unknown format)
 * returns null. The class never returns plain text it was not asked to decrypt, never throws, and never
 * returns, logs or prints key material.
 *
 * Format rules for every future version (never break them):
 * - The prefix is the format version. A new algorithm, nonce size, authenticated-data layout, encoding or key
 *   derivation gets a new prefix and a new entry in `READERS`. `encrypt()` writes the newest, `decrypt()` reads
 *   every prefix ever released, and a reader is never removed.
 * - Contexts and bindings belong to the callers; this class never lists or renames them.
 * - There is deliberately no filter or action anywhere in this class: a hooked callback could swap the key or
 *   capture plain text.
 *
 * No WordPress function and no database access is used, so the class is unit tested without WordPress.
 */
final class Debug_This_Field_Cipher {

	/**
	 * Marker that starts every value written by this version (also the format version). Never reused.
	 *
	 * @var string
	 */
	const PREFIX = 'dtfld1:';

	/**
	 * HKDF info prefix; the context is appended, so every context derives a different key.
	 *
	 * @var string
	 */
	const KEY_INFO = 'debug-this-field-cipher-v1:';

	/**
	 * Key length in bytes (XChaCha20-Poly1305). Own constant, so the format does not depend on the sodium implementation.
	 *
	 * @var int
	 */
	const KEY_BYTES = 32;

	/**
	 * Nonce length in bytes (XChaCha20-Poly1305).
	 *
	 * @var int
	 */
	const NONCE_BYTES = 24;

	/**
	 * Authentication tag length in bytes (Poly1305).
	 *
	 * @var int
	 */
	const TAG_BYTES = 16;

	/**
	 * Shape of a context: 3 to 63 characters, lower case, digits and underscores, starting with a letter.
	 * May only be widened in a later version, never narrowed.
	 *
	 * @var string
	 */
	const CONTEXT_PATTERN = '/^[a-z][a-z0-9_]{2,62}$/D'; // The D modifier: `$` must not accept a trailing newline.

	/**
	 * Shape of a binding: 1 to 64 characters of letters, digits, underscore and hyphen (no `|`).
	 * May only be widened in a later version, never narrowed.
	 *
	 * @var string
	 */
	const BINDING_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/D'; // The D modifier: `$` must not accept a trailing newline.

	/**
	 * Every prefix ever released, with the method that reads it. A reader is never removed.
	 *
	 * @var string[]
	 */
	const READERS = [
		'dtfld1:' => 'open_v1',
	];

	/**
	 * Tells whether values can be both encrypted and decrypted on this site right now.
	 *
	 * @return bool
	 */
	public static function is_available(): bool {
		if ( ! Debug_This_Cipher_Secrets::is_available() ) {
			return false;
		}

		$functions = [
			'sodium_crypto_aead_xchacha20poly1305_ietf_encrypt',
			'sodium_crypto_aead_xchacha20poly1305_ietf_decrypt',
			'sodium_bin2base64',
			'sodium_base642bin',
		];

		foreach ( $functions as $function ) {
			if ( ! function_exists( $function ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Encrypts a value for storage.
	 *
	 * An empty string is valid input; callers decide whether to call this for it.
	 *
	 * @param string $plain   Value to protect.
	 * @param string $context Purpose of the value (must match CONTEXT_PATTERN; start it with your plugin slug).
	 * @param string $binding Id of the record the value belongs to (must match BINDING_PATTERN).
	 * @return string|null The value to store (starts with `dtfld1:`), or null when encryption is not possible.
	 *                     Never plain text.
	 */
	public static function encrypt( string $plain, string $context, string $binding ): ?string {
		if ( ! self::accepts( $context, $binding ) ) {
			return null;
		}

		$key = '';

		try {
			$key = (string) Debug_This_Cipher_Secrets::derive( self::KEY_INFO . $context, self::KEY_BYTES );

			if ( '' === $key ) {
				return null;
			}

			// A new random nonce for every value: reusing a nonce with the same key would break the cipher.
			$nonce  = random_bytes( self::NONCE_BYTES );
			$sealed = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt( $plain, self::authenticated_data( $context, $binding ), $nonce, $key );
			$text   = sodium_bin2base64( $nonce . $sealed, SODIUM_BASE64_VARIANT_ORIGINAL );
		} catch ( Throwable $e ) {
			return null;
		} finally {
			// Do not leave the key in memory longer than needed.
			Debug_This_Cipher_Secrets::wipe( $key );
		}

		return self::PREFIX . $text;
	}

	/**
	 * Decrypts a stored value.
	 *
	 * @param string $stored  Value read from the database.
	 * @param string $context Purpose the value was encrypted for.
	 * @param string $binding Id of the record the value was encrypted for.
	 * @return string|null The plain value, or null on any failure: other security keys, a modified value, another
	 *                     context or binding, or an unknown format. Never returns its input.
	 */
	public static function decrypt( string $stored, string $context, string $binding ): ?string {
		if ( ! self::accepts( $context, $binding ) ) {
			return null;
		}

		foreach ( self::READERS as $prefix => $reader ) {
			if ( 0 === strpos( $stored, $prefix ) ) {
				return self::$reader( substr( $stored, strlen( $prefix ) ), $context, $binding );
			}
		}

		// Plain text, a value of another format, or a future prefix this version does not know.
		return null;
	}

	/**
	 * Reads a `dtfld1:` value (the part after the prefix).
	 *
	 * @param string $body    Base64 text after the prefix.
	 * @param string $context Purpose the value was encrypted for.
	 * @param string $binding Id of the record the value was encrypted for.
	 * @return string|null The plain value, or null on any failure.
	 */
	private static function open_v1( string $body, string $context, string $binding ): ?string {
		$key = '';

		try {
			// Throws on invalid base64, which reads as unavailable.
			$raw = sodium_base642bin( $body, SODIUM_BASE64_VARIANT_ORIGINAL );

			// Long enough to hold a nonce plus the authentication tag.
			if ( strlen( $raw ) < self::NONCE_BYTES + self::TAG_BYTES ) {
				return null;
			}

			$key = (string) Debug_This_Cipher_Secrets::derive( self::KEY_INFO . $context, self::KEY_BYTES );

			if ( '' === $key ) {
				return null;
			}

			// False means a wrong key, context or binding, or a modified value: the tag did not match.
			$plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
				substr( $raw, self::NONCE_BYTES ),
				self::authenticated_data( $context, $binding ),
				substr( $raw, 0, self::NONCE_BYTES ),
				$key
			);
		} catch ( Throwable $e ) {
			return null;
		} finally {
			Debug_This_Cipher_Secrets::wipe( $key );
		}

		return false === $plain ? null : $plain;
	}

	/**
	 * Tells whether a call can proceed: valid context, valid binding and a working cipher.
	 *
	 * @param string $context Purpose of the value.
	 * @param string $binding Id of the record.
	 * @return bool
	 */
	private static function accepts( string $context, string $binding ): bool {
		return 1 === preg_match( self::CONTEXT_PATTERN, $context )
			&& 1 === preg_match( self::BINDING_PATTERN, $binding )
			&& self::is_available();
	}

	/**
	 * Builds the authenticated data: authenticated with the value, never stored.
	 *
	 * Neither the context nor the binding can contain `|`, so two different pairs never give the same string.
	 *
	 * @param string $context Purpose of the value.
	 * @param string $binding Id of the record.
	 * @return string
	 */
	private static function authenticated_data( string $context, string $binding ): string {
		return self::PREFIX . $context . '|' . $binding;
	}
}
