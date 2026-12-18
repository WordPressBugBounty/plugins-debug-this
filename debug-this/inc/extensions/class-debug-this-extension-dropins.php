<?php
/**
 * Dropins extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists the drop-in plugins (e.g. object-cache.php) replacing core features.
 */
class Debug_This_Extension_Dropins extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'dropins';
		$this->name        = esc_html__( 'Dropins', 'debug-this' );
		$this->description = esc_html__( 'List of all dropins that replace core WP functionality', 'debug-this' );
		$this->group       = 'Plugins';
	}

	/**
	 * Prints get_dropins(), or a notice with a help link when none exist.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		// get_dropins() lives in wp-admin, which is not loaded on the front end.
		include_once ABSPATH . '/wp-admin/includes/plugin.php';

		$dropins = get_dropins();
		if ( $dropins ) {
			return $this->printer( $dropins );
		}

		// Only allow a safe anchor tag in the translated string.
		$url  = 'http://hakre.wordpress.com/2010/05/01/must-use-and-drop-ins-plugins/';
		$link = sprintf(
			wp_kses(
				__( 'No dropins found. <a href="%s">Click here to learn more</a>.', 'debug-this' ),
				[
					'a' => [
						'href'   => [],
						'target' => [],
						'class'  => [],
					],
				]
			),
			esc_url( $url )
		);

		return '<pre>' . $link . '</pre>';
	}
}
