<?php
/**
 * Images extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists the image URLs found in the rendered page.
 */
class Debug_This_Extension_Images extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'images';
		$this->name        = esc_html__( 'Images', 'debug-this' );
		$this->description = esc_html__( 'Rendered images on the current page/post', 'debug-this' );
		$this->group       = 'Rendered HTML';
	}

	/**
	 * Extracts jpg/jpeg/png/svg src URLs from the buffered page HTML.
	 *
	 * @param string $buffer   Rendered page HTML.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		// Capture group 1 holds the URL without the surrounding src="" attribute.
		preg_match_all( '/src=[\'"](http.+\.(jpg|jpeg|png|svg))\'?"?/', $buffer, $matches );

		return $this->printer( $matches[1] );
	}
}
