/**
 * Debug This: Incidents tab.
 *
 * Adds the bulk-selection behaviour to the incidents table:
 * - the "Select All" buttons (top and bottom) tick or untick every row;
 * - "Delete selected" is disabled while nothing is ticked;
 * - a counter shows how many rows are ticked;
 * - every delete button asks for a confirmation first.
 *
 * Without this script the form still works: rows can be ticked and deleted, only without the helpers.
 */
( function () {
	'use strict';

	var form = document.querySelector( '[data-debug-this-incidents-form]' );

	// Nothing to do on a page without the table (for example when there are no incidents).
	if ( ! form ) {
		return;
	}

	var boxes = form.querySelectorAll( 'input[name="incidents[]"]' );
	var toggles = form.querySelectorAll( '[data-debug-this-select-all]' );
	var bulkButtons = form.querySelectorAll( '[data-debug-this-bulk-delete]' );
	var counters = form.querySelectorAll( '[data-debug-this-selected-count]' );

	/**
	 * Counts the ticked rows.
	 *
	 * @return {number} Number of ticked checkboxes.
	 */
	function countChecked() {
		var total = 0;

		boxes.forEach( function ( box ) {
			if ( box.checked ) {
				total++;
			}
		} );

		return total;
	}

	/**
	 * Brings both toolbars in line with the current selection.
	 */
	function sync() {
		var checked = countChecked();
		var allChecked = boxes.length > 0 && checked === boxes.length;

		// The label says what the next click does.
		toggles.forEach( function ( button ) {
			button.textContent = allChecked ? button.getAttribute( 'data-label-clear' ) : button.getAttribute( 'data-label-select' );
		} );

		// A bulk delete of nothing is pointless, so the button waits for a selection.
		bulkButtons.forEach( function ( button ) {
			button.disabled = 0 === checked;
		} );

		// The counter text comes translated from PHP, with %d as the placeholder.
		counters.forEach( function ( counter ) {
			var template = counter.getAttribute( 'data-template' ) || '%d';

			counter.textContent = checked > 0 ? template.replace( '%d', checked ) : '';
		} );
	}

	// "Select All" ticks everything, or clears everything when all rows are already ticked.
	// One delegated listener on the form covers both "Select All" buttons.
	form.addEventListener( 'click', function ( event ) {
		if ( ! event.target.closest( '[data-debug-this-select-all]' ) ) {
			return;
		}

		var tick = countChecked() !== boxes.length;

		boxes.forEach( function ( box ) {
			box.checked = tick;
		} );

		sync();
	} );

	// One listener on the form covers every row checkbox.
	form.addEventListener( 'change', function ( event ) {
		if ( event.target && 'incidents[]' === event.target.name ) {
			sync();
		}
	} );

	// Deleting is permanent, so the button that submitted the form says what to confirm.
	form.addEventListener( 'submit', function ( event ) {
		var submitter = event.submitter;
		var message = submitter ? submitter.getAttribute( 'data-confirm' ) : '';

		if ( message && ! window.confirm( message ) ) {
			event.preventDefault();
		}
	} );

	sync();
}() );
