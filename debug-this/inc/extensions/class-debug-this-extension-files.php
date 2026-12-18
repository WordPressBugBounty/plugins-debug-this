<?php
/**
 * Files extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists all required and included PHP files.
 */
class Debug_This_Extension_Files extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'files';
		$this->name        = esc_html__( 'Files', 'debug-this' );
		$this->description = esc_html__( 'All required and included files', 'debug-this' );
		$this->group       = 'PHP';
	}

	/**
	 * Prints required and included files.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		$debug  = '<h3 class="emphasize">' . esc_html__( 'Required Files', 'debug-this' ) . '</h3>';
		$debug .= $this->printer( get_required_files() );
		$debug .= '<h3 class="emphasize">' . esc_html__( 'Included Files', 'debug-this' ) . '</h3>';
		$debug .= $this->printer( get_included_files() );

		return $debug;
	}
}
