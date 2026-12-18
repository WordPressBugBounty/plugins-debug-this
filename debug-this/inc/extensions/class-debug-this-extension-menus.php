<?php
/**
 * Registered menus extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists the nav menu locations registered by the theme/plugins.
 */
class Debug_This_Extension_Menus extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'menus';
		$this->name        = esc_html__( 'Registered Menus', 'debug-this' );
		$this->description = esc_html__( 'All registered menus', 'debug-this' );
		$this->group       = 'Menus';
	}

	/**
	 * Prints get_registered_nav_menus().
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		return $this->printer( get_registered_nav_menus() );
	}
}
