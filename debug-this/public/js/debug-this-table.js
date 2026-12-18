/**
 * Debug This - table behaviour.
 *
 * Adds column sorting, a row filter (text box and selectors), a "Columns" show / hide dropdown and
 * expand / collapse all to the tables printed by Debug_This_Renderer. Uses
 * event delegation, so it works for the nested tables inside collapsed rows too.
 *
 * Hooks are data-* attributes (data-dt-wrap, data-dt-table, data-dt-sort ...),
 * never the Tailwind classes, so restyling the markup can't break the behaviour.
 */
( function () {
	'use strict';

	// Numeric-aware comparison: "item 2" sorts before "item 10".
	var collator = window.Intl && window.Intl.Collator ? new window.Intl.Collator( undefined, { numeric: true, sensitivity: 'base' } ) : null;
	var filterTimer = null;

	/**
	 * Compares two strings (numeric aware when the browser supports it).
	 *
	 * @param {string} a First text.
	 * @param {string} b Second text.
	 * @return {number}
	 */
	function compare( a, b ) {
		if ( collator ) {
			return collator.compare( a, b );
		}
		if ( a < b ) {
			return -1;
		}
		return a > b ? 1 : 0;
	}

	/**
	 * Gets the text a cell is sorted by.
	 *
	 * For collapsed cells (nested values, long strings) the summary line is
	 * used, so "12 items" is compared instead of the whole hidden table.
	 *
	 * @param {HTMLTableRowElement} row   Table row.
	 * @param {number}              index Column index.
	 * @return {string}
	 */
	function getCellText( row, index ) {
		var cell = row.cells[ index ];
		var first;

		if ( ! cell ) {
			return '';
		}

		first = cell.firstElementChild;
		if ( first && 'DETAILS' === first.tagName && first.firstElementChild ) {
			return first.firstElementChild.textContent.trim();
		}

		return cell.textContent.trim();
	}

	/**
	 * Sorts the body rows of a table by a column.
	 *
	 * @param {HTMLTableElement} table     Table to sort.
	 * @param {number}           index     Column index.
	 * @param {string}           direction "ascending" or "descending".
	 */
	function sortTable( table, index, direction ) {
		var body = table.tBodies[ 0 ];
		var rows;
		var more;
		var factor = 'descending' === direction ? -1 : 1;

		if ( ! body ) {
			return;
		}

		// body.rows only holds this table's rows, nested tables have their own tbody.
		rows = Array.prototype.slice.call( body.rows );
		more = rows.filter( function ( row ) {
			return row.hasAttribute( 'data-dt-more' );
		} );

		rows = rows.filter( function ( row ) {
			return ! row.hasAttribute( 'data-dt-more' );
		} ).map( function ( row, position ) {
			return { row: row, position: position, text: getCellText( row, index ) };
		} );

		rows.sort( function ( x, y ) {
			var result = compare( x.text, y.text );
			// Equal values keep their original order (stable sort).
			return ( 0 === result ? x.position - y.position : result ) * factor;
		} );

		rows.forEach( function ( item ) {
			body.appendChild( item.row );
		} );

		// The "n more rows not shown" note always stays last.
		more.forEach( function ( row ) {
			body.appendChild( row );
		} );
	}

	/**
	 * Finds a column by the text of its header.
	 *
	 * @param {HTMLTableElement} table Root table.
	 * @param {string}           label Header text.
	 * @return {number} Column index, -1 when there is no such column.
	 */
	function getColumnIndex( table, label ) {
		var headers = table.tHead ? table.tHead.rows[ 0 ].cells : [];

		return Array.prototype.findIndex.call( headers, function ( th ) {
			return th.textContent.trim() === label;
		} );
	}

	/**
	 * Hides the top level rows that don't match the typed text and the chosen selector options.
	 *
	 * @param {Element} control The filter box or selector that changed.
	 */
	function applyFilters( control ) {
		var wrap = control.closest( '[data-dt-wrap]' );
		var table = wrap ? wrap.querySelector( 'table[data-dt-table="root"]' ) : null;
		var input = wrap ? wrap.querySelector( '[data-dt-filter]' ) : null;
		var count = wrap ? wrap.querySelector( '[data-dt-count]' ) : null;
		var needle = input ? input.value.trim().toLowerCase() : '';
		var selects = [];
		var shown = 0;
		var total = 0;

		if ( ! table || ! table.tBodies[ 0 ] ) {
			return;
		}

		// Only the selectors with an option chosen take part.
		Array.prototype.forEach.call( wrap.querySelectorAll( 'select[data-dt-select]' ), function ( select ) {
			if ( '' !== select.value ) {
				selects.push( { column: getColumnIndex( table, select.getAttribute( 'data-dt-select' ) ), value: select.value } );
			}
		} );

		Array.prototype.forEach.call( table.tBodies[ 0 ].rows, function ( row ) {
			var match;

			if ( row.hasAttribute( 'data-dt-more' ) ) {
				return;
			}

			// Lowercased text is cached on the row so typing stays fast on big tables.
			if ( undefined === row.dtText ) {
				row.dtText = row.textContent.toLowerCase();
			}

			match = '' === needle || -1 !== row.dtText.indexOf( needle );
			match = match && selects.every( function ( select ) {
				return getCellText( row, select.column ) === select.value;
			} );

			row.hidden = ! match;
			total++;
			if ( match ) {
				shown++;
			}
		} );

		if ( count ) {
			count.textContent = '' === needle && 0 === selects.length ? count.getAttribute( 'data-label' ) : shown + ' / ' + total;
		}
	}

	/**
	 * Shows or hides one column of a table.
	 *
	 * Only the table's own rows are touched (table.rows never includes the rows
	 * of tables nested inside a cell).
	 *
	 * @param {HTMLTableElement} table Table that owns the column.
	 * @param {number}           index Column index (0 is the key column).
	 * @param {boolean}          show  Whether the column is visible.
	 */
	function toggleColumn( table, index, show ) {
		Array.prototype.forEach.call( table.rows, function ( row ) {
			var cell = row.cells[ index ];

			// The "n more rows not shown" note spans all columns, it has no cell at this index.
			if ( cell && ! row.hasAttribute( 'data-dt-more' ) ) {
				cell.hidden = ! show;
			}
		} );
	}

	/**
	 * Closes every open "Columns" dropdown, except the one given.
	 *
	 * @param {Element|null} except Dropdown to keep open.
	 * @return {boolean} Whether a dropdown was closed.
	 */
	function closeMenus( except ) {
		var closed = false;

		Array.prototype.forEach.call( document.querySelectorAll( 'details[data-dt-menu][open]' ), function ( menu ) {
			if ( menu !== except ) {
				menu.open = false;
				closed = true;
			}
		} );

		return closed;
	}

	// Sorting, expand / collapse and dropdown closing (clicks).
	document.addEventListener( 'click', function ( event ) {
		var target = event.target && event.target.closest ? event.target : null;
		var sortButton = target ? target.closest( '[data-dt-sort]' ) : null;
		var actionButton = target ? target.closest( '[data-dt-action]' ) : null;
		var th;
		var table;
		var next;
		var wrap;
		var open;

		// A click outside a dropdown closes it.
		closeMenus( target ? target.closest( 'details[data-dt-menu]' ) : null );

		if ( sortButton ) {
			th = sortButton.closest( 'th' );
			table = th.closest( 'table' );
			next = 'ascending' === th.getAttribute( 'aria-sort' ) ? 'descending' : 'ascending';

			// Only one column is sorted at a time.
			Array.prototype.forEach.call( th.parentNode.cells, function ( cell ) {
				cell.setAttribute( 'aria-sort', 'none' );
			} );
			th.setAttribute( 'aria-sort', next );
			sortTable( table, th.cellIndex, next );
			return;
		}

		if ( actionButton ) {
			wrap = actionButton.closest( '[data-dt-wrap]' );
			open = 'expand' === actionButton.getAttribute( 'data-dt-action' );
			if ( wrap ) {
				Array.prototype.forEach.call( wrap.querySelectorAll( 'details[data-dt-details]' ), function ( details ) {
					details.open = open;
				} );
			}
		}
	} );

	// Columns dropdown: a checkbox shows / hides the column it points to.
	document.addEventListener( 'change', function ( event ) {
		var input = event.target;
		var menu;
		var table;

		if ( ! input || ! input.hasAttribute || ! input.hasAttribute( 'data-dt-column' ) ) {
			return;
		}

		// The menu sits right above the table it controls, inside the same container.
		menu = input.closest( 'details[data-dt-menu]' );
		table = menu && menu.parentNode && menu.parentNode.nextElementSibling ? menu.parentNode.nextElementSibling.querySelector( 'table' ) : null;

		if ( table ) {
			toggleColumn( table, parseInt( input.getAttribute( 'data-dt-column' ), 10 ), input.checked );
		}
	} );

	// Escape closes an open dropdown.
	document.addEventListener( 'keydown', function ( event ) {
		// Handled Escape is marked, so the window around the iframe doesn't close as well.
		if ( 'Escape' === event.key && closeMenus( null ) ) {
			event.preventDefault();
		}
	} );

	// Row filter (debounced while typing).
	document.addEventListener( 'input', function ( event ) {
		var input = event.target;

		if ( ! input || ! input.hasAttribute || ! input.hasAttribute( 'data-dt-filter' ) ) {
			return;
		}

		window.clearTimeout( filterTimer );
		filterTimer = window.setTimeout( function () {
			applyFilters( input );
		}, 150 );
	} );

	// Selector filter (e.g. by source): applied at once, there is nothing to debounce.
	document.addEventListener( 'change', function ( event ) {
		var select = event.target;

		if ( select && select.hasAttribute && select.hasAttribute( 'data-dt-select' ) ) {
			applyFilters( select );
		}
	} );
}() );
