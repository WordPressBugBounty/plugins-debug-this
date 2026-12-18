<?php
/**
 * Active plugins extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists the currently active plugins.
 */
class Debug_This_Extension_Active_Plugins extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'active_plugins';
		$this->name        = esc_html__( 'Active Plugins', 'debug-this' );
		$this->description = esc_html__( 'A list of active plugins', 'debug-this' );
		$this->group       = 'Plugins';
	}

	/**
	 * Prints the installed plugins filtered down to the active ones.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		// get_plugins() and is_plugin_active() live in wp-admin, not loaded on the front end.
		include_once ABSPATH . '/wp-admin/includes/plugin.php';

		$active_plugins = [];
		foreach ( get_plugins() as $plugin => $info ) {
			if ( is_plugin_active( $plugin ) ) {
				$active_plugins[ $plugin ] = $info;
			}
		}

		return $this->printer( $active_plugins, true );
	}
}
