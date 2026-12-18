<?php
/**
 * WP Cron jobs extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists the scheduled WP Cron jobs.
 */
class Debug_This_Extension_Cron_Jobs extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'cron-jobs';
		$this->name        = esc_html__( 'WP Cron Jobs', 'debug-this' );
		$this->description = esc_html__( 'WP Cron Jobs', 'debug-this' );
		$this->group       = 'Cron';
	}

	/**
	 * Prints the cron array, or a notice when it is empty.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		$jobs = _get_cron_array();

		if ( $jobs ) {
			return $this->printer( $this->group_by_hook( $jobs ) );
		}

		return esc_html__( 'No cron jobs found.', 'debug-this' );
	}

	/**
	 * Re-keys the cron array by hook name.
	 *
	 * WordPress stores events as [ timestamp => [ hook => [ signature => data ] ] ].
	 * The timestamp and the signature (a hash) mean nothing to a human, so the
	 * hook name becomes the key and both are dropped. The order is kept: the
	 * array is already sorted by next run time. A hook scheduled more than once
	 * (different arguments or times) holds a list with one entry per event.
	 *
	 * @param array $jobs Result of _get_cron_array().
	 *
	 * @return array [ hook => event data | list of event data ].
	 */
	private function group_by_hook( array $jobs ): array {
		$events = [];

		foreach ( $jobs as $hooks ) {
			// Defensive: a malformed entry is skipped instead of breaking the page.
			if ( ! is_array( $hooks ) ) {
				continue;
			}

			foreach ( $hooks as $hook => $signatures ) {
				if ( ! is_array( $signatures ) ) {
					continue;
				}

				foreach ( $signatures as $data ) {
					$events[ $hook ][] = $data;
				}
			}
		}

		// One event: show its data directly; several: keep them as a list.
		foreach ( $events as $hook => $list ) {
			if ( 1 === count( $list ) ) {
				$events[ $hook ] = $list[0];
			}
		}

		return $events;
	}
}
