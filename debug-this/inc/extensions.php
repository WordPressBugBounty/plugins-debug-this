<?php
/**
 * Debug This extensions loader.
 *
 * Every extension (debug mode) lives in its own class file inside
 * inc/extensions/ and extends Debug_This_Extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

// The abstract base class must be available before any extension class is loaded.
require_once __DIR__ . '/extensions/class-debug-this-extension.php';

// Reports that show where something comes from (plugin, theme, core). Only a front end report needs them,
// and they use the culprit detector, which is loaded with the plugin.
require_once __DIR__ . '/sources/class-debug-this-component-finder.php';
require_once __DIR__ . '/sources/class-debug-this-source-label.php';
require_once __DIR__ . '/sources/class-debug-this-source-extension.php';
require_once __DIR__ . '/sources/class-debug-this-dependency-rows.php';
require_once __DIR__ . '/sources/class-debug-this-declaration-rows.php';
require_once __DIR__ . '/sources/class-debug-this-query-source.php';
require_once __DIR__ . '/sources/class-debug-this-query-rows.php';

/**
 * Loads and registers all bundled extensions.
 */
class Debug_This_Extensions {

	/**
	 * Loads every extension file and registers the extension with the plugin.
	 */
	public function __construct() {
		foreach ( $this->get_extension_slugs() as $slug ) {
			// Slugs come from the hardcoded list below, never from user input.
			require_once __DIR__ . '/extensions/class-debug-this-extension-' . $slug . '.php';

			$class = $this->get_class_name( $slug );
			if ( ! class_exists( $class ) ) {
				continue;
			}

			$extension = new $class();

			// Skip extensions that cannot run here (e.g. unsupported WP version).
			if ( $extension->is_available() ) {
				$extension->register();
			}
		}
	}

	/**
	 * Ordered list of extension slugs.
	 *
	 * The order is the registration order, which is also the order extensions
	 * appear in within each admin bar group.
	 *
	 * @return string[]
	 */
	private function get_extension_slugs() {
		return [
			'actions',
			'apache',
			'attachments',
			'author',
			'backtrace',
			'bloginfo',
			'classes',
			'cache',
			'constants',
			'constants-wordpress',
			'content-width',
			'context',
			'cron-schedules',
			'cron-jobs',
			'css',
			'php-extensions',
			'file-permissions',
			'files',
			'filters',
			'filters-current',
			'functions',
			'images',
			'image-sizes',
			'js',
			'load-time',
			'menus',
			'menus-dynamic',
			'oembed',
			'options',
			'options-unserialized',
			'phpinfo',
			'phpini',
			'plugins',
			'active-plugins',
			'mu-plugins',
			'dropins',
			'post',
			'post-meta',
			'posts',
			'post-types',
			'post-type-current',
			'queries',
			'request',
			'rewrites',
			'scripts',
			'server',
			'shortcodes',
			'shortcodes-regex',
			'sidebars-rendered',
			'sidebars-registered',
			'styles',
			'taxonomies',
			'template',
			'terms',
			'terms-all',
			'themes',
			'users',
			'variables',
			'widgets',
			'wp-debug',
			'wp-query',
			'help',
		];
	}

	/**
	 * Converts a file slug to its class name, e.g. 'file-permissions' => 'Debug_This_Extension_File_Permissions'.
	 *
	 * @param string $slug Extension file slug.
	 *
	 * @return string
	 */
	private function get_class_name( $slug ) {
		return 'Debug_This_Extension_' . str_replace( ' ', '_', ucwords( str_replace( '-', ' ', $slug ) ) );
	}
}

new Debug_This_Extensions();
