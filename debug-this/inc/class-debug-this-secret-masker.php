<?php
/**
 * Hides the values of secrets (passwords, keys, salts, tokens) in the debug reports.
 *
 * Loaded from inc/bootstrap.php; used by the reports that list constants, options and server variables.
 *
 * @package Debug_This
 */

defined( 'ABSPATH' ) || die();

/**
 * Replaces the value of every secret-looking name with a fixed placeholder.
 *
 * A report is a page of the admin's session: it can be shared on a screen, saved, or read through a script
 * that ran in that session. Seeing that DB_PASSWORD or AUTH_KEY is set is useful; seeing its value is not.
 * Developers who need the real values can switch the masking off with the `debug_this_mask_secrets` filter.
 */
final class Debug_This_Secret_Masker {

	/**
	 * Text shown instead of a secret value.
	 *
	 * @var string
	 */
	const PLACEHOLDER = '[hidden]';

	/**
	 * Exact names that carry credentials but do not match the secret-name pattern.
	 *
	 * @var string[]
	 */
	const EXTRA_NAMES = [ 'HTTP_COOKIE', 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION', 'PHP_AUTH_PW', 'PHP_AUTH_DIGEST', 'AUTH_PASSWORD' ];

	/**
	 * Masks the secrets of a list of values keyed by name.
	 *
	 * Empty values and booleans are kept, so the report still shows that a secret is missing or false.
	 *
	 * @param array $values Values keyed by constant, option or variable name.
	 * @return array The same list with the secret values replaced.
	 */
	public static function mask( array $values ): array {
		if ( ! self::is_enabled() ) {
			return $values;
		}

		foreach ( $values as $name => $value ) {
			if ( self::is_secret_name( (string) $name ) && self::has_content( $value ) ) {
				$values[ $name ] = self::PLACEHOLDER;
			}
		}

		return $values;
	}

	/**
	 * Masks one value that belongs to a name.
	 *
	 * @param string $name  Constant, option or variable name.
	 * @param mixed  $value Its value.
	 * @return mixed The placeholder for a secret that has content, the value otherwise.
	 */
	public static function mask_value( string $name, $value ) {
		$masked = self::mask( [ $name => $value ] );

		return $masked[ $name ];
	}

	/**
	 * Tells whether a name looks like a secret.
	 *
	 * Uses the pattern of the incident redactor (one list of secret words for the whole plugin) plus a few
	 * exact request-header names.
	 *
	 * @param string $name Constant, option or variable name.
	 * @return bool
	 */
	public static function is_secret_name( string $name ): bool {
		if ( in_array( strtoupper( $name ), self::EXTRA_NAMES, true ) ) {
			return true;
		}

		return 1 === preg_match( '/' . Debug_This_Incident_Redactor::SECRET_NAME . '/i', $name );
	}

	/**
	 * Tells whether masking is on.
	 *
	 * @return bool
	 */
	private static function is_enabled(): bool {
		/**
		 * Filters whether the reports hide the values of secrets (default true).
		 *
		 * @param bool $enabled Whether secrets are masked.
		 */
		return (bool) apply_filters( 'debug_this_mask_secrets', true );
	}

	/**
	 * Tells whether a value holds something worth hiding (not empty, not a boolean).
	 *
	 * @param mixed $value Value to test.
	 * @return bool
	 */
	private static function has_content( $value ): bool {
		return ! is_bool( $value ) && null !== $value && '' !== $value && [] !== $value;
	}
}
