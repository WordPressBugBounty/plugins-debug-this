<?php
/**
 * Page layout of the debug output (sidebar, content header, small scripts).
 *
 * The same markup is used inside the in-page window iframe and on the full
 * page view. Styling is done with Tailwind utilities, compiled from
 * public/src/embed.css (the class names below are scanned by that build).
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Builds the sidebar (grouped list of modes) and the content header.
 *
 * Every value that comes from a request or from an extension label is escaped
 * here; the only unescaped strings are the static SVG icons and scripts that
 * are defined in this file.
 */
final class Debug_This_Layout {

	/**
	 * Key used in localStorage for the chosen theme ("light" or "dark").
	 */
	public const THEME_KEY = 'debugThisTheme';

	/**
	 * Key used in localStorage for the collapsed sidebar ("1" or "0").
	 */
	public const SIDEBAR_KEY = 'debugThisSidebar';

	/**
	 * Main plugin instance, used to read the registered extensions.
	 *
	 * @var Debug_This|null
	 */
	private static ?Debug_This $plugin = null;

	/**
	 * Stores the plugin instance (called once by Debug_This_Public).
	 *
	 * @param Debug_This $plugin Main plugin instance.
	 *
	 * @return void
	 */
	public static function set_plugin( Debug_This $plugin ): void {
		self::$plugin = $plugin;
	}

	/**
	 * Renders the sidebar, the mobile backdrop and the mobile top bar.
	 *
	 * @return string Escaped HTML.
	 */
	public static function render_sidebar(): string {
		$is_embed = Debug_This_Public::is_embed();
		$groups   = self::get_groups();

		// Sidebar: fixed on desktop (w-64, or w-16 when collapsed), off-canvas drawer below "md".
		$html  = '<div data-dt-backdrop class="fixed inset-0 z-30 hidden bg-gray-900/50 data-[open=true]:block md:hidden" aria-hidden="true"></div>';
		$html .= '<aside id="dt-sidebar" data-dt-sidebar data-open="false" aria-label="' . esc_attr__( 'Debug modes', 'debug-this' ) . '" class="fixed inset-y-0 start-0 z-40 flex w-[max(15vw,300px)] max-w-full -translate-x-full flex-col border-e border-gray-200 bg-white transition-all duration-200 data-[open=true]:translate-x-0 md:translate-x-0 md:group-data-[collapsed=true]/app:w-16 dark:border-neutral-700 dark:bg-neutral-800">';

		// Brand row.
		$html .= '<div class="flex h-14 shrink-0 items-center gap-x-2.5 border-b border-gray-200 px-4 dark:border-neutral-700">';
		$html .= '<span class="inline-flex size-8 shrink-0 items-center justify-center rounded-lg bg-blue-600 text-white">' . self::get_icon( 'bug' ) . '</span>';
		$html .= '<span class="truncate text-lg font-semibold text-gray-800 md:group-data-[collapsed=true]/app:hidden dark:text-neutral-100">' . esc_html__( 'Debug This', 'debug-this' ) . '</span>';
		$html .= '</div>';

		// Mode filter (hidden while the sidebar is collapsed).
		$html .= '<div class="shrink-0 border-b border-gray-200 p-3 md:group-data-[collapsed=true]/app:hidden dark:border-neutral-700">';
		$html .= '<input type="search" data-dt-mode-filter placeholder="' . esc_attr__( 'Filter modes…', 'debug-this' ) . '" aria-label="' . esc_attr__( 'Filter modes', 'debug-this' ) . '" class="block w-full rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-lg text-gray-800 placeholder:text-gray-400 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 focus:outline-hidden dark:border-neutral-700 dark:bg-neutral-900 dark:text-neutral-200 dark:placeholder:text-neutral-500">';
		$html .= '</div>';

		// Grouped list of modes.
		$html .= '<nav class="flex-1 overflow-y-auto p-3" aria-label="' . esc_attr__( 'Debug modes', 'debug-this' ) . '">';

		foreach ( $groups as $group ) {
			$html .= '<div data-dt-group class="mb-2">';
			$html .= '<h2 class="px-2.5 pt-3 pb-1 text-base font-semibold tracking-wide text-gray-400 uppercase md:group-data-[collapsed=true]/app:hidden dark:text-neutral-500">' . esc_html( $group['label'] ) . '</h2>';
			$html .= '<hr class="my-2 hidden border-gray-200 md:group-data-[collapsed=true]/app:block dark:border-neutral-700">';
			$html .= '<ul class="space-y-0.5">';

			foreach ( $group['modes'] as $mode ) {
				$html .= self::render_mode_item( $mode );
			}

			$html .= '</ul></div>';
		}

		// Shown by the JS filter when nothing matches.
		$html .= '<p data-dt-empty hidden class="px-2.5 py-2 text-lg text-gray-500 dark:text-neutral-400">' . esc_html__( 'No modes found.', 'debug-this' ) . '</p>';
		$html .= '</nav>';

		// Footer: theme toggle (full page only, the window header has its own) and collapse button.
		$html .= '<div class="flex shrink-0 items-center gap-x-1 border-t border-gray-200 p-3 md:group-data-[collapsed=true]/app:flex-col dark:border-neutral-700">';

		if ( ! $is_embed ) {
			$html .= self::render_theme_toggle();
		}

		$html .= '<button type="button" data-dt-sidebar-toggle aria-label="' . esc_attr__( 'Collapse sidebar', 'debug-this' ) . '" title="' . esc_attr__( 'Collapse sidebar', 'debug-this' ) . '" class="ms-auto inline-flex size-8 items-center justify-center rounded-lg text-gray-500 hover:bg-gray-100 hover:text-gray-800 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-blue-500 max-md:hidden md:group-data-[collapsed=true]/app:ms-0 dark:text-neutral-400 dark:hover:bg-neutral-700 dark:hover:text-neutral-200">';
		$html .= '<span class="inline-flex md:group-data-[collapsed=true]/app:rotate-180">' . self::get_icon( 'chevrons-left' ) . '</span>';
		$html .= '</button>';
		$html .= '</div>';
		$html .= '</aside>';

		return $html;
	}

