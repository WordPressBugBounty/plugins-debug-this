/**
 * Debug This admin script (Tools > Debug This > Backups).
 *
 * Asks for confirmation before a button that carries a data-debug-this-confirm attribute
 * submits its form. The text lives in the attribute (escaped and translated by PHP), so the
 * page needs no inline JavaScript. The server still checks capability and nonce on every request:
 * this is only a guard against accidental clicks.
 */
( function () {
	'use strict';

	// One delegated listener covers every button, including the ones in each table row.
	document.addEventListener( 'click', function ( event ) {
		var target = event.target;

		// A click can land on a child node of the button, so look for the closest marked element.
		var button = target && target.closest ? target.closest( '[data-debug-this-confirm]' ) : null;

		if ( ! button ) {
			return;
		}

		// Cancel the submit when the user declines.
		if ( ! window.confirm( button.getAttribute( 'data-debug-this-confirm' ) ) ) {
			event.preventDefault();
		}
	} );
}() );
