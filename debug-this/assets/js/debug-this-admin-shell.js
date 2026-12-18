/**
 * Debug This admin shell script.
 *
 * Handles the sidebar toggle between "icon + text" and "icon only". The layout
 * itself is pure CSS: it reads the `data-collapsed` attribute of #debug-this-app
 * (Tailwind `group-data-[collapsed=true]` variants), so this file only flips
 * that attribute and remembers the choice.
 */
( function () {
	'use strict';

	var STORAGE_KEY = 'debugThisSidebarCollapsed';
	var MOBILE_QUERY = '(max-width: 782px)';

	var app = document.getElementById( 'debug-this-app' );
	var toggle = document.querySelector( '[data-debug-this-sidebar-toggle]' );

	// Nothing to do on pages that do not print the shell.
	if ( ! app || ! toggle ) {
		return;
	}

	/**
	 * Reads the saved choice. Storage can be blocked (private window, site data
	 * cleared), so every access is wrapped and the page works without it.
	 *
	 * @return {?boolean} true / false when saved, null when there is no choice yet.
	 */
	function readSaved() {
		try {
			var value = window.localStorage.getItem( STORAGE_KEY );

			return null === value ? null : '1' === value;
		} catch ( error ) {
			return null;
		}
	}

	/**
	 * Saves the choice, ignoring storage errors.
	 *
	 * @param {boolean} collapsed Whether the sidebar is icon-only.
	 */
	function save( collapsed ) {
		try {
			window.localStorage.setItem( STORAGE_KEY, collapsed ? '1' : '0' );
		} catch ( error ) {
			// Per-viewer convenience only, safe to ignore.
		}
	}

	/**
	 * Applies the state to the DOM and keeps the button accessible.
	 *
	 * @param {boolean} collapsed Whether the sidebar is icon-only.
	 */
	function apply( collapsed ) {
		app.setAttribute( 'data-collapsed', collapsed ? 'true' : 'false' );
		toggle.setAttribute( 'aria-expanded', collapsed ? 'false' : 'true' );

		// The labels are translated by PHP and stored on the button.
		var label = toggle.getAttribute( collapsed ? 'data-label-expand' : 'data-label-collapse' );

		if ( label ) {
			toggle.setAttribute( 'aria-label', label );
			toggle.setAttribute( 'title', label );
		}
	}

	// First visit: small screens start icon-only, larger ones with the text.
	var saved = readSaved();
	var initial = null === saved ? window.matchMedia( MOBILE_QUERY ).matches : saved;

	apply( initial );

	toggle.addEventListener( 'click', function () {
		var collapsed = 'true' !== app.getAttribute( 'data-collapsed' );

		apply( collapsed );
		save( collapsed );
	} );
}() );
