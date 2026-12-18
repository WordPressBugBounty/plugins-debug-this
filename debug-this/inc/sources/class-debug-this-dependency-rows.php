<?php
/**
 * Builds the table rows of the Scripts and Styles reports.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Class Debug_This_Dependency_Rows
 *
 * Turns the registered scripts or styles (WP_Dependencies) into one labeled row per handle,
 * with the plugin, theme or core that provides the file.
 */
class Debug_This_Dependency_Rows {

	/**
	 * Finds the component behind each file URL.
	 *
	 * @var Debug_This_Component_Finder
	 */
	private $finder;

	/**
	 * Sets the collaborators.
	 *
	 * @param Debug_This_Component_Finder $finder Component finder.
	 */
	public function __construct( Debug_This_Component_Finder $finder ) {
		$this->finder = $finder;
	}

	/**
	 * Builds the rows.
	 *
	 * @param WP_Dependencies $dependencies Registered scripts or styles.
	 *
	 * @return array<string,array> Rows keyed by handle; the keys of a row are the column labels.
	 */
	public function build( WP_Dependencies $dependencies ): array {
		$rows = [];

		foreach ( $dependencies->registered as $handle => $dependency ) {
			// A handle without a file is a group of other handles (e.g. "jquery"), its "src" is false.
			$src = is_string( $dependency->src ) ? $dependency->src : '';

			$row = [
				Debug_This_Source_Label::column() => Debug_This_Source_Label::for_component( $this->finder->from_url( $src ) ),
				__( 'URL', 'debug-this' )         => $src,
				__( 'Version', 'debug-this' )     => $dependency->ver,
				__( 'Depends on', 'debug-this' )  => $dependency->deps,
			];

			// Inline code and data attached to the handle: usually empty, so only shown when there is some.
			if ( ! empty( $dependency->extra ) ) {
				$row[ __( 'Extra data', 'debug-this' ) ] = $dependency->extra;
			}

			$rows[ $handle ] = $row;
		}

		return $rows;
	}
}
