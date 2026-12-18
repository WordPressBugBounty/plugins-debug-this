<?php
/**
 * $_SERVER extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Shows the $_SERVER superglobal.
 */
class Debug_This_Extension_Server extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'server';
		$this->name        = esc_html__( '$_SERVER', 'debug-this' );
		$this->description = esc_html__( '$_SERVER information', 'debug-this' );
		$this->group       = 'Server';
	}

	/**
	 * Prints $_SERVER (escaped by printer()).
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		// Cookies, authorization headers and secret-looking environment variables are masked.
		return $this->printer( Debug_This_Secret_Masker::mask( $_SERVER ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Printed escaped by the renderer, not stored or used.
	}
}
