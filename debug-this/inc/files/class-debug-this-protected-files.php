<?php
/**
 * Protected files: which managed files are stored encrypted in the versions table.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Policy for the content column of the versions table: decides which files are encrypted and applies the cipher.
 *
 * Why: a stored copy of wp-config.php holds the database password, the security keys and any other secret of
 * the site, so it is encrypted (see `Debug_This_Version_Cipher`). Every other managed file is stored as it is.
 * The policy lives here, apart from the cipher, so the cipher stays a pure string-in, string-out primitive.
 *
 * No WordPress function and no database access is used, so the class is unit tested without WordPress.
 */
final class Debug_This_Protected_Files {

	/**
	 * Base names (lower case) of the files whose stored copies are encrypted.
	 *
	 * @var string[]
	 */
	const PROTECTED_BASENAMES = [ 'wp-config.php' ];

	/**
	 * Tells whether the stored copies of a file are encrypted.
	 *
	 * @param string $path Path of the managed file (root-relative or absolute).
	 * @return bool
	 */
	public static function protects( string $path ): bool {
		$basename = strtolower( basename( str_replace( '\\', '/', $path ) ) );

		return in_array( $basename, self::PROTECTED_BASENAMES, true );
	}

	/**
	 * Returns the value to store for a file's content: encrypted when the file is protected, as it is otherwise.
	 *
	 * @param string $path    Path of the managed file (root-relative or absolute).
	 * @param string $content Plain file content.
	 * @return string|null The value to store, or null when the file must be encrypted and cannot be.
	 */
	public static function seal( string $path, string $content ): ?string {
		return self::protects( $path ) ? Debug_This_Version_Cipher::encrypt( $content ) : $content;
	}

	/**
	 * Returns the plain content of a stored value: decrypted when the file is protected, as it is otherwise.
	 *
	 * @param string $path   Path of the managed file (root-relative or absolute).
	 * @param string $stored Value read from the database.
	 * @return string|null The file content, or null when a protected value cannot be decrypted.
	 */
	public static function open( string $path, string $stored ): ?string {
		return self::protects( $path ) ? Debug_This_Version_Cipher::decrypt( $stored ) : $stored;
	}
}
