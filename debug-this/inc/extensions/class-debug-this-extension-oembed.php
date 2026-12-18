<?php
/**
 * oEmbed extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Shows the oEmbed object with its registered providers.
 */
class Debug_This_Extension_Oembed extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'oembed';
		$this->name        = esc_html__( 'oEmbed', 'debug-this' );
		$this->description = esc_html__( 'Registered oEmbed providers', 'debug-this' );
		$this->group       = 'Media';
	}

	/**
	 * Prints the WP_oEmbed instance.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		// Make sure the oEmbed class is loaded before requesting the instance.
		include_once ABSPATH . '/wp-includes/class-oembed.php';

		return $this->printer( _wp_oembed_get_object() );
	}
}
