<?php
/**
 * Classes extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists every declared PHP class.
 */
class Debug_This_Extension_Classes extends Debug_This_Source_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'classes';
		$this->name        = esc_html__( 'Classes', 'debug-this' );
		$this->description = esc_html__( 'Declared Classes', 'debug-this' );
		$this->group       = 'PHP';
	}

	/**
	 * Lists the declared classes, with the plugin, theme, core or PHP each one comes from.
	 *
	 * @return array<string,array>
	 */
	protected function rows(): array {
		return ( new Debug_This_Declaration_Rows( $this->finder() ) )->classes( get_declared_classes() );
	}
}
