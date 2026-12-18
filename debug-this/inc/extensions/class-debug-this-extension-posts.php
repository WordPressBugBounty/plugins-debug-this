<?php
/**
 * Post objects extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Shows the post objects returned by an archive/home query.
 */
class Debug_This_Extension_Posts extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'posts';
		$this->name        = esc_html__( 'Post Objects', 'debug-this' );
		$this->description = esc_html__( 'Archive post objects', 'debug-this' );
		$this->group       = 'Query';
	}

	/**
	 * Prints the post count and the posts of the main query.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		if ( is_singular() ) {
			return esc_html__( 'This mode only works for archive/home pages', 'debug-this' );
		}

		global $wp_query;

		$posts_count = count( $wp_query->posts );

		$debug  = '<h3>' . sprintf( esc_html__( 'Number of Posts: %d', 'debug-this' ), $posts_count ) . '</h3>';
		$debug .= $this->printer( $wp_query->posts, true );

		return $debug;
	}
}
