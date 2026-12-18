/**
 * Debug This - debug page behaviour (window iframe and full page).
 *
 * - Sidebar: collapse (remembered), off-canvas drawer on small screens, mode filter.
 * - Theme: light / dark toggle (full page). The initial theme is applied by an
 *   inline script in <head> (see Debug_This_Layout::get_theme_script()), this
 *   file only handles the click.
 *
 * Hooks are data-* attributes. All storage access is wrapped in try / catch
 * because localStorage can be blocked.
 */
( function () {
	'use strict';

	var config = window.debugThisEmbed || {};
	var app = document.getElementById( 'debug-this-app' );
	var sidebar = document.querySelector( '[data-dt-sidebar]' );
	var backdrop = document.querySelector( '[data-dt-backdrop]' );

	/**
	 * Saves a value in localStorage (ignored when storage is blocked).
	 *
	 * @param {string} key   Storage key.
	 * @param {string} value Value to save.
	 */
	function store( key, value ) {
		try {
			window.localStorage.setItem( key, value );
		} catch ( e ) {
			// Storage blocked: the choice simply isn't remembered.
		}
	}

	/**
	 * Opens or closes the off-canvas sidebar (small screens).
	 *
	 * @param {boolean} open Whether the drawer is open.
	 */
	function setDrawer( open ) {
		if ( ! sidebar ) {
			return;
		}

		sidebar.setAttribute( 'data-open', open ? 'true' : 'false' );

		if ( backdrop ) {
			backdrop.setAttribute( 'data-open', open ? 'true' : 'false' );
		}
	}

	/**
	 * Collapses or expands the sidebar (desktop) and remembers the choice.
	 */
	function toggleCollapsed() {
		var collapsed = 'true' !== app.getAttribute( 'data-collapsed' );

		app.setAttribute( 'data-collapsed', collapsed ? 'true' : 'false' );
		store( config.sidebarKey || 'debugThisSidebar', collapsed ? '1' : '0' );
	}

	/**
	 * Switches between the light and the dark theme and remembers the choice.
	 */
	function toggleTheme() {
		var root = document.documentElement;
		var next = 'dark' === root.getAttribute( 'data-theme' ) ? 'light' : 'dark';

		root.setAttribute( 'data-theme', next );
		root.style.colorScheme = next;
		store( config.themeKey || 'debugThisTheme', next );
	}

	/**
	 * Hides the modes that don't match the typed text (and empty groups).
	 *
	 * @param {string} term Search text.
	 */
	function filterModes( term ) {
		var needle = term.trim().toLowerCase();
		var anyVisible = false;
		var empty = document.querySelector( '[data-dt-empty]' );

		Array.prototype.forEach.call( document.querySelectorAll( '[data-dt-group]' ), function ( group ) {
			var visible = false;

			Array.prototype.forEach.call( group.querySelectorAll( '[data-dt-mode]' ), function ( item ) {
				var match = '' === needle || -1 !== ( item.getAttribute( 'data-search' ) || '' ).indexOf( needle );

				item.hidden = ! match;
				visible = visible || match;
			} );

			group.hidden = ! visible;
			anyVisible = anyVisible || visible;
		} );

		if ( empty ) {
			empty.hidden = anyVisible;
		}
	}

	document.addEventListener( 'click', function ( event ) {
		var target = event.target && event.target.closest ? event.target : null;

		if ( ! target || ! app ) {
			return;
		}

		if ( target.closest( '[data-dt-sidebar-toggle]' ) ) {
			toggleCollapsed();
		} else if ( target.closest( '[data-dt-sidebar-open]' ) ) {
			setDrawer( true );
		} else if ( target.closest( '[data-dt-backdrop]' ) ) {
			setDrawer( false );
		} else if ( target.closest( '[data-dt-theme-toggle]' ) ) {
			toggleTheme();
		}
	} );

	document.addEventListener( 'input', function ( event ) {
		if ( event.target && event.target.hasAttribute && event.target.hasAttribute( 'data-dt-mode-filter' ) ) {
			filterModes( event.target.value );
		}
	} );

	// Escape closes the drawer.
	document.addEventListener( 'keydown', function ( event ) {
		if ( 'Escape' === event.key ) {
			setDrawer( false );
		}
	} );

	// Bring the active mode into view in a long list.
	( function () {
		var active = document.querySelector( '[data-dt-sidebar] [aria-current="page"]' );

		if ( active && active.scrollIntoView ) {
			active.scrollIntoView( { block: 'nearest' } );
		}
	}() );
}() );
