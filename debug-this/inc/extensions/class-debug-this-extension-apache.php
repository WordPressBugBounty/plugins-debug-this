<?php
/**
 * Apache information extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Shows the Apache version and loaded modules.
 */
class Debug_This_Extension_Apache extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'apache';
		$this->name        = esc_html__( 'Apache Information', 'debug-this' );
		$this->description = esc_html__( 'Apache version and list of modules', 'debug-this' );
		$this->group       = 'Server';
	}

	/**
	 * Prints Apache version and modules.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		// Read the server string defensively; it may be missing on CLI or exotic SAPIs.
		$software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';

		if ( ! preg_match( '/[Aa]pache/', $software ) ) {
			return esc_html__( 'This extension only works on Apache.', 'debug-this' );
		}

		// The apache_* functions only exist with the Apache module SAPI (not CGI/FPM).
		if ( ! function_exists( 'apache_get_version' ) || ! function_exists( 'apache_get_modules' ) ) {
			return esc_html__( 'No modules were found. This could be a symptom of running PHP as CGI.', 'debug-this' );
		}

		$debug  = '<h3 class="emphasize">' . esc_html__( 'Version', 'debug-this' ) . '</h3>';
		$debug .= '<pre>' . esc_html( apache_get_version() ) . '</pre>';
		$debug .= '<h3 class="emphasize">' . esc_html__( 'Modules', 'debug-this' ) . '</h3>';
		$debug .= $this->printer( apache_get_modules(), true );

		return $debug;
	}
}
