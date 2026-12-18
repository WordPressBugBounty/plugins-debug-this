<?php
/**
 * Scripts extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists the registered scripts ($wp_scripts).
 */
class Debug_This_Extension_Scripts extends Debug_This_Source_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'scripts';
		$this->name        = esc_html__( 'Scripts', 'debug-this' );
		$this->description = esc_html__( 'List of registered scripts. Uses $wp_scripts', 'debug-this' );
		$this->group       = 'Enqueue';
	}

	/**
	 * Lists the registered scripts, with the plugin, theme or core each one comes from.
	 *
	 * @return array<string,array>
	 */
	protected function rows(): array {
		return ( new Debug_This_Dependency_Rows( $this->finder() ) )->build( wp_scripts() );
	}
}
