<?php
/**
 * Front-end (public) functionality of Debug This.
 *
 * Loads the in-page debug window (overlay) and prepares the "embed" mode
 * that the window's iframe uses to render a single debug mode.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Handles the in-page debug window assets and the embed (iframe) mode.
 *
 * Flow: the admin bar link is intercepted by JS, the JS opens a window on the
 * current page and loads "<current URL>?debug-this=<mode>&debug-this-embed=1"
 * inside an iframe. The iframe renders the regular debug template, so every
 * extension keeps working exactly as before and theme CSS can't break it.
 */
class Debug_This_Public {

	/**
	 * Main plugin instance, used to read the registered extensions.
	 *
	 * @var Debug_This
	 */
	private Debug_This $plugin;

	/**
	 * Registers the front-end hooks.
	 *
	 * @param Debug_This $plugin Main plugin instance.
	 */
	public function __construct( Debug_This $plugin ) {
		$this->plugin = $plugin;

		// The layout renders the sidebar from the registered extensions.
		Debug_This_Layout::set_plugin( $plugin );

		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue' ] );
		add_action( 'send_headers', [ $this, 'send_embed_headers' ] );
		// Priority 1: the theme must be applied before any stylesheet paints.
		add_action( 'wp_head', [ $this, 'print_theme_script' ], 1 );
		// Priority 100: must run after core prints the admin bar "bump" CSS.
		add_action( 'wp_head', [ $this, 'print_embed_styles' ], 100 );
	}

	/**
	 * Whether the current request is rendered inside the debug window iframe.
	 *
	 * The flag only changes the layout (no admin bar, no escape link) and does
	 * not change any state, so no nonce is needed. Access to the debug output
	 * itself is still limited to super admins by Debug_This.
	 *
	 * @return bool
	 */
	public static function is_embed(): bool {
		$var = Debug_This::$query_var . '-embed';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only layout flag.
		return isset( $_GET[ $var ] ) && '1' === sanitize_text_field( wp_unslash( $_GET[ $var ] ) );
	}

	/**
	 * Enqueues the window's CSS and JS on regular (non-debug) front-end pages.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		// A debug page (full page or iframe) gets the table assets, never the window.
		if ( $this->is_debug_request() ) {
			$this->enqueue_table_assets();
			return;
		}

		// The admin bar is the trigger, without it the window can't be opened.
		if ( ! is_admin_bar_showing() || self::is_embed() ) {
			return;
		}

		$base = DEBUG_THIS_URL . 'public/';
		$dir  = DEBUG_THIS_PATH . 'public/';

		// filemtime() as version busts the browser cache whenever a file changes.
		wp_enqueue_style(
			'debug-this-modal',
			$base . 'css/debug-this-modal.css',
			[],
			(string) filemtime( $dir . 'css/debug-this-modal.css' )
		);

		wp_enqueue_script(
			'debug-this-modal',
			$base . 'js/debug-this-modal.js',
			[],
			(string) filemtime( $dir . 'js/debug-this-modal.js' ),
			true
		);

		$config = [
			'queryVar' => Debug_This::$query_var,
			'embedVar' => Debug_This::$query_var . '-embed',
			'default'  => (string) apply_filters( 'debug_this_default_mode', 'wp_query' ),
			// Local storage key shared with the iframe, so both use the same theme.
			'themeKey' => Debug_This_Layout::THEME_KEY,
			'i18n'     => [
				'title'       => __( 'Debug This', 'debug-this' ),
				'close'       => __( 'Close', 'debug-this' ),
				'openFull'    => __( 'Open as full page', 'debug-this' ),
				'resize'      => __( 'Drag to resize the window', 'debug-this' ),
				'frameTitle'  => __( 'Debug This output', 'debug-this' ),
				'toggleTheme' => __( 'Switch light / dark mode', 'debug-this' ),
			],
		];

		// Hex flags make the JSON safe inside a <script> tag (no </script> break-out).
		wp_add_inline_script(
			'debug-this-modal',
			'window.debugThisModal = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
			'before'
		);
	}

	/**
	 * Lets only this site display a debug page, in the window iframe or anywhere else.
	 *
	 * Some hosts/plugins send "X-Frame-Options: DENY"; a same-origin override keeps the debug window
	 * working without opening the page to other sites. The same headers go out on every debug page
	 * (not only the iframe one), so another site cannot frame a report to trick a click on it, for
	 * example the "Reset log file" link. frame-ancestors is the modern form; X-Frame-Options covers old browsers.
	 *
	 * @return void
	 */
	public function send_embed_headers(): void {
		if ( self::is_embed() || $this->is_debug_request() ) {
			header( 'X-Frame-Options: SAMEORIGIN' );
			header( "Content-Security-Policy: frame-ancestors 'self'" );
		}
	}

	/**
	 * Prepares the iframe head: no admin bar.
	 *
	 * CSS is used instead of the show_admin_bar filter because core caches the
	 * admin bar visibility on "init" priority 0, before this plugin boots.
	 *
	 * @return void
	 */
	public function print_embed_styles(): void {
		if ( ! self::is_embed() ) {
			return;
		}

		// Static string, no user data is printed.
		echo '<style id="debug-this-embed-css">#wpadminbar{display:none!important}html{margin-top:0!important}</style>' . "\n";
	}

	/**
	 * Whether the current request asks for a debug mode (?debug-this=<mode>).
	 *
	 * @return bool
	 */
	private function is_debug_request(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check.
		return isset( $_GET[ Debug_This::$query_var ] );
	}

	/**
	 * Enqueues the compiled Tailwind CSS and the JS of the debug page.
	 *
	 * The table markup itself is produced server side by Debug_This_Renderer,
	 * the layout by Debug_This_Layout.
	 *
	 * @return void
	 */
	private function enqueue_table_assets(): void {
		$base = DEBUG_THIS_URL . 'public/';
		$dir  = DEBUG_THIS_PATH . 'public/';

		// One compiled file (public/src/embed.css) holds both the light and the dark mode.
		wp_enqueue_style(
			'debug-this-embed',
			$base . 'css/debug-this-embed.css',
			[],
			(string) filemtime( $dir . 'css/debug-this-embed.css' )
		);

		// Sorting, row filter, columns menu, expand all.
		wp_enqueue_script(
			'debug-this-table',
			$base . 'js/debug-this-table.js',
			[],
			(string) filemtime( $dir . 'js/debug-this-table.js' ),
			true
		);

		// Sidebar (collapse, drawer, filter) and the theme toggle.
		wp_enqueue_script(
			'debug-this-embed',
			$base . 'js/debug-this-embed.js',
			[],
			(string) filemtime( $dir . 'js/debug-this-embed.js' ),
			true
		);

		wp_add_inline_script(
			'debug-this-embed',
			'window.debugThisEmbed = ' . wp_json_encode(
				[
					'themeKey'   => Debug_This_Layout::THEME_KEY,
					'sidebarKey' => Debug_This_Layout::SIDEBAR_KEY,
				],
				JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			) . ';',
			'before'
		);
	}

	/**
	 * Prints the script that applies the light / dark theme before first paint.
	 *
	 * @return void
	 */
	public function print_theme_script(): void {
		if ( ! $this->is_debug_request() ) {
			return;
		}

		// Static string from Debug_This_Layout, no user data is printed.
		echo '<script id="debug-this-theme">' . Debug_This_Layout::get_theme_script() . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
