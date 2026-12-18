<?php
/**
 * All terms extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists all terms of every taxonomy.
 */
class Debug_This_Extension_Terms_All extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'terms-all';
		$this->name        = esc_html__( 'All Terms', 'debug-this' );
		$this->description = esc_html__( 'A list of all terms', 'debug-this' );
		$this->group       = 'Taxonomy';
	}

	/**
	 * Prints get_terms() across all taxonomies.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		$taxonomies = get_taxonomies( '', 'names' );

		return $this->printer( get_terms( $taxonomies ) );
	}
}
