<?php
/**
 * Options extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists all autoloaded options.
 */
class Debug_This_Extension_Options extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'options';
		$this->name        = esc_html__( 'Options', 'debug-this' );
		$this->description = esc_html__( 'A list of all autoloaded options', 'debug-this' );
	}

	/**
	 * Prints wp_load_alloptions().
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		// Options whose name looks like a secret (API keys, tokens, passwords) are masked.
		return $this->printer( Debug_This_Secret_Masker::mask( wp_load_alloptions() ), true );
	}
}
