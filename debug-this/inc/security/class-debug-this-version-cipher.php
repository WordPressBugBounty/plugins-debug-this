<?php
/**
 * Version cipher: encrypts the stored copies of files that hold secrets (wp-config.php).
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Static, pure cipher for the content column of the versions table (string in, string out).
 *
 * Why: a stored copy of wp-config.php holds the database password, the security keys and any other secret
 * of the site. Left in plain text in the database, anyone who can read that table (SQL injection in another
 * plugin, a leaked dump, a staging copy) would get them. The copy is therefore encrypted, and the key is
 * derived from `AUTH_KEY` and `AUTH_SALT`, which live in wp-config.php on disk and never in the database.
 *
 * Primitives: libsodium `secretbox` (XSalsa20-Poly1305, authenticated) with a fresh random nonce per copy,
 * and HKDF-SHA256 to turn the two salts into the key. Nothing is invented here.
 *
 * Stored format: `dtenc1:` followed by base64( nonce . ciphertext ).
 *
 * Fail closed:
 * - Without libsodium, or without real salts (missing, or shorter than 32 characters, which also rules out
 *   WordPress's "put your unique phrase here" placeholder), nothing can be encrypted and nothing is stored.
 *   WordPress's own `wp_salt()` is deliberately not used: with placeholder salts it falls back to values kept
 *   in the database, which would put the key next to the data.
 * - A stored value that does not carry the format marker is never trusted. This also stops anyone who can
 *   write to the table from planting plain text that a restore would then write into wp-config.php: without
 *   the key they cannot forge a valid ciphertext.
 * - When the salts change, older copies cannot be decrypted. That is accepted: they read as unavailable.
 *
 * No WordPress function and no database access is used, so the class is unit tested without WordPress.
 */
class Debug_This_Version_Cipher {

	/**
	 * Marker that starts every encrypted value (also the format version).
	 *
	 * @var string
	 */
	const PREFIX = 'dtenc1:';

	/**
	 * HKDF context string: keeps this key different from any other use of the same salts.
	 *
	 * @var string
	 */
	const KEY_INFO = 'debug-this-version-cipher-v1';

	/**
	 * Tells whether a copy can be encrypted and decrypted on this site right now.
	 *
	 * @return bool
	 */
	public static function is_available(): bool {
		return null !== self::derive_key();
	}

	/**
	 * Encrypts a file's content for storage.
	 *
	 * @param string $plain File content.
	 * @return string|null The value to store, or null when encryption is not available.
	 */
	public static function encrypt( string $plain ): ?string {
		$key = self::derive_key();

		if ( null === $key ) {
			return null;
		}

		try {
			// A new random nonce for every copy: reusing a nonce with the same key would break secretbox.
			$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = sodium_crypto_secretbox( $plain, $nonce, $key );
		} catch ( Throwable $e ) {
			return null;
		} finally {
			// Do not leave the key in memory longer than needed (a wipe that never throws).
			Debug_This_Cipher_Secrets::wipe( $key );
		}

		// Binary ciphertext must be text to fit the database column; this is not code obfuscation.
		return self::PREFIX . base64_encode( $nonce . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Decrypts a stored value.
	 *
	 * @param string $stored Value read from the database.
	 * @return string|null The file content, or null when the value is not valid ciphertext, was tampered
	 *                     with, or was encrypted with other keys.
	 */
	public static function decrypt( string $stored ): ?string {
		// Plain text in a protected row is never trusted (see the class comment).
		if ( 0 !== strpos( $stored, self::PREFIX ) ) {
			return null;
		}

		// Strict base64, and long enough to hold a nonce plus the authentication tag.
		$raw = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reads our own ciphertext; the result is authenticated before use.

		if ( false === $raw || strlen( $raw ) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
			return null;
		}

		$key = self::derive_key();

		if ( null === $key ) {
			return null;
		}

		try {
			$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

			// False means a wrong key or a modified value: the authentication tag did not match.
			$plain = sodium_crypto_secretbox_open( $cipher, $nonce, $key );
		} catch ( Throwable $e ) {
			// A host without native libsodium can throw here; a value that cannot be opened reads as unavailable.
			$plain = false;
		} finally {
			Debug_This_Cipher_Secrets::wipe( $key );
		}

		return false === $plain ? null : $plain;
	}

	/**
	 * Derives the encryption key from the salts defined in wp-config.php.
	 *
	 * @return string|null 32 raw bytes, or null when libsodium or real salts are missing.
	 */
	private static function derive_key(): ?string {
		if ( ! function_exists( 'sodium_crypto_secretbox' ) ) {
			return null;
		}

		// The salts and `hash_hkdf` are checked in one shared place (same HKDF input as before: the format is frozen).
		return Debug_This_Cipher_Secrets::derive( self::KEY_INFO, SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}
}
