<?php
/**
 * Backtrace extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Shows the PHP backtrace at render time.
 */
class Debug_This_Extension_Backtrace extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'backtrace';
		$this->name        = esc_html__( 'Backtrace', 'debug-this' );
		$this->description = esc_html__( 'PHP Backtrace', 'debug-this' );
		$this->group       = 'PHP';
	}

	/**
	 * Prints the WP backtrace summary and the raw debug_backtrace().
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		$version = get_bloginfo( 'version' );
		$debug   = '';

		// wp_debug_backtrace_summary() was introduced in WordPress 3.4.
		if ( $version >= 3.4 ) {
			$debug  = '<h3>' . esc_html__( 'Backtrace Summary', 'debug-this' ) . '</h3>';
			$debug .= $this->printer( explode( ', ', wp_debug_backtrace_summary() ), true );
		}

		$debug .= '<h3>' . esc_html__( 'debug_backtrace()', 'debug-this' ) . '</h3>';
		$debug .= $this->printer( debug_backtrace(), true );

		return $debug;
	}
}
