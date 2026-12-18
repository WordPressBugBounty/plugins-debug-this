<?php
/**
 * Themes extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists the current theme and all installed WP_Theme objects.
 */
class Debug_This_Extension_Themes extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'themes';
		$this->name        = esc_html__( 'Themes', 'debug-this' );
		$this->description = esc_html__( 'List of all WP_Theme objects', 'debug-this' );
		$this->group       = 'Themes';
	}

	/**
	 * Prints wp_get_theme() and wp_get_themes().
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		$debug  = '<h3 class="emphasize">' . esc_html__( 'Current Theme', 'debug-this' ) . '</h3>';
		$debug .= $this->printer( wp_get_theme() ) . "\n\n";
		$debug .= '<h3 class="emphasize">' . esc_html__( 'Themes', 'debug-this' ) . '</h3>';
		$debug .= $this->printer( wp_get_themes() );

		return $debug;
	}

	/**
	 * WP_Theme objects are only available from WordPress 3.4.
	 *
	 * @return bool
	 */
	public function is_available() {
		return get_bloginfo( 'version' ) >= 3.4;
	}
}
