<?php
/**
 * Post meta extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Shows the post meta of the queried single post.
 */
class Debug_This_Extension_Post_Meta extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'post-meta';
		$this->name        = esc_html__( 'Post Meta', 'debug-this' );
		$this->description = esc_html__( 'Post meta for the queried object.', 'debug-this' );
		$this->group       = 'Queried Object';
	}

	/**
	 * Prints get_post_custom() for the current post.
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

		return $this->printer( get_post_custom( $post->ID ) );
	}
}
