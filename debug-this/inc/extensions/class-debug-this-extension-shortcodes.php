<?php
/**
 * Shortcodes extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists all registered shortcodes.
 */
class Debug_This_Extension_Shortcodes extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'shortcodes';
		$this->name        = esc_html__( 'Shortcodes', 'debug-this' );
		$this->description = esc_html__( 'List of all registered shortcodes', 'debug-this' );
		$this->group       = 'Shortcodes';
	}

	/**
	 * Prints $shortcode_tags.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		global $shortcode_tags;

		return $this->printer( $shortcode_tags, true );
	}
}
