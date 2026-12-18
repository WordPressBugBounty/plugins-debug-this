<?php
/**
 * Current sidebars extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Finds get_sidebar()/dynamic_sidebar() calls in the current template.
 */
class Debug_This_Extension_Sidebars_Rendered extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'sidebars-current';
		$this->name        = esc_html__( 'Current Sidebars', 'debug-this' );
		$this->description = esc_html__( 'All instances of get_sidebar() and dynamic_sidebar() in the current template', 'debug-this' );
		$this->group       = 'Sidebar';
	}

	/**
	 * Scans the template source and prints the sidebars it calls.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Template file used for the request.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		// Read the template source and pull out every sidebar call.
		$template_contents = file_get_contents( $template );
		preg_match_all( '/(get_sidebar|dynamic_sidebar).+\)/', $template_contents, $matches );

		$sidebars = [];
		foreach ( $matches[0] as $sidebar ) {
			if ( 'get_sidebar()' === $sidebar ) {
				// Default sidebar: resolve the theme's sidebar.php.
				$sidebars[] = 'get_sidebar() ' . locate_template( 'sidebar.php' );
				continue;
			}

			// Extract the argument(s) between the parentheses.
			preg_match_all( '/\(.+\)/', $sidebar, $parts );
			foreach ( $parts[0] as $part ) {
				$sidebar_name = trim( $part, ' )(\'"' );

				if ( preg_match( '/dynamic/', $sidebar ) ) {
					$sidebars[] = sprintf( esc_html__( 'Dynamic Sidebar: %s', 'debug-this' ), $sidebar_name );
				} else {
					// Named sidebar: resolve sidebar-{name}.php or report it missing.
					$path       = locate_template( "$sidebar_name.php" );
					$path       = $path ? $path : sprintf( esc_html__( 'Missing sidebar template for %s.php', 'debug-this' ), $sidebar_name );
					$sidebars[] = "get_sidebar('$sidebar_name') $path";
				}
			}
		}

		$debug = '<pre>' . sprintf( esc_html__( 'Current Template: %s', 'debug-this' ), wp_normalize_path( $template ) ) . '</pre>';
		if ( $sidebars ) {
			$debug .= $this->printer( $sidebars, true ) . "\n";
		} else {
			$debug .= '<p>' . esc_html__( 'No sidebars were found in this template.', 'debug-this' ) . '</p>';
		}

		return $debug;
	}
}
