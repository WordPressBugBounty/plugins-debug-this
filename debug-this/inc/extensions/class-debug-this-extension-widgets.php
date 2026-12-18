<?php
/**
 * Widgets extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists all registered widgets.
 */
class Debug_This_Extension_Widgets extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'widgets';
		$this->name        = esc_html__( 'Widgets', 'debug-this' );
		$this->description = esc_html__( 'All registered widgets - uses $wp_widget_factor->widgets', 'debug-this' );
		$this->group       = 'Sidebar';
	}

	/**
	 * Prints $wp_widget_factory->widgets.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		global $wp_widget_factory;

		return $this->printer( $wp_widget_factory->widgets );
	}
}