	/**
	 * Renders the top bar (menu button on small screens, escape link on the full page).
	 *
	 * @return string Escaped HTML.
	 */
	public static function render_topbar(): string {
		$is_embed = Debug_This_Public::is_embed();

		// In the window the bar only exists on small screens (it holds the menu button).
		$html  = '<div class="sticky top-0 z-20 flex h-14 items-center gap-x-3 border-b border-gray-200 bg-white/90 px-4 backdrop-blur md:px-6 dark:border-neutral-700 dark:bg-neutral-900/90' . ( $is_embed ? ' md:hidden' : '' ) . '">';
		$html .= '<button type="button" data-dt-sidebar-open aria-controls="dt-sidebar" aria-label="' . esc_attr__( 'Open menu', 'debug-this' ) . '" class="inline-flex size-8 items-center justify-center rounded-lg text-gray-600 hover:bg-gray-100 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-blue-500 md:hidden dark:text-neutral-300 dark:hover:bg-neutral-800">' . self::get_icon( 'menu' ) . '</button>';
		$html .= '<span class="truncate text-lg font-medium text-gray-600 dark:text-neutral-300">' . esc_html__( 'Debug This', 'debug-this' ) . '</span>';

		// The window has its own close button, so the escape link is only for the full page.
		if ( ! $is_embed ) {
			// Same value as before the redesign; esc_url() keeps it safe inside the attribute.
			$html .= '<a href="/ ' . esc_url( Debug_This::get_escape_url() ) . '" class="ms-auto inline-flex size-8 items-center justify-center rounded-lg text-gray-500 hover:bg-gray-100 hover:text-gray-800 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-blue-500 dark:text-neutral-400 dark:hover:bg-neutral-800 dark:hover:text-neutral-200" aria-label="' . esc_attr__( 'Close', 'debug-this' ) . '" title="' . esc_attr__( 'Close', 'debug-this' ) . '">' . self::get_icon( 'x' ) . '</a>';
		}

		$html .= '</div>';

		return $html;
	}

	/**
	 * Renders the content header: mode name, description and extension links.
	 *
	 * @param string $mode        Debug mode id.
	 * @param string $description Extension description (may contain entities / tags).
	 * @param string $links       List items an extension added to Debug_This::$debug_header.
	 *
	 * @return string Escaped HTML ($links is printed as given, like before the redesign).
	 */
	public static function render_header( string $mode, string $description, string $links ): string {
		$name = self::get_mode_name( $mode );

		$html  = '<div class="mb-6 flex flex-wrap items-start justify-between gap-3">';
		$html .= '<div class="min-w-0">';
		$html .= '<p class="text-base font-medium tracking-wide text-blue-600 uppercase dark:text-blue-400">' . esc_html__( 'Debug This Mode', 'debug-this' ) . '</p>';
		$html .= '<h1 data-dt-mode-name class="mt-1 text-2xl font-semibold text-gray-800 dark:text-neutral-100">' . esc_html( $name ) . '</h1>';

		// Description is plain text: labels are stored escaped, so they are decoded first.
		if ( '' !== $description ) {
			$html .= '<p class="mt-1 max-w-3xl text-lg text-gray-500 dark:text-neutral-400">' . esc_html( self::to_plain_text( $description ) ) . '</p>';
		}

		$html .= '</div>';

		if ( '' !== trim( $links ) ) {
			// Extension supplied <li> items, kept as is (same trust level as before).
			$html .= '<ul class="header-links text-lg">' . $links . '</ul>';
		}

		$html .= '</div>';

		return $html;
	}

