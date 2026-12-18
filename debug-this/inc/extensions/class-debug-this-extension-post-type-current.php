<?php
/**
 * Current post type extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Shows the post type object of the queried object.
 */
class Debug_This_Extension_Post_Type_Current extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'post-type-current';
		$this->name        = esc_html__( 'Current Post Type', 'debug-this' );
		$this->description = esc_html__( 'Post type for the queried object', 'debug-this' );
		$this->group       = 'Post Types';
	}

	/**
	 * Prints the post type object matching the queried object.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		global $wp_query;

		// Without a queried object (e.g. 404) there is no post type to show.
		if ( empty( $wp_query->queried_object ) || ! isset( $wp_query->queried_object->post_type ) ) {
			return esc_html__( 'No queried post object found.', 'debug-this' );
		}

		$post       = $wp_query->queried_object;
		$post_types = get_post_types( '', 'objects' );

		return $this->printer( [ $post->post_type => $post_types[ $post->post_type ] ] ) . "\n\n";
	}
}
