<?php
/**
 * Must-use plugins extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists the must-use plugins.
 */
class Debug_This_Extension_Mu_Plugins extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'mu_plugins';
		$this->name        = esc_html__( 'Must-Use Plugins', 'debug-this' );
		$this->description = esc_html__( 'A list of all must-use plugins', 'debug-this' );
		$this->group       = 'Plugins';
	}

	/**
	 * Prints get_mu_plugins().
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		// get_mu_plugins() lives in wp-admin, which is not loaded on the front end.
		include_once ABSPATH . '/wp-admin/includes/plugin.php';

		return $this->printer( get_mu_plugins(), true );
	}
}
