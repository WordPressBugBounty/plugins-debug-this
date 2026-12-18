<?php
/**
 * Actions extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists every action that has fired so far ($wp_actions).
 */
class Debug_This_Extension_Actions extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'actions';
		$this->name        = esc_html__( 'Actions', 'debug-this' );
		$this->description = esc_html__( '$wp_actions contains all active registered actions', 'debug-this' );
		$this->group       = 'Filters And Actions';
	}

	/**
	 * Prints the $wp_actions global.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		global $wp_actions;

		// 'shutdown' has not fired yet while we render, so flag it manually to keep the list complete.
		$wp_actions['shutdown'] = 1;

		return $this->printer( $wp_actions, true );
	}
}
