<?php
/**
 * Taxonomies extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists all registered taxonomies.
 */
class Debug_This_Extension_Taxonomies extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'taxonomies';
		$this->name        = esc_html__( 'Taxonomies', 'debug-this' );
		$this->description = esc_html__( 'Lists all registered taxonomies in WordPress', 'debug-this' );
		$this->group       = 'Taxonomy';
	}

	/**
	 * Prints all taxonomy objects.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		return $this->printer( get_taxonomies( '', 'objects' ) );
	}
}
