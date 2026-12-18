/**
 * Debug This - in-page debug window.
 *
 * Intercepts the admin bar "Debug This" links and shows the selected mode in
 * a resizable window docked at the bottom of the current page, instead of
 * navigating to a new page. The mode output is rendered inside an iframe so
 * theme CSS/JS can't interfere with it.
 *
 * All text is inserted with textContent (never innerHTML) to avoid XSS.
 */
( function () {
	'use strict';

	var config = window.debugThisModal;

	// Bail out when the data is missing or the browser is too old.
	if ( ! config || ! window.URL || ! window.PointerEvent ) {
		return;
	}

	var STORAGE_KEY = 'debugThisModalHeight';
	var MIN_HEIGHT = 200;
	// Space kept free at the top so the admin bar and some page stays visible.
	var TOP_GAP = 80;
	var KEY_STEP = 20;

	var root = null;
	var frame = null;
	var resizer = null;
	var modeNameEl = null;
	var themeBtn = null;
	var fullLink = null;
	var height = 0;
	var currentMode = '';
	var isOpen = false;
	var dragging = false;
	var dragStartY = 0;
	var dragStartHeight = 0;
	var lastFocus = null;
	var themeKey = config.themeKey || 'debugThisTheme';

	/**
	 * Creates an element with an optional class and text.
	 *
	 * @param {string} tag       Tag name.
	 * @param {string} className CSS class(es).
	 * @param {string} text      Text content.
	 * @return {HTMLElement}
	 */
	function el( tag, className, text ) {
		var node = document.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( text ) {
			node.textContent = text;
		}
		return node;
	}

	/**
	 * Largest height the window may have in the current viewport.
	 *
	 * @return {number}
	 */
	function getMaxHeight() {
		return Math.max( MIN_HEIGHT, window.innerHeight - TOP_GAP );
	}

	/**
	 * Reads the saved window height (localStorage may be unavailable).
	 *
	 * @return {number}
	 */
	function readStoredHeight() {
		var stored = 0;
		try {
			stored = parseInt( window.localStorage.getItem( STORAGE_KEY ), 10 );
		} catch ( e ) {
			stored = 0;
		}
		return stored > 0 ? stored : Math.round( window.innerHeight * 0.5 );
	}

	/**
	 * Saves the window height for the next page load.
	 */
	function storeHeight() {
		try {
			window.localStorage.setItem( STORAGE_KEY, String( height ) );
		} catch ( e ) {
			// Storage blocked: the height simply isn't remembered.
		}
	}

	/**
	 * Applies a (clamped) height to the window and updates ARIA values.
	 *
	 * The CSS variable lets the page reserve the same space at its bottom,
	 * so the window never covers the end of the content.
	 *
	 * @param {number} value Wanted height in px.
	 */
	function setHeight( value ) {
		height = Math.min( Math.max( Math.round( value ), MIN_HEIGHT ), getMaxHeight() );
		root.style.height = height + 'px';
		document.documentElement.style.setProperty( '--dtm-height', height + 'px' );
		resizer.setAttribute( 'aria-valuenow', String( height ) );
		resizer.setAttribute( 'aria-valuemax', String( getMaxHeight() ) );
	}

	/**
	 * Returns a URL of the current page with the Debug This params replaced.
	 *
	 * @param {string} mode Debug mode id.
	 * @return {string}
	 */
	function buildUrl( mode ) {
		var url = new URL( window.location.href );
		var drop = [];

		// Remove any previous debug-this* params, keep everything else (lang, page_id...).
		url.searchParams.forEach( function ( value, key ) {
			if ( 0 === key.indexOf( config.queryVar ) ) {
				drop.push( key );
			}
		} );
		drop.forEach( function ( key ) {
			url.searchParams.delete( key );
		} );

		url.searchParams.set( config.queryVar, mode );
		url.hash = '';
		return url.toString();
	}

	/**
	 * Adds the embed flag to a URL, so the page renders without the admin bar.
	 *
	 * @param {string} href Absolute URL.
	 * @return {string}
	 */
	function withEmbed( href ) {
		var url = new URL( href, window.location.href );
		url.searchParams.set( config.embedVar, '1' );
		return url.toString();
	}

	/**
	 * Extracts the debug mode from a same-origin URL.
	 *
	 * @param {string} href URL to inspect.
	 * @return {string|null} Mode id, or null when the URL isn't a debug link.
	 */
	function getModeFromUrl( href ) {
		var url;
		var mode;

		try {
			url = new URL( href, window.location.href );
		} catch ( e ) {
			return null;
		}

		if ( url.origin !== window.location.origin ) {
			return null;
		}

		mode = url.searchParams.get( config.queryVar );
		if ( null === mode ) {
			return null;
		}

		return '' === mode ? config.default : mode;
	}

	/**
	 * Whether a click carries a modifier (user wants a new tab/window).
	 *
	 * @param {MouseEvent} event Click event.
	 * @return {boolean}
	 */
	function isModifiedClick( event ) {
		return event.defaultPrevented || 0 !== event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey;
	}

	/**
	 * Remembers the open mode and points the "open as full page" link at it.
	 *
	 * The mode list itself lives inside the iframe (rendered by PHP), so the
	 * window only needs the id.
	 *
	 * @param {string} mode Mode id.
	 */
	function setActive( mode ) {
		currentMode = mode;
		fullLink.href = buildUrl( mode );
	}

	/**
	 * Reads the saved theme choice (localStorage may be unavailable).
	 *
	 * @return {string|null} "light", "dark" or null when nothing is saved.
	 */
	function readStoredTheme() {
		var value = null;
		try {
			value = window.localStorage.getItem( themeKey );
		} catch ( e ) {
			value = null;
		}
		return 'light' === value || 'dark' === value ? value : null;
	}

	/**
	 * Gets the theme in use: the saved choice, else the OS preference.
	 *
	 * @return {string} "light" or "dark".
	 */
	function getTheme() {
		var stored = readStoredTheme();
		if ( stored ) {
			return stored;
		}
		return window.matchMedia && window.matchMedia( '(prefers-color-scheme: dark)' ).matches ? 'dark' : 'light';
	}

	/**
	 * Applies a theme to the window (and to the page inside the iframe).
	 *
	 * @param {string} theme "light" or "dark".
	 */
	function applyTheme( theme ) {
		var doc;

		root.setAttribute( 'data-theme', theme );

		try {
			doc = frame.contentDocument;
			if ( doc && doc.documentElement ) {
				doc.documentElement.setAttribute( 'data-theme', theme );
				doc.documentElement.style.colorScheme = theme;
			}
		} catch ( e ) {
			// The iframe isn't a same-origin document (yet): it applies the saved theme itself.
		}
	}

	/**
	 * Switches between the light and the dark theme and remembers the choice.
	 */
	function toggleTheme() {
		var next = 'dark' === getTheme() ? 'light' : 'dark';

		try {
			window.localStorage.setItem( themeKey, next );
		} catch ( e ) {
			// Storage blocked: the choice only lasts until the window is reloaded.
		}

		applyTheme( next );
	}

	/**
	 * Loads a URL in the iframe and marks the window as loading.
	 *
	 * @param {string} url Embed URL.
	 */
	function loadFrame( url ) {
		root.classList.add( 'is-loading' );
		frame.src = url;
	}

	/**
	 * Handles clicks on links inside the iframe.
	 *
	 * Sidebar links already carry the embed flag and navigate by themselves.
	 * Other links to a debug mode (printed by an extension) get the flag added,
	 * so they stay inside the window instead of loading the full page layout.
	 *
	 * @param {MouseEvent} event Click event.
	 */
	function onFrameClick( event ) {
		var link = event.target && event.target.closest ? event.target.closest( 'a[href]' ) : null;
		var mode;

		if ( ! link || isModifiedClick( event ) ) {
			return;
		}

		// In-page anchors (#section) are handled by the template itself.
		if ( '#' === link.getAttribute( 'href' ).charAt( 0 ) ) {
			return;
		}

		mode = getModeFromUrl( link.href );
		if ( null === mode ) {
			return;
		}

		// Already an embed link (the sidebar): the browser handles it.
		if ( '1' === new URL( link.href, window.location.href ).searchParams.get( config.embedVar ) ) {
			return;
		}

		event.preventDefault();
		setActive( mode );
		loadFrame( withEmbed( link.href ) );
	}

	/**
	 * Runs when the iframe finished loading.
	 */
	function onFrameLoad() {
		var doc;
		var mode;
		var nameNode;

		root.classList.remove( 'is-loading' );

		try {
			doc = frame.contentDocument;
			if ( ! doc || ! frame.contentWindow ) {
				return;
			}

			// A new document is created on every load, so listeners are re-attached.
			doc.addEventListener( 'click', onFrameClick );
			doc.addEventListener( 'keydown', onKeydown );

			// Same theme as the window (the toggle may have been used since the page was requested).
			applyTheme( getTheme() );

			// The sidebar inside the iframe navigates by itself: follow it.
			mode = getModeFromUrl( frame.contentWindow.location.href );
			if ( mode && mode !== currentMode ) {
				setActive( mode );
			}

			// Mode name in the header, taken from the page (textContent only).
			nameNode = doc.querySelector( '[data-dt-mode-name]' );
			modeNameEl.textContent = nameNode ? nameNode.textContent : '';
		} catch ( e ) {
			// Cross-origin document (e.g. redirect): nothing to hook into.
		}
	}

	/**
	 * Closes the window on Escape.
	 *
	 * @param {KeyboardEvent} event Key event.
	 */
	function onKeydown( event ) {
		// defaultPrevented: Escape was already used (e.g. to close a dropdown inside the iframe).
		if ( isOpen && 'Escape' === event.key && ! event.defaultPrevented ) {
			closeWindow();
		}
	}

	/**
	 * Wires drag (pointer) and keyboard resizing on the top handle.
	 */
	function initResize() {
		resizer.addEventListener( 'pointerdown', function ( event ) {
			if ( 0 !== event.button ) {
				return;
			}
			dragging = true;
			dragStartY = event.clientY;
			dragStartHeight = height;
			// Capture keeps pointermove events coming even over the iframe.
			resizer.setPointerCapture( event.pointerId );
			root.classList.add( 'is-dragging' );
			event.preventDefault();
		} );

		resizer.addEventListener( 'pointermove', function ( event ) {
			if ( dragging ) {
				// Window is docked at the bottom: dragging up (smaller clientY) grows it.
				setHeight( dragStartHeight + ( dragStartY - event.clientY ) );
			}
		} );

		function endDrag( event ) {
			if ( ! dragging ) {
				return;
			}
			dragging = false;
			try {
				resizer.releasePointerCapture( event.pointerId );
			} catch ( e ) {
				// Capture was already released.
			}
			root.classList.remove( 'is-dragging' );
			storeHeight();
		}

		resizer.addEventListener( 'pointerup', endDrag );
		resizer.addEventListener( 'pointercancel', endDrag );

		// Keyboard support for the separator role: arrows, Home (max), End (min).
		resizer.addEventListener( 'keydown', function ( event ) {
			var step = event.shiftKey ? KEY_STEP * 5 : KEY_STEP;
			var handled = true;

			if ( 'ArrowUp' === event.key ) {
				setHeight( height + step );
			} else if ( 'ArrowDown' === event.key ) {
				setHeight( height - step );
			} else if ( 'Home' === event.key ) {
				setHeight( getMaxHeight() );
			} else if ( 'End' === event.key ) {
				setHeight( MIN_HEIGHT );
			} else {
				handled = false;
			}

			if ( handled ) {
				event.preventDefault();
				storeHeight();
			}
		} );

		// Keep the window inside the viewport when the browser window shrinks.
		window.addEventListener( 'resize', function () {
			if ( isOpen ) {
				setHeight( height );
			}
		} );
	}

	/**
	 * Builds the window DOM once, on first use.
	 */
	function build() {
		var header = el( 'div', 'dtm-header' );
		var title = el( 'div', 'dtm-title' );
		var actions = el( 'div', 'dtm-actions' );
		var closeBtn = el( 'button', 'dtm-btn dtm-close', '×' );
		var body = el( 'div', 'dtm-body' );
		var main = el( 'div', 'dtm-main' );

		root = el( 'div' );
		root.id = 'debug-this-modal';
		root.setAttribute( 'role', 'dialog' );
		root.setAttribute( 'aria-label', config.i18n.title );
		root.tabIndex = -1;

		resizer = el( 'div', 'dtm-resizer' );
		resizer.setAttribute( 'role', 'separator' );
		resizer.setAttribute( 'aria-orientation', 'horizontal' );
		resizer.setAttribute( 'aria-label', config.i18n.resize );
		resizer.setAttribute( 'aria-valuemin', String( MIN_HEIGHT ) );
		resizer.title = config.i18n.resize;
		resizer.tabIndex = 0;

		modeNameEl = el( 'span', 'dtm-mode' );
		title.appendChild( el( 'strong', '', config.i18n.title ) );
		title.appendChild( modeNameEl );

		themeBtn = el( 'button', 'dtm-btn dtm-theme' );
		themeBtn.type = 'button';
		themeBtn.setAttribute( 'aria-label', config.i18n.toggleTheme );
		themeBtn.title = config.i18n.toggleTheme;
		themeBtn.addEventListener( 'click', toggleTheme );

		fullLink = el( 'a', 'dtm-btn', config.i18n.openFull );
		fullLink.target = '_blank';
		fullLink.rel = 'noopener';

		closeBtn.type = 'button';
		closeBtn.setAttribute( 'aria-label', config.i18n.close );
		closeBtn.addEventListener( 'click', closeWindow );

		actions.appendChild( themeBtn );
		actions.appendChild( fullLink );
		actions.appendChild( closeBtn );
		header.appendChild( title );
		header.appendChild( actions );

		frame = el( 'iframe', 'dtm-frame' );
		frame.title = config.i18n.frameTitle;
		frame.addEventListener( 'load', onFrameLoad );

		main.appendChild( el( 'div', 'dtm-progress' ) );
		main.appendChild( frame );

		body.appendChild( main );

		root.appendChild( resizer );
		root.appendChild( header );
		root.appendChild( body );
		document.body.appendChild( root );

		initResize();
		setHeight( readStoredHeight() );

		// Window colours: saved choice, else the OS preference (followed live until a choice is saved).
		root.setAttribute( 'data-theme', getTheme() );
		if ( window.matchMedia ) {
			window.matchMedia( '(prefers-color-scheme: dark)' ).addEventListener( 'change', function () {
				if ( ! readStoredTheme() ) {
					applyTheme( getTheme() );
				}
			} );
		}
	}

	/**
	 * Opens the window (building it if needed) and shows a mode.
	 *
	 * @param {string} mode Debug mode id.
	 */
	function openMode( mode ) {
		if ( ! root ) {
			build();
		}

		if ( ! isOpen ) {
			lastFocus = document.activeElement;
			isOpen = true;
			root.classList.add( 'is-open' );
			document.documentElement.classList.add( 'dtm-open' );
			// Sync the CSS variable in case the viewport changed while closed.
			setHeight( height );
		}

		setActive( mode );
		loadFrame( withEmbed( buildUrl( mode ) ) );
	}

	/**
	 * Closes the window and frees the iframe content.
	 */
	function closeWindow() {
		if ( ! isOpen ) {
			return;
		}

		isOpen = false;
		root.classList.remove( 'is-open', 'is-loading' );
		document.documentElement.classList.remove( 'dtm-open' );
		frame.src = 'about:blank';

		if ( lastFocus && lastFocus.focus ) {
			lastFocus.focus();
		}
	}

	// Admin bar links: open the window instead of navigating (delegated, as the bar renders late).
	document.addEventListener( 'click', function ( event ) {
		var link = event.target && event.target.closest ? event.target.closest( '#wpadminbar a[href]' ) : null;
		var mode;

		if ( ! link || isModifiedClick( event ) ) {
			return;
		}

		mode = getModeFromUrl( link.href );
		if ( null === mode ) {
			return;
		}

		event.preventDefault();
		openMode( mode );
	} );

	document.addEventListener( 'keydown', onKeydown );
}() );
