<?php
/**
 * Load time extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Shows the page execution time, excluding Debug This itself.
 */
class Debug_This_Extension_Load_Time extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'load-time';
		$this->name        = esc_html__( 'Load Time', 'debug-this' );
		$this->description = esc_html__( 'True page load time (sans Debug This)', 'debug-this' );
		$this->group       = 'Rendered HTML';
	}

	/**
	 * Prints template, URL and execution time.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Template file used for the request.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		// $wp->request keeps this working when pretty permalinks are disabled.
		global $wp;

		$debug  = '<pre>';
		$debug .= sprintf( esc_html__( 'Template: %s', 'debug-this' ), esc_html( $template ) ) . "\n";
		$debug .= sprintf( esc_html__( 'URL: %s', 'debug-this' ), esc_html( get_bloginfo( 'url' ) . '/' . $wp->request ) ) . "\n";
		$debug .= sprintf( esc_html__( 'Execution Time: %s', 'debug-this' ), esc_html( Debug_This::$execution_time . ' ' . __( 'seconds', 'debug-this' ) ) );
		$debug .= '</pre>';

		return $debug;
	}
}
