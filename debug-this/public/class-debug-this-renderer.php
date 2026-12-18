<?php
/**
 * Human friendly renderer for debug data.
 *
 * Replaces the Kint / print_r output with ordered, readable HTML tables.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Turns any PHP value into sortable, filterable HTML tables.
 *
 * The layout is picked from the shape of the data:
 * - list of similar records     => one table, one column per field;
 * - key/value map or flat list  => two column table (Key / Value);
 * - nested arrays and objects   => collapsed <details> inside the cell;
 * - long or multi-line strings  => collapsed <details> with a <pre> block.
 *
 * Everything printed is escaped. Depth, item and node limits keep huge or
 * recursive structures ($wp_query, backtraces...) from exhausting memory.
 *
 * Styling uses Tailwind utilities (light + dark), compiled from
 * public/src/embed.css. Class names are written out in full on purpose: the
 * Tailwind build scans this file, so a name built by concatenation is lost.
 * JS hooks are data-* attributes, never styling classes.
 */
final class Debug_This_Renderer {

	/**
	 * Deepest level of nested containers that is expanded.
	 */
	private const MAX_DEPTH = 6;

	/**
	 * Maximum rows printed per table (nested levels).
	 */
	private const MAX_ITEMS = 1000;

	/**
	 * Maximum rows printed for the top level table.
	 */
	private const MAX_ROOT_ITEMS = 5000;

	/**
	 * Maximum number of rows rendered for one render() call, across all levels.
	 */
	private const MAX_NODES = 20000;

	/**
	 * Most columns a "list of records" table may have.
	 */
	private const MAX_COLUMNS = 14;

	/**
	 * Length of the one line preview shown for long strings.
	 */
	private const PREVIEW_LENGTH = 120;

	/**
	 * Card that wraps the root table / text (Preline style).
	 */
	private const CARD = 'rounded-xl border border-gray-200 bg-white shadow-xs dark:border-neutral-700 dark:bg-neutral-800';

	/**
	 * Small button / dropdown trigger.
	 */
	private const BUTTON = 'inline-flex cursor-pointer items-center gap-x-1 rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-base font-medium text-gray-800 shadow-2xs hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-blue-500 dark:border-neutral-700 dark:bg-neutral-800 dark:text-neutral-200 dark:hover:bg-neutral-700';

	/**
	 * Toolbar field (the row filter box and the selectors).
	 */
	private const FIELD = 'block w-full max-w-xs rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-base text-gray-800 placeholder:text-gray-400 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 focus:outline-hidden dark:border-neutral-700 dark:bg-neutral-900 dark:text-neutral-200 dark:placeholder:text-neutral-500';

	/**
	 * Muted, italic text (null, empty, limits).
	 */
	private const MUTED = 'text-gray-400 italic dark:text-neutral-500';

	/**
	 * Expandable value (<summary> colours; the chevron is in embed.css).
	 */
	private const SUMMARY = 'text-lg text-blue-600 select-none hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300';

	/**
	 * Code block (long strings).
	 */
	private const PRE = 'mt-2 max-h-96 overflow-auto rounded-lg border border-gray-200 bg-gray-50 p-3 font-mono text-lg break-all whitespace-pre-wrap text-gray-800 dark:border-neutral-700 dark:bg-neutral-900 dark:text-neutral-200';

	/**
	 * Longest string printed in full.
	 */
	private const MAX_STRING = 50000;

	/**
	 * Rows rendered so far (guards total output size).
	 *
	 * @var int
	 */
	private int $nodes = 0;

	/**
	 * Object ids on the path being rendered (guards against circular references).
	 *
	 * @var array<int, bool>
	 */
	private array $seen = [];

	/**
	 * Renders a value as HTML.
	 *
	 * @param mixed                $data           Value to render.
	 * @param array<string,string> $select_columns Optional selectors for the toolbar of the top level table: the label
	 *                                             of a column => the text of the "show all" option. Each selector lists
	 *                                             the distinct values of that column.
	 *
	 * @return string Escaped HTML.
	 */
	public static function render( $data, array $select_columns = [] ): string {
		return ( new self() )->render_root( $data, $select_columns );
	}

