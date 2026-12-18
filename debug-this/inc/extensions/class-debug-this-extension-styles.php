<?php
/**
 * Styles extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists the registered styles ($wp_styles).
 */
class Debug_This_Extension_Styles extends Debug_This_Source_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'styles';
		$this->name        = esc_html__( 'Styles', 'debug-this' );
		$this->description = esc_html__( 'List of rendered and registered styles', 'debug-this' );
		$this->group       = 'Enqueue';
	}

	/**
	 * Lists the registered styles, with the plugin, theme or core each one comes from.
	 *
	 * @return array<string,array>
	 */
	protected function rows(): array {
		return ( new Debug_This_Dependency_Rows( $this->finder() ) )->build( wp_styles() );
	}
}
