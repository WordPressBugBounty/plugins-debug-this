<?php
/**
 * JavaScript extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists the JavaScript file URLs found in the rendered page.
 */
class Debug_This_Extension_Js extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'js';
		$this->name        = esc_html__( 'JavaScript', 'debug-this' );
		$this->description = esc_html__( 'Rendered JS', 'debug-this' );
		$this->group       = 'Rendered HTML';
	}

	/**
	 * Extracts .js URLs from the buffered page HTML.
	 *
	 * @param string $buffer   Rendered page HTML.
	 * @param string $template Template file used for the request.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		// $wp->request keeps this working when pretty permalinks are disabled.
		global $wp;

		$debug  = '<pre>';
		$debug .= sprintf( esc_html__( 'Template: %s', 'debug-this' ), esc_html( $template ) ) . "\n";
		$debug .= sprintf( esc_html__( 'URL: %s', 'debug-this' ), esc_html( get_bloginfo( 'url' ) . '/' . $wp->request ) );
		$debug .= '</pre>';
		$debug .= '<h3 class="emphasize">' . esc_html__( 'JavaScript Files', 'debug-this' ) . '</h3>';

		// Grab every absolute URL ending in .js.
		preg_match_all( '/(http.+\.js)/', $buffer, $matches );
		$debug .= $this->printer( $matches[0] );

		return $debug;
	}
}
