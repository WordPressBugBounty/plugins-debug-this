<?php
/**
 * Help extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Entry for the "Debug This Menu" navigation (hidden from the admin bar groups).
 */
class Debug_This_Extension_Help extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'help';
		$this->name        = esc_html__( 'Debug This Menu', 'debug-this' );
		$this->description = esc_html__( 'Modes Navigation', 'debug-this' );
	}

	/**
	 * Points the user to the admin bar menu.
	 *
	 * The original code registered a "help" callback that was never implemented,
	 * which broke this mode. This minimal output keeps it functional.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		return '<p>' . esc_html__( 'Use the "Debug This" menu in the admin bar to pick a debug mode.', 'debug-this' ) . '</p>';
	}
}
