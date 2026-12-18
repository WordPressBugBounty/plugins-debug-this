<?php
/**
 * Constants extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists every defined PHP constant.
 */
class Debug_This_Extension_Constants extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'constants';
		$this->name        = esc_html__( 'Constants', 'debug-this' );
		$this->description = esc_html__( 'Defined Constants', 'debug-this' );
		$this->group       = 'PHP';
	}

	/**
	 * Prints get_defined_constants() with the category of each constant.
	 *
	 * PHP does not record where a constant was defined, so the category (the PHP extension, or "user"
	 * for everything defined by WordPress, plugins and themes) is the most that can be told.
	 * false and empty values need no highlighting here: the renderer prints them distinctly.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		$rows = [];

		foreach ( get_defined_constants( true ) as $category => $constants ) {
			foreach ( $constants as $name => $value ) {
				// Only the constants defined by WordPress, plugins and the theme can hold secrets; PHP's own are shown as they are.
				$rows[ $name ] = [
					__( 'Value', 'debug-this' )    => 'user' === $category ? Debug_This_Secret_Masker::mask_value( (string) $name, $value ) : $value,
					__( 'Category', 'debug-this' ) => 'user' === $category ? __( 'User defined (WordPress, plugins, theme)', 'debug-this' ) : $category,
				];
			}
		}

		return $this->printer( $rows );
	}
}
