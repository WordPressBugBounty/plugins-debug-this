<?php
/**
 * Registered sidebars extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists the registered sidebars ($wp_registered_sidebars).
 */
class Debug_This_Extension_Sidebars_Registered extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'sidebars';
		$this->name        = esc_html__( 'Registered Sidebars', 'debug-this' );
		$this->description = esc_html__( 'All registered sidebars. Uses $wp_registered_sidebars', 'debug-this' );
		$this->group       = 'Sidebar';
	}

	/**
	 * Prints $wp_registered_sidebars.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		global $wp_registered_sidebars;

		$debug  = '<h3>' . esc_html__( 'Registered Sidebars', 'debug-this' ) . '</h3>';
		$debug .= $this->printer( $wp_registered_sidebars, true );

		return $debug;
	}
}
