<?php
/**
 * php.ini extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Shows the active php.ini configuration.
 */
class Debug_This_Extension_Phpini extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'phpini';
		$this->name        = esc_html__( 'php.ini', 'debug-this' );
		$this->description = esc_html__( 'php.ini configuration', 'debug-this' );
		$this->group       = 'PHP';
	}

	/**
	 * Prints ini_get_all().
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		return $this->printer( ini_get_all() );
	}
}
