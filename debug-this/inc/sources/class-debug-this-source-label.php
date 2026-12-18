<?php
/**
 * Words used by the reports that show where something comes from.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Class Debug_This_Source_Label
 *
 * Names the "Source" column and turns a component (see Debug_This_Component_Finder) into the text
 * of its cell, e.g. "Plugin: Elementor". The cell is only the name: the file or the call stack goes
 * in a column of its own, so the table can filter by the cell without parsing it.
 */
class Debug_This_Source_Label {

	/**
	 * Names the report column that holds the source labels.
	 *
	 * The rows and the extension that asks the renderer for a selector on this column use this one label.
	 *
	 * @return string
	 */
	public static function column(): string {
		return __( 'Source', 'debug-this' );
	}

	/**
	 * Names a component for people.
	 *
	 * @param array $component Array with "type" and "name", from Debug_This_Component_Finder or Debug_This_Query_Source.
	 *
	 * @return string
	 */
	public static function for_component( array $component ): string {
		$name = $component['name'];

		switch ( $component['type'] ) {
			case 'plugin':
				/* translators: %s: plugin name. */
				return sprintf( __( 'Plugin: %s', 'debug-this' ), $name );
			case 'mu-plugin':
				/* translators: %s: must-use plugin name. */
				return sprintf( __( 'Must-use plugin: %s', 'debug-this' ), $name );
			case 'theme':
				/* translators: %s: theme name. */
				return sprintf( __( 'Theme: %s', 'debug-this' ), $name );
			case 'core':
				return __( 'WordPress core', 'debug-this' );
			case 'php':
				return __( 'PHP (built-in)', 'debug-this' );
			case 'external':
				/* translators: %s: host name */
				return sprintf( __( 'External: %s', 'debug-this' ), $name );
			case 'none':
				return __( 'No file', 'debug-this' );
			case 'other':
				/* translators: %s: file name in wp-content, e.g. a drop-in. */
				return sprintf( __( 'Other (wp-content): %s', 'debug-this' ), $name );
			default:
				return __( 'Unknown', 'debug-this' );
		}
	}

	/**
	 * Shows where a file is, relative to the WordPress folder to keep it short.
	 *
	 * @param string $file Absolute path (empty for none).
	 * @param int    $line Line number, 0 to leave it out.
	 *
	 * @return string
	 */
	public static function location( string $file, int $line = 0 ): string {
		if ( '' === $file ) {
			return '';
		}

		$path = wp_normalize_path( $file );
		$root = wp_normalize_path( ABSPATH );

		if ( 0 === strpos( $path, $root ) ) {
			$path = substr( $path, strlen( $root ) );
		}

		return $line > 0 ? $path . ':' . $line : $path;
	}
}