	/**
	 * Builds the URL of a mode, keeping the current page and the embed flag.
	 *
	 * @param string $mode Debug mode id.
	 *
	 * @return string Raw URL (escape it on output).
	 */
	public static function get_mode_url( string $mode ): string {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised by esc_url_raw() right below.
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		// Drop every debug-this* param (mode, embed flag, fetch keys), keep the rest (lang, page_id...).
		$drop = [];
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only, only the key names are used.
		foreach ( array_keys( $_GET ) as $key ) {
			if ( 0 === strpos( (string) $key, Debug_This::$query_var ) ) {
				$drop[] = (string) $key;
			}
		}

		$url  = remove_query_arg( $drop, $uri );
		$args = [ Debug_This::$query_var => $mode ];

		// The window renders the page without the admin bar, the flag must survive navigation.
		if ( Debug_This_Public::is_embed() ) {
			$args[ Debug_This::$query_var . '-embed' ] = '1';
		}

		return add_query_arg( $args, $url );
	}

	/**
	 * Gets the printable name of a mode (falls back to its id).
	 *
	 * @param string $mode Debug mode id.
	 *
	 * @return string Plain text.
	 */
	public static function get_mode_name( string $mode ): string {
		global $_debugger_extensions;

		if ( isset( $_debugger_extensions[ $mode ]['name'] ) ) {
			$name = self::to_plain_text( $_debugger_extensions[ $mode ]['name'] );

			if ( '' !== $name ) {
				return $name;
			}
		}

		return $mode;
	}

	/**
	 * Inline script that applies the theme before the first paint (no flash).
	 *
	 * Order: saved choice, then the OS preference. While nothing is saved the
	 * page follows OS changes live. Static string, no user data is printed.
	 *
	 * @return string JavaScript source.
	 */
	public static function get_theme_script(): string {
		return '(function(){var d=document.documentElement,k="' . self::THEME_KEY . '";'
			. 'function g(){try{var v=window.localStorage.getItem(k);return"light"===v||"dark"===v?v:null;}catch(e){return null;}}'
			. 'function a(v){d.setAttribute("data-theme",v);d.style.colorScheme=v;}'
			. 'var m=window.matchMedia?window.matchMedia("(prefers-color-scheme: dark)"):null;'
			. 'a(g()||(m&&m.matches?"dark":"light"));'
			. 'if(m&&m.addEventListener){m.addEventListener("change",function(e){if(!g()){a(e.matches?"dark":"light");}});}'
			. '}());';
	}

	/**
	 * Inline script that restores the collapsed sidebar before it is painted.
	 *
	 * Printed right after the app root opens, so there is no width jump on load.
	 *
	 * @return string JavaScript source.
	 */
	public static function get_sidebar_script(): string {
		return '(function(){var a=document.getElementById("debug-this-app"),c="0";'
			. 'try{c=window.localStorage.getItem("' . self::SIDEBAR_KEY . '");}catch(e){}'
			. 'if(a){a.setAttribute("data-collapsed","1"===c?"true":"false");}'
			. '}());';
	}

	/**
	 * Builds the grouped list of modes shown in the sidebar.
	 *
	 * Same groups and order as the admin bar menu, "Hide" skipped.
	 *
	 * @return array[] List of [ 'label' => string, 'modes' => [ [ id, name, description ], ... ] ].
	 */
	private static function get_groups(): array {
		if ( null === self::$plugin ) {
			return [];
		}

		$groups = [];

		foreach ( self::$plugin->get_extensions_by_group() as $group => $extensions ) {
			if ( 'Hide' === $group ) {
				continue;
			}

			$modes = [];
			foreach ( $extensions as $id => $values ) {
				$modes[] = [
					'id'          => (string) $id,
					'name'        => self::to_plain_text( $values['name'] ),
					'description' => self::to_plain_text( $values['description'] ),
				];
			}

			$groups[] = [
				'label' => self::to_plain_text( ucwords( str_replace( '-', ' ', (string) $group ) ) ),
				'modes' => $modes,
			];
		}

		return $groups;
	}