	/**
	 * Renders the top level value.
	 *
	 * @param mixed                $data           Value to render.
	 * @param array<string,string> $select_columns Toolbar selectors (see render()).
	 *
	 * @return string
	 */
	private function render_root( $data, array $select_columns ): string {
		// Plain text (e.g. a log file): keep the line breaks, nothing to tabulate.
		if ( is_string( $data ) ) {
			if ( '' === $data ) {
				return '';
			}

			return '<pre class="' . self::CARD . ' m-0 overflow-auto p-4 font-mono text-lg break-all whitespace-pre-wrap text-gray-800 dark:text-neutral-200">' . esc_html( $this->clean_string( $data ) ) . '</pre>';
		}

		// Other scalars (int, bool, null...) are printed as a single value.
		if ( ! $this->is_container( $data ) ) {
			return '<div data-dt-wrap class="' . self::CARD . ' p-4">' . $this->render_value( $data, 0 ) . '</div>';
		}

		list( $rows, $visibility ) = $this->get_rows( $data );

		if ( [] === $rows ) {
			return '<div data-dt-wrap class="' . self::CARD . ' p-4"><span class="' . self::MUTED . '">' . esc_html__( 'No data.', 'debug-this' ) . '</span></div>';
		}

		// Track the root object so a circular reference back to it is detected.
		if ( is_object( $data ) ) {
			$this->seen[ spl_object_id( $data ) ] = true;
		}

		$total = count( $rows );

		$html  = '<div data-dt-wrap class="' . self::CARD . '">';
		$html .= $this->render_toolbar( $total, $this->render_selects( $rows, $select_columns ) );
		$html .= $this->render_table( $rows, $visibility, 0, true );
		$html .= '</div>';

		return $html;
	}

