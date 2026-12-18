<?php
/**
 * WP_Query extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Shows the main WP_Query object. This is the plugin's default mode.
 */
class Debug_This_Extension_Wp_Query extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'wp_query';
		$this->name        = esc_html__( 'WP_Query', 'debug-this' );
		$this->description = esc_html__( 'Current WP_Query object - global $wp_query', 'debug-this' );
		$this->group       = 'Query';
	}

	/**
	 * Prints $wp_query.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		global $wp_query;

		return $this->printer( $wp_query, true );
	}
}
