<?php
/**
 * Variables extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists every defined global variable with an anchor menu on top.
 */
class Debug_This_Extension_Variables extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'variables';
		$this->name        = esc_html__( 'Variables', 'debug-this' );
		$this->description = esc_html__( 'List of all defined variables', 'debug-this' );
		$this->group       = 'PHP';
	}

	/**
	 * Prints each global with its type, preceded by a jump-link list.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		$debug   = '';
		$anchors = [];

		foreach ( $GLOBALS as $id => $values ) {
			// Skip the recursive $GLOBALS entry and the rendered-page $html.
			if ( 'GLOBALS' === $id || 'html' === $id ) {
				continue;
			}

			// Hide this plugin's own buffer hook from the list.
			if ( 'wp_filter' === $id ) {
				if ( isset( $values['template_redirect']['90210'] ) ) {
					unset( $values['template_redirect']['90210'] );
				}
			}

			$anchors[] = '<a href="#' . $id . '" class="scroll">' . $id . '</a>';

			$debug .= '<a name="' . $id . '"></a>';
			$debug .= '<h3>' . $id . '</h3>';

			// Print each value according to its type.
			if ( is_array( $values ) || is_object( $values ) ) {
				$debug .= $this->printer( $values, true );
			} elseif ( is_string( $values ) ) {
				$debug .= '<pre><code>(' . gettype( $values ) . ') ' . htmlentities( "$values" ) . '</code></pre>';
			} elseif ( is_numeric( $values ) ) {
				$debug .= '<pre><code>(' . gettype( $values ) . ') ' . $values . '</code></pre>';
			} elseif ( is_bool( $values ) ) {
				$debug .= '<pre><code>(' . gettype( $values ) . ') ' . ( $values ? 'true' : 'false' ) . '</code></pre>';
			} else {
				$debug .= '<pre><code>(' . gettype( $values ) . ') ' . print_r( $values, true ) . '</code></pre>';
			}
		}

		// Prepend the jump-link list so long output stays navigable.
		return '<p>' . join( ' | ', $anchors ) . '</p>' . $debug;
	}
}
