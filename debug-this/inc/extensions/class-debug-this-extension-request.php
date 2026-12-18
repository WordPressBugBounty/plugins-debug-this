<?php
/**
 * Request extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Shows the current request object ($wp).
 */
class Debug_This_Extension_Request extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'request';
		$this->name        = esc_html__( 'Request', 'debug-this' );
		$this->description = esc_html__( 'Current request', 'debug-this' );
		$this->group       = 'Query';
	}

	/**
	 * Prints $wp, linking the matched rewrite rule to the Rewrites mode.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		global $wp;

		// Turn the matched rule into a link to the rewrites view (escaped, as it comes from the request).
		$wp->matched_rule = "<a href='?debug=rewrites'>" . esc_html( $wp->matched_rule ) . '</a>';

		return $this->printer( $wp );
	}
}
