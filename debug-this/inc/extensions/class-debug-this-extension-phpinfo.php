<?php
/**
 * phpinfo() extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Shows the full phpinfo() output.
 */
class Debug_This_Extension_Phpinfo extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'phpinfo';
		$this->name        = esc_html__( 'phpinfo()', 'debug-this' );
		$this->description = esc_html__( 'phpinfo()', 'debug-this' );
		$this->group       = 'PHP';
	}

	/**
	 * Captures phpinfo() output.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		// phpinfo() echoes, so capture it.
		ob_start();
		phpinfo();
		$debug = ob_get_contents();
		ob_end_clean();

		// phpinfo() is already full HTML, so tell printer() not to wrap output in <pre>.
		Debug_This::$no_pre = true;

		return $debug;
	}
}
