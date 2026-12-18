<?php
/**
 * Works out which plugin or theme a fatal error belongs to.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Class Debug_This_Culprit_Detector
 *
 * Only the file of the error decides (never a guess from a stack trace), so a plugin is never
 * blamed because it merely called code that failed elsewhere. Anything ambiguous is reported as
 * "not identified". Lite only records the result; Debug Pro uses it to decide what to switch off.
 *
 * This code runs inside a crashing request: it uses only core functions that are loaded early.
 */
class Debug_This_Culprit_Detector {

	/**
	 * Slugs of the recovery tools themselves: they are flagged "protected" and never switched off.
	 *
	 * @var string[]
	 */
	const PROTECTED_SLUGS = [ 'debug-pro', 'debug-this' ];

	/**
	 * Identifies the plugin or theme that owns a file.
	 *
	 * @param string $file Absolute path from the error.
	 *
	 * @return array{type:string,slug:string,name:string,version:string,basename:string,active:bool,protected:bool,reason:string,root:string}
	 *         "type" is empty when nothing could be identified, and "reason" then says why.
	 */
	public static function detect( string $file ): array {
		$result = [
			'type'      => '',
			'slug'      => '',
			'name'      => '',
			'version'   => '',
			'basename'  => '',
			'active'    => false,
			'protected' => false,
			'reason'    => 'unidentified',
			'root'      => '',
		];

		$real = realpath( $file );
		$path = wp_normalize_path( false !== $real ? $real : $file );

		// Must-use plugins load before everything and cannot be switched off from the database.
		$mu_dir = self::normalized_dir( WPMU_PLUGIN_DIR );

		if ( '' !== $mu_dir && 0 === strpos( $path, $mu_dir ) ) {
			$result['reason'] = 'must_use';

			return $result;
		}

		$plugin_dir = self::normalized_dir( WP_PLUGIN_DIR );

		if ( '' !== $plugin_dir && 0 === strpos( $path, $plugin_dir ) ) {
			return self::detect_plugin( $result, substr( $path, strlen( $plugin_dir ) ) );
		}

		$theme_dir = self::normalized_dir( WP_CONTENT_DIR . '/themes' );

		if ( '' !== $theme_dir && 0 === strpos( $path, $theme_dir ) ) {
			return self::detect_theme( $result, substr( $path, strlen( $theme_dir ) ) );
		}

		// Core, wp-config.php or any other place: nothing to blame.
		return $result;
	}

	/**
	 * Returns the folder-based slug of a plugin file.
	 *
	 * @param string $basename Plugin file relative to the plugins folder, e.g. "woocommerce/woocommerce.php".
	 *
	 * @return string The folder name, or the file name without ".php" for a single-file plugin.
	 */
	public static function plugin_slug( string $basename ): string {
		return false !== strpos( $basename, '/' ) ? dirname( $basename ) : basename( $basename, '.php' );
	}

	/**
	 * Fills the result for a file inside the plugins folder.
	 *
	 * @param array<string,mixed> $result   Result being built.
	 * @param string              $relative Path under the plugins folder, e.g. "woo/inc/a.php".
	 *
	 * @return array<string,mixed>
	 */
	private static function detect_plugin( array $result, string $relative ): array {
		$first = (string) strtok( $relative, '/' );

		if ( '' === $first ) {
			return $result;
		}

		// A file directly inside the plugins folder is a single-file plugin.
		$is_single = false === strpos( $relative, '/' );
		$slug      = $is_single ? basename( $first, '.php' ) : $first;

		$result['type']      = 'plugin';
		$result['slug']      = $slug;
		$result['name']      = $slug;
		$result['protected'] = in_array( $slug, self::PROTECTED_SLUGS, true );
		$result['reason']    = '';
		$result['root']      = trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) ) . $slug . '/';

		// A single-file plugin has no folder of its own.
		if ( $is_single ) {
			$result['root'] = '';
		}

		// The folder Debug This actually runs from is protected even when it was renamed.
		if ( '' !== $result['root'] && realpath( $result['root'] ) === realpath( dirname( __DIR__, 2 ) ) ) {
			$result['protected'] = true;
		}

		// Find the active plugin file that belongs to this folder.
		foreach ( (array) get_option( 'active_plugins', [] ) as $basename ) {
			if ( ! is_string( $basename ) ) {
				continue;
			}

			if ( self::plugin_slug( $basename ) === $slug ) {
				$result['basename'] = $basename;
				$result['active']   = true;

				$headers = get_file_data(
					WP_PLUGIN_DIR . '/' . $basename,
					[
						'Name'    => 'Plugin Name',
						'Version' => 'Version',
					]
				);

				$result['name']    = '' !== $headers['Name'] ? $headers['Name'] : $slug;
				$result['version'] = $headers['Version'];
				break;
			}
		}

		return $result;
	}

	/**
	 * Fills the result for a file inside the themes folder.
	 *
	 * @param array<string,mixed> $result   Result being built.
	 * @param string              $relative Path under the themes folder, e.g. "mytheme/functions.php".
	 *
	 * @return array<string,mixed>
	 */
	private static function detect_theme( array $result, string $relative ): array {
		$slug = (string) strtok( $relative, '/' );

		if ( '' === $slug || false === strpos( $relative, '/' ) ) {
			return $result;
		}

		$result['type']   = 'theme';
		$result['slug']   = $slug;
		$result['name']   = $slug;
		$result['reason'] = '';
		$result['root']   = trailingslashit( wp_normalize_path( WP_CONTENT_DIR . '/themes' ) ) . $slug . '/';

		// Only a theme that is the active one (or its parent) can be switched away from.
		$result['active'] = get_option( 'stylesheet' ) === $slug || get_option( 'template' ) === $slug;

		if ( is_readable( $result['root'] . 'style.css' ) ) {
			$headers = get_file_data(
				$result['root'] . 'style.css',
				[
					'Name'    => 'Theme Name',
					'Version' => 'Version',
				]
			);

			$result['name']    = '' !== $headers['Name'] ? $headers['Name'] : $slug;
			$result['version'] = $headers['Version'];
		}

		return $result;
	}

	/**
	 * Resolves a folder and returns it normalised with a trailing slash.
	 *
	 * @param string $dir Folder path.
	 *
	 * @return string Empty when the folder does not exist.
	 */
	private static function normalized_dir( string $dir ): string {
		$real = realpath( $dir );

		return false === $real ? '' : trailingslashit( wp_normalize_path( $real ) );
	}
}
