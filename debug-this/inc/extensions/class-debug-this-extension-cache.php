<?php
/**
 * Object cache extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Shows the object cache statistics.
 */
class Debug_This_Extension_Cache extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'cache';
		$this->name        = esc_html__( 'Object Cache', 'debug-this' );
		$this->description = esc_html__( 'Object Cache stats', 'debug-this' );
		$this->group       = 'Cache';
	}

	/**
	 * Prints $wp_object_cache->stats().
	 *
	 * Appropriated from the WP Debug Bar plugin (class-debug-bar-object-cache.php).
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		global $wp_object_cache;

		// stats() echoes its output, so capture it in a buffer.
		ob_start();
		echo '<pre>';
		$wp_object_cache->stats();
		echo '</pre>';
		$debug = ob_get_contents();
		ob_end_clean();

		return $debug;
	}
}
