<?php
/**
 * Current filters log extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Shows the hooks fired during the current request, in firing order.
 */
class Debug_This_Extension_Filters_Current extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'filters-current';
		$this->name        = esc_html__( 'Current Log', 'debug-this' );
		$this->description = esc_html__( 'Current Filters and Actions', 'debug-this' );
		$this->group       = 'Filters And Actions';
	}

	/**
	 * Prints the log collected by Debug_This::log_current_filters_and_actions().
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		global $debug_this_current_filter;

		// Plain print_r output: Kint would be very heavy for a long flat list.
		return $this->printer( $debug_this_current_filter, false, true );
	}
}
