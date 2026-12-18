<?php
/**
 * Saved queries extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists database queries run on the current page load.
 */
class Debug_This_Extension_Queries extends Debug_This_Source_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'queries';
		$this->name        = esc_html__( 'Saved Queries', 'debug-this' );
		$this->description = esc_html__( 'All queries run on the current page load (sans Debug This)', 'debug-this' );
		$this->group       = 'Query';
	}

	/**
	 * Prints the queries captured by Debug_This, or explains how to enable them.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		if ( Debug_This::$queries ) {
			return parent::render( $buffer, $template );
		}

		// Queries are only recorded when SAVEQUERIES is on, so tell the user how to enable it.
		if ( ! defined( 'SAVEQUERIES' ) ) {
			return '<span class="error">' . esc_html__( 'Please set define("SAVEQUERIES", true); in wp-config.php to see saved queries. Please disable when completed as this can be a large performance hit.', 'debug-this' ) . '</span>';
		}

		return esc_html__( 'No queries found.', 'debug-this' );
	}

	/**
	 * Lists the captured queries, with the plugin, theme or core that ran each one.
	 *
	 * @return array<string,array>
	 */
	protected function rows(): array {
		return ( new Debug_This_Query_Rows( new Debug_This_Query_Source( $this->finder() ) ) )->build( Debug_This::$queries );
	}
}
