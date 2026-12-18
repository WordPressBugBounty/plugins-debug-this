<?php
/**
 * Rewrites extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Shows the current rewrite match and the cached rewrite rules.
 */
class Debug_This_Extension_Rewrites extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'rewrites';
		$this->name        = esc_html__( 'Rewrites', 'debug-this' );
		$this->description = esc_html__( 'A list of all cached rewrites. To refresh the cache, visit Settings->Permalinks', 'debug-this' );
		$this->group       = 'Query';
	}

	/**
	 * Prints the matched rule/query and a table of all rewrite rules.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		global $wp_rewrite, $wp;

		// Rewrite rules only exist when pretty permalinks are on.
		if ( ! get_option( 'permalink_structure' ) ) {
			return esc_html__( 'Pretty permalinks must be enabled to use this mode. To set a permalink structure, go to Settings->Permalinks in wp-admin.', 'debug-this' );
		}

		$debug  = '<h3>' . esc_html__( 'Current Rewrite', 'debug-this' ) . '</h3>';
		$debug .= esc_html__( 'Matched Rule', 'debug-this' ) . ": <span class='current'>" . esc_html( $wp->matched_rule ) . "</span>\n";
		$debug .= esc_html__( 'Matched Query', 'debug-this' ) . ': ' . esc_html( $wp->matched_query ) . "\n";
		$debug .= esc_html__( 'Query String', 'debug-this' ) . ': ' . esc_html( $wp->query_string ) . "\n\n";
		$debug .= '<h3>' . esc_html__( 'Rewrite Rules', 'debug-this' ) . '</h3>';

		if ( ! empty( $wp_rewrite->rules ) ) {
			$debug .= '<table><thead><tr>';
			$debug .= '<td><strong>' . esc_html__( 'Rule', 'debug-this' ) . '</strong></td><td><strong>' . esc_html__( 'Rewrite', 'debug-this' ) . '</strong></td>';
			$debug .= '</tr></thead><tbody>';
			foreach ( $wp_rewrite->rules as $rule => $rewrite ) {
				// Highlight the rule that matched the current request.
				$class  = $wp->matched_rule === $rule ? 'class="current"' : '';
				$debug .= '<tr><td ' . $class . '>' . esc_html( $rule ) . '</td><td ' . $class . '>' . esc_html( $rewrite ) . '</td></tr>';
			}
			$debug .= '</tbody></table>';
		} else {
			// Append (not echo) so the message appears in the right place in the output.
			$debug .= esc_html__( 'No rules defined.', 'debug-this' );
		}

		return $debug;
	}
}
