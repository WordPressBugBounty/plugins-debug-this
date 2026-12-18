<?php
/**
 * Base class of the reports that show where each row comes from.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Class Debug_This_Source_Extension
 *
 * A report only says what its rows are (rows()); printing them with a selector on the Source
 * column is the same for all of them, so it lives here.
 */
abstract class Debug_This_Source_Extension extends Debug_This_Extension {

	/**
	 * Finds the component behind each file. Created on first use, so a report that is not shown costs nothing.
	 *
	 * @var Debug_This_Component_Finder|null
	 */
	private $finder = null;

	/**
	 * Builds the rows of the report.
	 *
	 * @return array<string,array> Rows keyed by name; the keys of a row are the column labels,
	 *                             and one of them is Debug_This_Source_Label::column().
	 */
	abstract protected function rows(): array;

	/**
	 * Prints the rows, with a selector to show only one source.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		return Debug_This_Renderer::render(
			$this->rows(),
			[ Debug_This_Source_Label::column() => __( 'All sources', 'debug-this' ) ]
		);
	}

	/**
	 * Gets the component finder of this report. One instance serves all its rows, because it remembers
	 * what it already looked up and the rows of a report share a few folders.
	 *
	 * @return Debug_This_Component_Finder
	 */
	protected function finder(): Debug_This_Component_Finder {
		if ( null === $this->finder ) {
			$this->finder = new Debug_This_Component_Finder();
		}

		return $this->finder;
	}
}
