<?php
/**
 * PHP extensions extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists all loaded PHP extensions.
 */
class Debug_This_Extension_Php_Extensions extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'php-extensions';
		$this->name        = esc_html__( 'Extensions', 'debug-this' );
		$this->description = esc_html__( 'List of all loaded PHP extensions', 'debug-this' );
		$this->group       = 'PHP';
	}

	/**
	 * Prints get_loaded_extensions().
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		return $this->printer( get_loaded_extensions() );
	}
}
