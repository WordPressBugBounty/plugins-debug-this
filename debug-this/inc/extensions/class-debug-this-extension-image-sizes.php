<?php
/**
 * Image sizes extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists all registered image sizes and their definitions.
 */
class Debug_This_Extension_Image_Sizes extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'imagesizes';
		$this->name        = esc_html__( 'Image Sizes', 'debug-this' );
		$this->description = esc_html__( 'All registered image sizes. Uses get_intermediate_image_sizes() & global $_wp_additional_image_sizes', 'debug-this' );
		$this->group       = 'Media';
	}

	/**
	 * Prints size names and the additional size definitions.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		global $_wp_additional_image_sizes;

		$sizes = get_intermediate_image_sizes();

		$debug  = '<h3>' . esc_html__( 'Registered Size Names', 'debug-this' ) . '</h3>';
		$debug .= $this->printer( $sizes );
		$debug .= '<h3>' . esc_html__( 'Registered Size Definitions', 'debug-this' ) . '</h3>';
		$debug .= $this->printer( $_wp_additional_image_sizes );

		return $debug;
	}
}