	/**
	 * Renders the filter box and the expand / collapse buttons.
	 *
	 * The behaviour is attached by public/js/debug-this-table.js.
	 *
	 * @param int    $total   Number of top level rows.
	 * @param string $selects Selectors printed next to the filter box (see render_selects()).
	 *
	 * @return string
	 */
	private function render_toolbar( int $total, string $selects ): string {
		$label = sprintf(
			/* translators: %s: number of rows. */
			_n( '%s row', '%s rows', $total, 'debug-this' ),
			number_format_i18n( $total )
		);

		$html  = '<div class="flex flex-wrap items-center gap-2 rounded-t-xl border-b border-gray-200 px-4 py-3 dark:border-neutral-700">';
		$html .= '<input type="search" data-dt-filter class="' . self::FIELD . '" placeholder="' . esc_attr__( 'Filter rows…', 'debug-this' ) . '" aria-label="' . esc_attr__( 'Filter rows', 'debug-this' ) . '">';
		$html .= $selects;
		$html .= '<span data-dt-count class="me-auto text-base text-gray-500 dark:text-neutral-400" data-total="' . esc_attr( (string) $total ) . '" data-label="' . esc_attr( $label ) . '">' . esc_html( $label ) . '</span>';
		$html .= '<button type="button" class="' . self::BUTTON . '" data-dt-action="expand">' . esc_html__( 'Expand all', 'debug-this' ) . '</button>';
		$html .= '<button type="button" class="' . self::BUTTON . '" data-dt-action="collapse">' . esc_html__( 'Collapse all', 'debug-this' ) . '</button>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Renders a table, choosing the "records" or the "key / value" layout.
	 *
	 * @param array $rows       Rows to print (key => value).
	 * @param array $visibility Property visibility by key (objects only).
	 * @param int   $depth      Nesting level.
	 * @param bool  $is_root    Whether this is the top level table.
	 *
	 * @return string
	 */
	private function render_table( array $rows, array $visibility, int $depth, bool $is_root = false ): string {
		$is_list = array_is_list( $rows );
		$total   = count( $rows );
		$limit   = $is_root ? self::MAX_ROOT_ITEMS : self::MAX_ITEMS;

		// Cap very large tables, a note below the rows tells how many were skipped.
		if ( $total > $limit ) {
			$rows = array_slice( $rows, 0, $limit, true );
		}

		$this->nodes += count( $rows );

		$records = $this->get_records( $rows );
		$key_th  = $is_list ? '#' : __( 'Key', 'debug-this' );
		// Nested tables are a bit more compact than the root one.
		$pad    = $depth > 0 ? 'px-3 py-1.5' : 'px-4 py-2';
		$cell   = $pad . ' align-top text-lg text-gray-800 dark:text-neutral-200';
		$key_td = $pad . ' align-top font-mono text-lg font-medium whitespace-nowrap text-gray-900 dark:text-neutral-100';

		// Records tables get a "Columns" dropdown (show / hide), printed above the table.
		$html = null !== $records ? $this->render_columns_menu( $records['columns'] ) : '';

		// data-dt-table="root|nested" is the JS hook (filter, sort); there is no styling class to depend on.
		$html .= '<div class="overflow-x-auto' . ( $is_root ? ' rounded-b-xl' : '' ) . '"><table data-dt-table="' . ( $is_root ? 'root' : 'nested' ) . '" class="m-0 min-w-full border-collapse divide-y divide-gray-200 text-start dark:divide-neutral-700"><thead class="bg-gray-50 dark:bg-neutral-900/60"><tr>';

		if ( null !== $records ) {
			$html .= $this->render_th( $key_th );
			foreach ( $records['columns'] as $column ) {
				$html .= $this->render_th( (string) $column );
			}
			$colspan = count( $records['columns'] ) + 1;
		} else {
			$html   .= $this->render_th( $key_th ) . $this->render_th( __( 'Value', 'debug-this' ) );
			$colspan = 2;
		}

		$html .= '</tr></thead><tbody class="divide-y divide-gray-200 dark:divide-neutral-700">';

		if ( null !== $records ) {
			foreach ( $records['rows'] as $key => $props ) {
				$html .= '<tr class="hover:bg-gray-50 dark:hover:bg-neutral-700/40"><td class="' . $key_td . '">' . esc_html( (string) $key ) . '</td>';
				foreach ( $records['columns'] as $column ) {
					$html .= '<td class="' . $cell . '">' . ( array_key_exists( $column, $props ) ? $this->render_value( $props[ $column ], $depth ) : '<span class="' . self::MUTED . '">&mdash;</span>' ) . '</td>';
				}
				$html .= '</tr>';
			}
		} else {
			foreach ( $rows as $key => $value ) {
				$html .= '<tr class="hover:bg-gray-50 dark:hover:bg-neutral-700/40"><td class="' . $key_td . '">' . esc_html( (string) $key );

				// Show "protected" / "private" next to non-public object properties.
				if ( isset( $visibility[ $key ] ) ) {
					$html .= ' <span class="ms-1.5 rounded-md bg-gray-100 px-1.5 py-0.5 font-sans text-sm font-medium tracking-wide text-gray-500 uppercase dark:bg-neutral-700 dark:text-neutral-400">' . esc_html( $visibility[ $key ] ) . '</span>';
				}

				$html .= '</td><td class="' . $cell . '">' . $this->render_value( $value, $depth ) . '</td></tr>';
			}
		}

		if ( $total > $limit ) {
			$html .= '<tr data-dt-more><td class="' . $pad . ' text-base text-gray-500 italic dark:text-neutral-400" colspan="' . esc_attr( (string) $colspan ) . '">' . esc_html(
				sprintf(
					/* translators: %s: number of rows that are not shown. */
					__( '… and %s more rows not shown.', 'debug-this' ),
					number_format_i18n( $total - $limit )
				)
			) . '</td></tr>';
		}

		return $html . '</tbody></table></div>';
	}

	/**
	 * Renders a sortable column header.
	 *
	 * @param string $label Column label.
	 *
	 * @return string
	 */
	private function render_th( string $label ): string {
		return '<th scope="col" aria-sort="none" class="px-4 py-2.5 text-start text-base font-semibold tracking-wide whitespace-nowrap text-gray-500 uppercase dark:text-neutral-400"><button type="button" data-dt-sort class="inline-flex cursor-pointer items-center uppercase hover:text-gray-800 focus:outline-hidden focus-visible:text-blue-600 dark:hover:text-neutral-200">' . esc_html( $label ) . '</button></th>';
	}

	/**
	 * Detects a "list of records" and returns its columns and rows.
	 *
	 * Requires 2+ rows that are all arrays/objects sharing most of their keys.
	 * Anything else reads better as a key / value table.
	 *
	 * @param array $rows Rows of the table.
	 *
	 * @return array|null [ 'columns' => [...], 'rows' => [ key => [ column => value ] ] ] or null.
	 */
	private function get_records( array $rows ): ?array {
		if ( count( $rows ) < 2 ) {
			return null;
		}

		$converted = [];
		$union     = [];
		$cells     = 0;

		foreach ( $rows as $key => $row ) {
			if ( ! $this->is_container( $row ) ) {
				return null;
			}

			list( $props ) = $this->get_rows( $row );
			if ( [] === $props ) {
				return null;
			}

			$converted[ $key ] = $props;
			$cells            += count( $props );

			foreach ( array_keys( $props ) as $column ) {
				$union[ $column ] = true;
			}

			// Too many columns: a table this wide is harder to read than key / value.
			if ( count( $union ) > self::MAX_COLUMNS ) {
				return null;
			}
		}

		// Rows must fill at least half of the grid, otherwise they are not "similar".
		if ( ( $cells / ( count( $converted ) * count( $union ) ) ) < 0.5 ) {
			return null;
		}

		return [
			'columns' => array_keys( $union ),
			'rows'    => $converted,
		];
	}

	/**
	 * Renders one value (a table cell).
	 *
	 * @param mixed $value Value to print.
	 * @param int   $depth Number of container levels already expanded above this value.
	 *
	 * @return string
	 */
	private function render_value( $value, int $depth ): string {
		if ( null === $value ) {
			return '<span class="' . self::MUTED . '">null</span>';
		}

		if ( is_bool( $value ) ) {
			return $value
				? '<span class="inline-flex items-center rounded-full bg-emerald-100 px-2 py-0.5 text-base font-medium text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300">true</span>'
				: '<span class="inline-flex items-center rounded-full bg-red-100 px-2 py-0.5 text-base font-medium text-red-800 dark:bg-red-500/15 dark:text-red-300">false</span>';
		}

		if ( is_int( $value ) || is_float( $value ) ) {
			return '<span class="font-mono text-lg text-teal-700 dark:text-teal-300">' . esc_html( (string) $value ) . '</span>';
		}

		if ( is_string( $value ) ) {
			return $this->render_string( $value );
		}

		if ( $this->is_container( $value ) ) {
			return $this->render_nested( $value, $depth );
		}

		// Enums (PHP 8.1): print Class::Case.
		if ( $value instanceof UnitEnum ) {
			return '<span class="font-mono text-lg text-violet-700 dark:text-violet-300">' . esc_html( get_class( $value ) . '::' . $value->name ) . '</span>';
		}

		// Resources and anything else that can't be expanded.
		if ( is_resource( $value ) ) {
			return '<span class="' . self::MUTED . '">' . esc_html( 'resource (' . get_resource_type( $value ) . ')' ) . '</span>';
		}

		return '<span class="' . self::MUTED . '">' . esc_html( gettype( $value ) ) . '</span>';
	}

	/**
	 * Renders a string: short ones inline, long / multi-line ones collapsed.
	 *
	 * @param string $value String to print.
	 *
	 * @return string
	 */
	private function render_string( string $value ): string {
		if ( '' === $value ) {
			return '<span class="' . self::MUTED . '">' . esc_html__( 'empty string', 'debug-this' ) . '</span>';
		}

		// Invalid UTF-8 would be emptied by esc_html(), so describe it instead.
		if ( '' === wp_check_invalid_utf8( $value ) ) {
			return '<span class="' . self::MUTED . '">' . esc_html(
				sprintf(
					/* translators: %s: size in bytes. */
					__( 'binary data (%s bytes)', 'debug-this' ),
					number_format_i18n( strlen( $value ) )
				)
			) . '</span>';
		}

		$is_multiline = false !== strpos( $value, "\n" );

		if ( ! $is_multiline && mb_strlen( $value ) <= self::PREVIEW_LENGTH ) {
			return '<span class="font-mono text-lg break-words">' . esc_html( $value ) . '</span>';
		}

		// One line preview + full text on demand.
		$first_line = (string) strtok( $value, "\n" );
		$preview    = mb_substr( $first_line, 0, self::PREVIEW_LENGTH ) . '…';
		$meta       = sprintf(
			/* translators: %s: number of characters. */
			_n( '%s char', '%s chars', mb_strlen( $value ), 'debug-this' ),
			number_format_i18n( mb_strlen( $value ) )
		);

		return '<details data-dt-details><summary class="' . self::SUMMARY . '"><span class="font-mono text-lg break-words text-gray-800 dark:text-neutral-200">' . esc_html( $preview ) . '</span> <span class="ms-1 text-base text-gray-400 dark:text-neutral-500">' . esc_html( $meta ) . '</span></summary>'
			. '<pre class="' . self::PRE . '">' . esc_html( $this->clean_string( $value ) ) . '</pre></details>';
	}

	/**
	 * Renders an array or object as a collapsed, expandable table.
	 *
	 * @param array|object $value Container to print.
	 * @param int          $depth Nesting level of the table the value is in.
	 *
	 * @return string
	 */
	private function render_nested( $value, int $depth ): string {
		$is_object = is_object( $value );
		// Anonymous class names contain a NUL byte, strtok() drops everything after it.
		$class = $is_object ? (string) strtok( get_class( $value ), "\0" ) : '';

		// A circular reference: print a marker instead of looping forever.
		if ( $is_object && isset( $this->seen[ spl_object_id( $value ) ] ) ) {
			return '<span class="' . self::MUTED . '">' . esc_html( '*RECURSION* ' . $class ) . '</span>';
		}

		list( $rows, $visibility ) = $this->get_rows( $value );
		$count                     = count( $rows );

		if ( 0 === $count ) {
			return $is_object
				? '<span class="font-mono text-lg text-violet-700 dark:text-violet-300">' . esc_html( $class ) . '</span>'
				: '<span class="' . self::MUTED . '">' . esc_html__( 'empty', 'debug-this' ) . '</span>';
		}

		if ( $is_object ) {
			$label = sprintf(
				/* translators: 1: class name, 2: number of properties. */
				_n( '%1$s · %2$s property', '%1$s · %2$s properties', $count, 'debug-this' ),
				$class,
				number_format_i18n( $count )
			);
		} else {
			$label = sprintf(
				/* translators: %s: number of items. */
				_n( '%s item', '%s items', $count, 'debug-this' ),
				number_format_i18n( $count )
			);
		}

		// Depth / size limits reached: show the summary without expanding.
		if ( $depth >= self::MAX_DEPTH || $this->nodes >= self::MAX_NODES ) {
			return '<span class="' . self::MUTED . '">' . esc_html( $label . ' — ' . __( 'not expanded (limit reached)', 'debug-this' ) ) . '</span>';
		}

		if ( $is_object ) {
			$this->seen[ spl_object_id( $value ) ] = true;
		}

		$html = '<details data-dt-details><summary class="' . self::SUMMARY . '">' . esc_html( $label ) . '</summary><div class="mt-2 rounded-lg border border-gray-200 dark:border-neutral-700">'
			. $this->render_table( $rows, $visibility, $depth + 1 )
			. '</div></details>';

		if ( $is_object ) {
			unset( $this->seen[ spl_object_id( $value ) ] );
		}

		return $html;
	}

	/**
	 * Whether a value is an array or an object that can be shown as a table.
	 *
	 * Enums are excluded, they are printed as Class::Case.
	 *
	 * @param mixed $value Value to test.
	 *
	 * @return bool
	 */
	private function is_container( $value ): bool {
		return is_array( $value ) || ( is_object( $value ) && ! ( $value instanceof UnitEnum ) );
	}

	/**
	 * Converts an array or object into rows.
	 *
	 * Reflection is used so protected and private properties are included,
	 * which a plain (array) cast would return with mangled names.
	 *
	 * @param array|object $value Container.
	 *
	 * @return array [ array $rows, array $visibility ] where visibility maps property => 'protected'|'private'.
	 */
	private function get_rows( $value ): array {
		if ( is_array( $value ) ) {
			return [ $value, [] ];
		}

		$rows       = [];
		$visibility = [];

		foreach ( ( new ReflectionObject( $value ) )->getProperties() as $property ) {
			if ( $property->isStatic() ) {
				continue;
			}

			// Typed properties that were never assigned can't be read.
			if ( ! $property->isInitialized( $value ) ) {
				continue;
			}

			$name = $property->getName();

			try {
				$rows[ $name ] = $property->getValue( $value );
			} catch ( Throwable $e ) {
				$rows[ $name ] = '[unreadable]';
			}

			if ( $property->isPrivate() ) {
				$visibility[ $name ] = 'private';
			} elseif ( $property->isProtected() ) {
				$visibility[ $name ] = 'protected';
			}
		}

		return [ $rows, $visibility ];
	}

	/**
	 * Cuts oversized strings so one huge value can't bloat the page.
	 *
	 * @param string $value String to prepare for output.
	 *
	 * @return string
	 */
	private function clean_string( string $value ): string {
		if ( strlen( $value ) <= self::MAX_STRING ) {
			return $value;
		}

		// mb_substr() (polyfilled by WordPress) never splits a multibyte character.
		return mb_substr( $value, 0, self::MAX_STRING ) . "\n… " . __( '(truncated)', 'debug-this' );
	}

	/**
	 * Renders the "Columns" dropdown of a records table.
	 *
	 * A native <details> element is the dropdown (works without JS, closes with
	 * JS on outside click / Escape). Each checkbox carries the index of the
	 * column it hides; index 0 is the key column, so data columns start at 1.
	 *
	 * @param array $columns Column names of the records table.
	 *
	 * @return string Escaped HTML.
	 */
	private function render_columns_menu( array $columns ): string {
		$html  = '<div class="flex justify-end border-b border-gray-200 px-4 py-2 dark:border-neutral-700">';
		$html .= '<details data-dt-menu class="relative">';
		$html .= '<summary class="' . self::BUTTON . '">' . esc_html__( 'Columns', 'debug-this' ) . ' <span aria-hidden="true">&#9662;</span></summary>';
		$html .= '<div class="absolute end-0 z-10 mt-1 max-h-64 w-56 overflow-y-auto rounded-xl border border-gray-200 bg-white p-2 shadow-lg dark:border-neutral-700 dark:bg-neutral-800">';

		foreach ( array_values( $columns ) as $position => $column ) {
			$html .= '<label class="flex cursor-pointer items-center gap-x-2 rounded-lg px-2 py-1.5 text-base text-gray-800 hover:bg-gray-100 dark:text-neutral-200 dark:hover:bg-neutral-700">';
			$html .= '<input type="checkbox" checked data-dt-column="' . esc_attr( (string) ( $position + 1 ) ) . '" class="size-4 rounded-sm border-gray-300 text-blue-600 focus:ring-blue-500 dark:border-neutral-600 dark:bg-neutral-900">';
			$html .= '<span class="truncate">' . esc_html( (string) $column ) . '</span>';
			$html .= '</label>';
		}

		$html .= '</div></details></div>';

		return $html;
	}

	/**
	 * Renders the toolbar selectors: one per requested column that has more than one distinct value.
	 *
	 * @param array                $rows           Top level rows (key => row).
	 * @param array<string,string> $select_columns Column label => text of the "show all" option.
	 *
	 * @return string Escaped HTML, empty when there is nothing to choose from.
	 */
	private function render_selects( array $rows, array $select_columns ): string {
		$html = '';

		foreach ( $select_columns as $column => $placeholder ) {
			$values = $this->get_column_values( $rows, (string) $column );

			// With a single value there is nothing to choose from.
			if ( count( $values ) > 1 ) {
				$html .= $this->render_select( (string) $column, $placeholder, $values );
			}
		}

		return $html;
	}

	/**
	 * Collects the distinct text values of a column, sorted.
	 *
	 * @param array  $rows   Top level rows (key => row).
	 * @param string $column Column label.
	 *
	 * @return string[]
	 */
	private function get_column_values( array $rows, string $column ): array {
		$values = [];

		foreach ( $rows as $row ) {
			if ( is_array( $row ) && isset( $row[ $column ] ) && is_string( $row[ $column ] ) && '' !== $row[ $column ] ) {
				$values[ $row[ $column ] ] = true;
			}
		}

		$values = array_map( 'strval', array_keys( $values ) );
		natcasesort( $values );

		return array_values( $values );
	}

	/**
	 * Renders one toolbar selector that hides the rows whose cell in a column differs from the chosen option.
	 *
	 * The behaviour is attached by public/js/debug-this-table.js, which finds the column by its header text.
	 *
	 * @param string   $column      Column label.
	 * @param string   $placeholder Text of the option that shows every row.
	 * @param string[] $values      Options.
	 *
	 * @return string Escaped HTML.
	 */
	private function render_select( string $column, string $placeholder, array $values ): string {
		$html  = '<select data-dt-select="' . esc_attr( $column ) . '" class="' . self::FIELD . '" aria-label="' . esc_attr( $column ) . '">';
		$html .= '<option value="">' . esc_html( $placeholder ) . '</option>';

		foreach ( $values as $value ) {
			$html .= '<option value="' . esc_attr( $value ) . '">' . esc_html( $value ) . '</option>';
		}

		return $html . '</select>';
	}
}
