<?php
/**
 * Builds the table rows of the Saved Queries report.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Class Debug_This_Query_Rows
 *
 * $wpdb->queries stores every query as a plain list (SQL, time, caller, start, data), so without
 * names the table headers would be 0, 1, 2... The renderer uses the array keys as column headers,
 * hence the keys built here are the labels shown to the user.
 */
class Debug_This_Query_Rows {

	/**
	 * Finds the plugin, theme or core behind each query.
	 *
	 * @var Debug_This_Query_Source
	 */
	private $source;

	/**
	 * Sets the collaborators.
	 *
	 * @param Debug_This_Query_Source $source Query source finder.
	 */
	public function __construct( Debug_This_Query_Source $source ) {
		$this->source = $source;
	}

	/**
	 * Builds the rows.
	 *
	 * @param array $queries Entries of $wpdb->queries.
	 *
	 * @return array Entries keyed by human readable labels.
	 */
	public function build( array $queries ): array {
		$rows = [];

		foreach ( $queries as $key => $query ) {
			// Unknown shape: leave it untouched rather than guess.
			if ( ! is_array( $query ) ) {
				$rows[ $key ] = $query;
				continue;
			}

			$row  = [
				__( 'Query', 'debug-this' )          => $query[0] ?? '',
				__( 'Time (seconds)', 'debug-this' ) => $query[1] ?? '',
			];
			$row += $this->source_columns( $query[2] ?? '' );

			$row[ __( 'Started at (Unix)', 'debug-this' ) ] = $query[3] ?? '';

			// Extra data (WP 5.3+, e.g. added by plugins) is usually empty, so only show it when present.
			if ( ! empty( $query[4] ) ) {
				$row[ __( 'Extra data', 'debug-this' ) ] = $query[4];
			}

			$rows[ $key ] = $row;
		}

		return $rows;
	}

	/**
	 * Builds the columns that tell who ran a query: its source, and the full call stack.
	 *
	 * @param mixed $stack Caller text saved by WordPress (comma separated call stack).
	 *
	 * @return array<string,string> Plain text, escaped by the renderer.
	 */
	private function source_columns( $stack ): array {
		$source_column = Debug_This_Source_Label::column();
		$stack_column  = __( 'Call stack', 'debug-this' );

		if ( ! is_string( $stack ) || '' === $stack ) {
			return [
				$source_column => '',
				$stack_column  => '',
			];
		}

		return [
			$source_column => Debug_This_Source_Label::for_component( $this->source->resolve( $stack ) ),
			$stack_column  => implode( "\n", $this->source->call_stack( $stack ) ),
		];
	}
}
