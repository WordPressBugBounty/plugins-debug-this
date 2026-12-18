<?php
/**
 * Functions extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists all user-defined PHP functions.
 */
class Debug_This_Extension_Functions extends Debug_This_Source_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'functions';
		$this->name        = esc_html__( 'Functions', 'debug-this' );
		$this->description = esc_html__( 'All defined user functions', 'debug-this' );
		$this->group       = 'PHP';
	}

	/**
	 * Lists the user functions, with the plugin, theme, core or PHP each one comes from.
	 *
	 * @return array<string,array>
	 */
	protected function rows(): array {
		return ( new Debug_This_Declaration_Rows( $this->finder() ) )->functions( get_defined_functions()['user'] );
	}
}
