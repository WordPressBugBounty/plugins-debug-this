<?php
/**
 * Installed plugins extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists every installed plugin.
 */
class Debug_This_Extension_Plugins extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'plugins';
		$this->name        = esc_html__( 'Installed Plugins', 'debug-this' );
		$this->description = esc_html__( 'A list of installed plugins', 'debug-this' );
		$this->group       = 'Plugins';
	}

	/**
	 * Prints get_plugins().
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		// get_plugins() lives in wp-admin, which is not loaded on the front end.
		include_once ABSPATH . '/wp-admin/includes/plugin.php';

		return $this->printer( get_plugins(), true );
	}
}
