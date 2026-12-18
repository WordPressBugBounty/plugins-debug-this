<?php
/**
 * Builds the table rows of the Classes and Functions reports.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Class Debug_This_Declaration_Rows
 *
 * Turns a list of class or function names into one labeled row per name, with the plugin, theme,
 * core or PHP that declares it, and the file and line.
 */
class Debug_This_Declaration_Rows {

	/**
	 * Finds the component behind each file.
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
	 * Builds the rows of declared classes.
	 *
	 * @param string[] $names Names of classes that exist.
	 *
	 * @return array<string,array> Rows keyed by class name.
	 */
	public function classes( array $names ): array {
		$rows = [];

		foreach ( $names as $name ) {
			$rows[ $name ] = $this->columns( new ReflectionClass( $name ) );
		}

		return $rows;
	}

	/**
	 * Builds the rows of declared functions.
	 *
	 * @param string[] $names Names of functions that exist.
	 *
	 * @return array<string,array> Rows keyed by function name.
	 */
	public function functions( array $names ): array {
		$rows = [];

		foreach ( $names as $name ) {
			$rows[ $name ] = $this->columns( new ReflectionFunction( $name ) );
		}

		return $rows;
	}

	/**
	 * Builds the columns of a class or function: where it comes from, and the file and line that declare it.
	 *
	 * @param ReflectionClass|ReflectionFunction $reflection The declaration.
	 *
	 * @return array<string,string>
	 */
	private function columns( $reflection ): array {
		// Code built into PHP has no file.
		$file = (string) $reflection->getFileName();

		return [
			Debug_This_Source_Label::column() => Debug_This_Source_Label::for_component( $this->finder->from_file( $file ) ),
			__( 'File', 'debug-this' )        => Debug_This_Source_Label::location( $file, (int) $reflection->getStartLine() ),
		];
	}
}
