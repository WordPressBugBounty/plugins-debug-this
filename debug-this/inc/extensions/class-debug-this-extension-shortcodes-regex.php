<?php
/**
 * Shortcodes regex extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Shows the regex WordPress builds to match registered shortcodes.
 */
class Debug_This_Extension_Shortcodes_Regex extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'shortcodes-regex';
		$this->name        = esc_html__( 'Shortcodes Regex', 'debug-this' );
		$this->description = esc_html__( 'Dynamically generated shortcode regex - get_shortcode_regex()', 'debug-this' );
		$this->group       = 'Shortcodes';
	}

	/**
	 * Prints get_shortcode_regex(), HTML-encoded so it displays literally.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		return htmlentities( get_shortcode_regex() );
	}
}
