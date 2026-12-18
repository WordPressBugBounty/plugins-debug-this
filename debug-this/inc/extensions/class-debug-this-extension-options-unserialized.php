<?php
/**
 * Options (unserialized) extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists all autoloaded options with serialized values expanded.
 */
class Debug_This_Extension_Options_Unserialized extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'options_unserialized';
		$this->name        = esc_html__( 'Options (unserialized)', 'debug-this' );
		$this->description = esc_html__( 'A list of all autoloaded options (unserialized)', 'debug-this' );
	}

	/**
	 * Prints wp_load_alloptions() with serialized values unserialized.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		$options_array = [];

		// maybe_unserialize() leaves plain values untouched.
		foreach ( wp_load_alloptions() as $key => $value ) {
			$options_array[ $key ] = maybe_unserialize( $value );
		}

		// Options whose name looks like a secret (API keys, tokens, passwords) are masked.
		return $this->printer( Debug_This_Secret_Masker::mask( $options_array ), true );
	}
}
