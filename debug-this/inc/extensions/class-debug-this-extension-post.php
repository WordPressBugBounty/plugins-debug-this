<?php
/**
 * Post extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Shows the queried single post object.
 */
class Debug_This_Extension_Post extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'post';
		$this->name        = esc_html__( 'Post', 'debug-this' );
		$this->description = esc_html__( 'Single post object', 'debug-this' );
		$this->group       = 'Queried Object';
	}

	/**
	 * Prints the global $post on singular requests.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		if ( ! is_singular() ) {
			return esc_html__( 'This mode only works for single posts/pages', 'debug-this' );
		}

		global $post;

		return $this->printer( $post, true );
	}
}