	/**
	 * Renders one mode link of the sidebar.
	 *
	 * @param array $mode [ 'id' => string, 'name' => string, 'description' => string ].
	 *
	 * @return string Escaped HTML.
	 */
	private static function render_mode_item( array $mode ): string {
		$active = Debug_This::$mode === $mode['id'];
		// First letter is the icon while the sidebar is collapsed.
		$letter = '' !== $mode['name'] ? mb_strtoupper( mb_substr( $mode['name'], 0, 1 ) ) : '?';

		$html  = '<li data-dt-mode data-search="' . esc_attr( strtolower( $mode['name'] . ' ' . $mode['id'] ) ) . '">';
		$html .= '<a href="' . esc_url( self::get_mode_url( $mode['id'] ) ) . '" title="' . esc_attr( $mode['name'] . ( '' !== $mode['description'] ? ' - ' . $mode['description'] : '' ) ) . '"' . ( $active ? ' aria-current="page"' : '' ) . ' class="flex items-center gap-x-3 rounded-lg px-2.5 py-2 text-lg text-gray-700 hover:bg-gray-100 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-blue-500 aria-[current=page]:bg-blue-50 aria-[current=page]:font-semibold aria-[current=page]:text-blue-700 dark:text-neutral-300 dark:hover:bg-neutral-700 dark:aria-[current=page]:bg-blue-500/15 dark:aria-[current=page]:text-blue-300">';
		$html .= '<span aria-hidden="true" class="inline-flex size-6 shrink-0 items-center justify-center rounded-md bg-gray-100 text-sm font-semibold text-gray-600 dark:bg-neutral-700 dark:text-neutral-300">' . esc_html( $letter ) . '</span>';
		$html .= '<span class="truncate md:group-data-[collapsed=true]/app:hidden">' . esc_html( $mode['name'] ) . '</span>';
		$html .= '</a></li>';

		return $html;
	}

	/**
	 * Renders the light / dark toggle button (the behaviour is in debug-this-embed.js).
	 *
	 * @return string Escaped HTML.
	 */
	private static function render_theme_toggle(): string {
		$label = esc_attr__( 'Switch light / dark mode', 'debug-this' );

		$html = '<button type="button" data-dt-theme-toggle aria-label="' . $label . '" title="' . $label . '" class="inline-flex size-8 items-center justify-center rounded-lg text-gray-500 hover:bg-gray-100 hover:text-gray-800 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-blue-500 dark:text-neutral-400 dark:hover:bg-neutral-700 dark:hover:text-neutral-200">';
		// One icon per mode, shown with the dark: variant.
		$html .= '<span class="inline-flex dark:hidden">' . self::get_icon( 'moon' ) . '</span>';
		$html .= '<span class="hidden dark:inline-flex">' . self::get_icon( 'sun' ) . '</span>';
		$html .= '</button>';

		return $html;
	}

	/**
	 * Converts an (already escaped) label into plain text.
	 *
	 * Extension labels pass through esc_html__(), so they contain entities such
	 * as "&amp;". Callers escape again on output, which needs plain text.
	 *
	 * @param mixed $text Label to convert.
	 *
	 * @return string
	 */
	private static function to_plain_text( $text ): string {
		return wp_specialchars_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES );
	}

	/**
	 * Returns a small inline SVG icon (static markup, nothing user supplied).
	 *
	 * @param string $name Icon name.
	 *
	 * @return string SVG markup, empty for an unknown name.
	 */
	private static function get_icon( string $name ): string {
		$paths = [
			'bug'           => '<path d="M8 2l1.9 1.9M16 2l-1.9 1.9M9 7.1V6a3 3 0 016 0v1.1M12 20a6 6 0 01-6-6v-3a4 4 0 014-4h4a4 4 0 014 4v3a6 6 0 01-6 6zM12 20v-9M6.5 13H2M17.5 13H22M3 21c0-2.1 1.7-3.9 3.8-4M21 21c0-2.1-1.7-3.9-3.8-4M3 5c0 2 1.5 3.7 3.5 4M21 5c0 2-1.5 3.7-3.5 4"/>',
			'chevrons-left' => '<path d="M11 17l-5-5 5-5M18 17l-5-5 5-5"/>',
			'menu'          => '<path d="M4 6h16M4 12h16M4 18h16"/>',
			'moon'          => '<path d="M12 3a6 6 0 009 9 9 9 0 11-9-9z"/>',
			'sun'           => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
			'x'             => '<path d="M18 6L6 18M6 6l12 12"/>',
		];

		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}

		return '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths[ $name ] . '</svg>';
	}
}
