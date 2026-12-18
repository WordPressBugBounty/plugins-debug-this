<?php
/**
 * WP Cron schedules extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists the registered WP Cron schedules (intervals).
 */
class Debug_This_Extension_Cron_Schedules extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'cron-schedules';
		$this->name        = esc_html__( 'WP Cron Schedules', 'debug-this' );
		$this->description = esc_html__( 'WP Cron Schedules', 'debug-this' );
		$this->group       = 'Cron';
	}

	/**
	 * Prints wp_get_schedules().
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		return $this->printer( wp_get_schedules() );
	}
}
