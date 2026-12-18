<?php
/**
 * Filters extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists every registered filter/action callback ($wp_filter).
 */
class Debug_This_Extension_Filters extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'filters';
		$this->name        = esc_html__( 'Filters', 'debug-this' );
		$this->description = esc_html__( '$wp_filter contains all registered filters', 'debug-this' );
		$this->group       = 'Filters And Actions';
	}

	/**
	 * Prints hook => priority => callback name for all registered hooks.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		global $wp_filter;

		$filters_array = [];
		foreach ( $wp_filter as $id => $groups ) {
			// Hide the plugin's own hook.
			if ( 'debug_this' === $id ) {
				continue;
			}
			foreach ( $groups as $priority => $filters ) {
				// 90210 is the priority this plugin uses for its own callbacks.
				if ( 90210 === $priority ) {
					continue;
				}
				foreach ( $filters as $filter => $values ) {
					// Turn the callback into a readable name based on its type.
					if ( is_string( $values['function'] ) ) {
						// A function in the global namespace.
						$callback = $values['function'];
					} elseif ( $values['function'] instanceof Closure ) {
						// An anonymous function.
						$callback = 'anonymous function';
					} elseif ( is_object( $values['function'] ) ) {
						// An object with __invoke(): not a Closure, and not an array either.
						$callback = get_class( $values['function'] ) . '->__invoke';
					} elseif ( is_object( $values['function'][0] ) ) {
						// An instantiated class.
						$callback = get_class( $values['function'][0] ) . '->' . $values['function'][1];
					} elseif ( is_array( $values['function'] ) ) {
						// A static method.
						$callback = $values['function'][0] . '->' . $values['function'][1];
					} else {
						$callback = '';
					}

					if ( $callback ) {
						$filters_array[ $id ][ $priority ][ $filter ] = $callback;
					}
				}
			}
		}

		return $this->printer( $filters_array );
	}
}
