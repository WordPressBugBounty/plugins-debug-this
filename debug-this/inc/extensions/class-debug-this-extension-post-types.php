<?php
/**
 * All post types extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists all registered post types.
 */
class Debug_This_Extension_Post_Types extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'post-types';
		$this->name        = esc_html__( 'All Post Types', 'debug-this' );
		$this->description = esc_html__( 'Lists all registered post types in WordPress', 'debug-this' );
		$this->group       = 'Post Types';
	}

	/**
	 * Prints all post type objects.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		return $this->printer( get_post_types( '', 'objects' ) );
	}
}
