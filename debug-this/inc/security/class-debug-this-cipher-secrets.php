<?php
/**
 * Cipher secrets: reads the site's security keys and derives encryption keys from them.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Internal helper shared by `Debug_This_Version_Cipher` and `Debug_This_Field_Cipher`. Not public API:
 * add-ons must not call it, and it may change.
 *
 * Why: both ciphers must derive their keys from the same place with the same rules, and must wipe them the
 * same way. The key comes from `AUTH_KEY` and `AUTH_SALT`, which live in wp-config.php on disk and never in
 * the database. WordPress's own `wp_salt()` is deliberately not used: with placeholder salts it falls back to
 * values kept in the database, which would put the key next to the data.
 *
 * No WordPress function, no hook and no database access is used, so the class is unit tested without WordPress.
 */
final class Debug_This_Cipher_Secrets {

	/**
	 * Constants (defined in wp-config.php) that every key is derived from.
	 *
	 * @var string[]
	 */
	const KEY_CONSTANTS = [ 'AUTH_KEY', 'AUTH_SALT' ];

	/**
	 * Shortest value accepted for each key constant (WordPress generates 64 characters). This also rules out
	 * WordPress's "put your unique phrase here" placeholder.
	 *
	 * @var int
	 */
	const MIN_SECRET_LENGTH = 32;

	/**
	 * Tells whether a key can be derived on this site right now.
	 *
	 * Both conditions are the ones `derive()` checks, so "available" always means a key can be derived.
	 *
	 * @return bool
	 */
	public static function is_available(): bool {
		return null !== self::usable_material();
	}

	/**
	 * Derives a key for one HKDF info string.
	 *
	 * HKDF-SHA256 over the two salts, joined by NUL. This is byte-for-byte the derivation
	 * `Debug_This_Version_Cipher` has always used, so values it already stored stay readable.
	 *
	 * @param string $info   HKDF info string; each purpose uses its own, so its key differs from every other.
	 * @param int    $length Key length in bytes.
	 * @return string|null Raw key bytes, or null when real salts or `hash_hkdf` are missing.
	 */
	public static function derive( string $info, int $length ): ?string {
		$material = self::usable_material();

		if ( null === $material ) {
			return null;
		}

		return hash_hkdf( 'sha256', $material, $length, $info );
	}

	/**
	 * Wipes a key from memory, as far as PHP allows. Never throws.
	 *
	 * `sodium_memzero()` throws on hosts without the native sodium extension (core's `sodium_compat` does not
	 * implement it), so the fallback overwrites the string by hand.
	 *
	 * @param string $key Key to wipe (passed by reference).
	 * @return void
	 */
	public static function wipe( string &$key ): void {
		if ( '' === $key ) {
			return;
		}

		try {
			sodium_memzero( $key );
		} catch ( Throwable $e ) {
			$key = str_repeat( "\0", strlen( $key ) );
		}
	}

	/**
	 * Returns the key material, but only when it can actually be turned into a key on this host.
	 *
	 * The single rule behind both `is_available()` and `derive()`, so they can never disagree.
	 *
	 * @return string|null The material, or null when the salts are unusable or `hash_hkdf` is missing.
	 */
	private static function usable_material(): ?string {
		return function_exists( 'hash_hkdf' ) ? self::material() : null;
	}

	/**
	 * Reads the key constants and joins them into one key material string.
	 *
	 * @return string|null The material, or null when a constant is missing, not a string or too short.
	 */
	private static function material(): ?string {
		$values = [];

		foreach ( self::KEY_CONSTANTS as $name ) {
			$value = defined( $name ) ? constant( $name ) : null;

			// Strings only, and long enough to be generated salts rather than a placeholder.
			if ( ! is_string( $value ) || strlen( $value ) < self::MIN_SECRET_LENGTH ) {
				return null;
			}

			$values[] = $value;
		}

		// NUL joins the parts so ("ab", "c") and ("a", "bc") cannot produce the same key material.
		return implode( "\0", $values );
	}
}
