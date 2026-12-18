<?php
/**
 * WP debug log extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Displays (and can reset) the log written by WP_DEBUG_LOG.
 */
class Debug_This_Extension_Wp_Debug extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'wp-debug';
		$this->name        = esc_html__( 'WP Debug Log', 'debug-this' );
		$this->description = esc_html__( 'Displays a list of notices rendered by WP_DEBUG mode', 'debug-this' );
		$this->group       = 'PHP';
	}

	/**
	 * Prints the debug log contents, with a link to clear it.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		// Logging must be fully enabled for this mode to have anything to show.
		if ( ! ( defined( 'WP_DEBUG' ) && true === WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && true === WP_DEBUG_LOG ) ) {
			return esc_html__( "Please add the following to wp-config.php to use this mode.\ndefine('WP_DEBUG', true);\ndefine('WP_DEBUG_LOG', true);\ndefine('WP_DEBUG_DISPLAY', false);", 'debug-this' );
		}

		$path  = ini_get( 'error_log' );
		$debug = '';

		if ( file_exists( $path ) && is_writeable( $path ) ) {
			// Offer a nonce-protected link that resets the log file (prevents CSRF clearing via a crafted URL).
			add_debug_header_link(
				wp_nonce_url( Debug_This::get_current_debug_url() . '&clear-debug-log=true', 'debug_this_clear_log', 'debug-this-clear-nonce' ),
				esc_html__( 'Reset log file', 'debug-this' )
			);

			// Only clear when the request carries a valid nonce generated for this action.
			$nonce = isset( $_GET['debug-this-clear-nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['debug-this-clear-nonce'] ) ) : '';
			if ( isset( $_GET['clear-debug-log'] ) && wp_verify_nonce( $nonce, 'debug_this_clear_log' ) ) {
				// Truncate the file; file_put_contents() returns 0 bytes written on success.
				if ( 0 === file_put_contents( $path, '' ) ) {
					$debug .= esc_html__( 'Debug log was successfully cleared.', 'debug-this' );
				} else {
					$debug .= esc_html__( 'Debug log could not be reset. Please try again', 'debug-this' );
				}
			}

			// Plain print_r output so the log keeps its line breaks.
			$debug .= $this->printer( file_get_contents( $path ), true, true );
			if ( ! $debug ) {
				$debug .= esc_html__( 'Looking good! No notices were logged.', 'debug-this' );
			}
		} elseif ( touch( $path ) ) {
			// The log did not exist yet; it was just created.
			$debug = esc_html__( 'Looking good! No notices were logged.', 'debug-this' );
		} else {
			$debug = esc_html__( 'Could not open debug.log. Please make sure your wp-content folder is writeable by the web server user.', 'debug-this' );
		}

		return $debug;
	}
}
