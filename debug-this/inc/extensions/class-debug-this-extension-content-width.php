<?php
/**
 * Content width extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Shows the theme's $content_width global.
 */
class Debug_This_Extension_Content_Width extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'content-width';
		$this->name        = esc_html__( 'Content Width', 'debug-this' );
		$this->description = esc_html__( 'global $content_width', 'debug-this' );
		$this->group       = 'Themes';
	}

	/**
	 * Prints $content_width.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		global $content_width;

		// Escape the value: themes can set it to any string.
		return '<pre>' . esc_html( $content_width ) . '</pre>';
	}
}
