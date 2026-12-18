<?php
/**
 * Post author extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Shows the author data ($authordata) of the current post.
 */
class Debug_This_Extension_Author extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'author';
		$this->name        = esc_html__( 'Post Author', 'debug-this' );
		$this->description = esc_html__( 'Current author data', 'debug-this' );
		$this->group       = 'Users';
	}

	/**
	 * Prints $authordata.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		// An author only exists for a single post/page request.
		if ( ! is_singular() ) {
			return esc_html__( 'This mode can only be used on a single post/page.', 'debug-this' );
		}

		global $post, $authordata;

		// Populates $authordata for the current post.
		setup_postdata( $post );

		return $this->printer( $authordata, true );
	}
}
