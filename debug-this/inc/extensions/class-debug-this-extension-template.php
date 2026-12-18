<?php
/**
 * Current template extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Shows the template file WordPress loaded for the request.
 */
class Debug_This_Extension_Template extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'template';
		$this->name        = esc_html__( 'Current Template', 'debug-this' );
		$this->description = esc_html__( 'Current template file', 'debug-this' );
		$this->group       = 'Themes';
	}

	/**
	 * Prints the included template path and a link to a helpful plugin.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		$debug  = '<pre>';
		$debug .= esc_html( wp_normalize_path( (string) Debug_This::$template_included ) ) . "\n\n";

		// Only allow a safe anchor tag in the translated string.
		$url    = 'https://wordpress.org/plugins/what-the-file/';
		$debug .= sprintf(
			wp_kses(
				__( 'For more information, consider this plugin: <a href="%s">What The File</a>', 'debug-this' ),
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
		$debug .= '</pre>';

		return $debug;
	}
}
