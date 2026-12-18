<?php
/**
 * Front-end controller of the plugin: the debug reports, the admin bar menu and the signed loopback fetch.
 *
 * Loaded from inc/bootstrap.php; instantiated by debug_this_init() in the main plugin file.
 *
 * @package Debug_This
 */

defined( 'ABSPATH' ) || die();

/**
 * Front-end controller: registers the debug reports, the admin bar menu and the signed loopback fetch of the current page.
 */
class Debug_This {
	/**
	 * HTML of the real page, fetched through the loopback request.
	 *
	 * @var string
	 */
	protected $buffer;

	/**
	 * Output produced by the selected report.
	 *
	 * @var string
	 */
	protected $debug;

	/**
	 * Description of the selected report.
	 *
	 * @var string
	 */
	protected $description;

	/**
	 * Slug of the selected report (the value of the debug-this query var).
	 *
	 * @var string|null
	 */
	public static $mode;

	/**
	 * Name of the query var that turns a request into a report request.
	 *
	 * @var string
	 */
	public static $query_var = 'debug-this';

	/**
	 * Set by a report that prints its own markup (for example phpinfo) so the output is not wrapped in a pre tag.
	 *
	 * @var bool
	 */
	public static $no_pre = false;

	/**
	 * Report used when the debug-this query var is empty.
	 *
	 * @var string
	 */
	protected $default_mode = 'wp_query';

	/**
	 * Template file WordPress would have loaded, before it is swapped for the debug template.
	 *
	 * @var string
	 */
	protected $original_template;

	/**
	 * Page execution time read from the loopback response.
	 *
	 * @var string|null
	 */
	public static $execution_time;

	/**
	 * Database queries (SAVEQUERIES) read from the loopback response.
	 *
	 * @var array|null
	 */
	public static $queries;

	/**
	 * Seconds a signed loopback URL stays valid. The request is sent right after it is made.
	 *
	 * @var int
	 */
	const FETCH_WINDOW = 300;

	/**
	 * Nonce action that signs the loopback request.
	 *
	 * @var string
	 */
	protected $nonce_action = 'dEbUg-ThIs';

	/**
	 * List items (links) printed in the report header, added through add_debug_header_link().
	 *
	 * @var string|null
	 */
	public static $debug_header;

	/**
	 * Template file WordPress actually selected for the request.
	 *
	 * @var string
	 */
	public static $template_included;

	/**
	 * Registers the front-end hooks for logged-in super admins on non-admin requests.
	 *
	 * The extra report hooks are added only when the debug-this query var is present, so a normal page
	 * view of an admin pays for nothing beyond the menu and the scripts.
	 */
	public function __construct() {
		if ( $this->is_user_permitted() && ! is_admin() ) {
			include_once DEBUG_THIS_PATH . 'inc/extensions.php';
			// In-page debug window: assets + iframe (embed) handling.
			new Debug_This_Public( $this );
			add_filter( 'query_vars', [ $this, 'add_query_var' ], 90210 );
			add_action( 'wp_enqueue_scripts', [ $this, 'enqueue' ], 90210 );
			add_action( 'admin_bar_menu', [ $this, 'admin_bar' ], 90210 );
			add_action( 'shutdown', [ $this, 'render_fetch_data' ], 90210 );

			add_filter( 'template_include', [ $this, 'template_include_filter' ], 1000 );

			add_action( 'plugins_loaded', [ $this, 'load_textdomain' ] );

			if ( $this->is_debug() ) {
				add_action( 'all', [ $this, 'log_current_filters_and_actions' ] );
				add_filter( 'template_include', [ $this, 'template_include' ], 90210, 1 );
				add_filter( 'template_redirect', [ $this, 'buffer_page' ], 90210 );
				// Args are (callback, priority, accepted args); the mode string used to be passed as priority by mistake.
				add_action( 'debug_this', [ $this, 'debug' ], 5, 1 );
			}
		}
	}

	/**
	 * Loads the plugin translations.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'debug-this', false, basename( DEBUG_THIS_PATH ) . '/languages' );
	}

	/**
	 * Enqueues the trigger scripts and hands them the current mode.
	 *
	 * @return void
	 */
	public function enqueue() {
		// The debug page CSS (Tailwind) is enqueued by Debug_This_Public.
		wp_enqueue_script( 'jquery' );
		wp_enqueue_script( 'debug-this', DEBUG_THIS_URL . 'assets/js/debug-this.js', [ 'jquery' ], DEBUG_THIS_VERSION, false );
		$l10n = [
			'mode'        => self::$mode,
			'defaultMode' => $this->default_mode,
			'template'    => $this->original_template,
			'queryVar'    => self::$query_var,
		];
		wp_localize_script( 'debug-this', 'debugThis', $l10n );
		wp_enqueue_script( 'debug-this-trigger', DEBUG_THIS_URL . 'assets/js/debug-this-trigger.js', [ 'debug-this' ], DEBUG_THIS_VERSION, true );
	}

	/**
	 * Whitelists the plugin query vars so WordPress keeps them in the parsed request.
	 *
	 * @param string[] $vars Public query vars.
	 *
	 * @return string[]
	 */
	public function add_query_var( $vars ) {
		$vars[] = self::$query_var;
		$vars[] = self::$query_var . '-fetch';
		$vars[] = self::$query_var . '-key';
		$vars[] = self::$query_var . '-ts';
		$vars[] = self::$query_var . '-nonce';

		return $vars;
	}

	/**
	 * Swaps the theme template for the debug template and remembers the original one.
	 *
	 * @param string $template Template file WordPress picked.
	 *
	 * @return string Template file to load (filterable through debug_this_template).
	 */
	public function template_include( $template ) {
		$this->original_template = $template;
		$template                = DEBUG_THIS_PATH . 'inc/debug-template.php';
		$template                = apply_filters( 'debug_this_template', $template );

		return $template;
	}

	/**
	 * Tells whether this request is the signed loopback fetch made by buffer_page().
	 *
	 * Three checks, so the URL cannot be forged or replayed for long: the timestamp is recent, the nonce is
	 * valid, and the key matches an HMAC of the timestamp and the nonce made with the logged_in salt.
	 *
	 * @return bool True for a valid fetch, false otherwise.
	 */
	protected function is_fetch() {
		$time  = get_query_var( self::$query_var . '-ts' );
		$nonce = get_query_var( self::$query_var . '-nonce' );
		$key   = get_query_var( self::$query_var . '-key' );

		// Query vars can be arrays or empty: only plain strings are compared, so nothing below can throw.
		if (
			! get_query_var( self::$query_var . '-fetch' ) ||
			! is_string( $time ) || ! ctype_digit( $time ) ||
			! is_string( $nonce ) || '' === $nonce ||
			! is_string( $key ) || '' === $key
		) {
			return false;
		}

		// Security #1 - Time range: the loopback runs right after the key is made, so a short window is enough.
		if ( abs( time() - (int) $time ) > self::FETCH_WINDOW ) {
			return false;
		}

		// Security #2 - Verify nonce.
		if ( ! wp_verify_nonce( $nonce, $this->nonce_action ) ) {
			return false;
		}

		// Security #3 - Verify the key, compared in constant time.
		return hash_equals( $this->sign_fetch( $time, $nonce ), $key );
	}

	/**
	 * Prints the execution time and the saved queries, as a block tagged with the request key, at the end of a signed fetch.
	 *
	 * buffer_page() reads the block from the fetched HTML and strips it before reports see the buffer.
	 *
	 * @return void
	 */
	public function render_fetch_data() {
		if ( ! $this->is_fetch() ) {
			return;
		}

		global $wpdb;

		$queries = ( defined( 'SAVEQUERIES' ) && $wpdb->queries ) ? $wpdb->queries : null;

		// The block is tagged with this request's signed key, so page content cannot forge it. It is JSON, not HTML.
		echo Debug_This_Loopback_Payload::render( (string) get_query_var( self::$query_var . '-key' ), (string) timer_stop( 0, 10 ), $queries ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Fetches the current page through a signed loopback request and stores its HTML.
	 *
	 * The auth cookies are forwarded so the page renders as the logged-in admin. The execution time and the
	 * queries are read from the tagged block in the response, which is then removed from the stored buffer.
	 *
	 * @return void
	 */
	public function buffer_page() {

		global $wp;

		$time  = time();
		$nonce = wp_create_nonce( $this->nonce_action );
		$key   = $this->sign_fetch( (string) $time, $nonce );

		$fetch_vars = [
			self::$query_var . '-fetch' => true,
			self::$query_var . '-key'   => $key,
			self::$query_var . '-ts'    => $time,
			self::$query_var . '-nonce' => $nonce,
		];

		$query_vars = $wp->query_vars;
		unset( $query_vars[ self::$query_var ] );

		$vars         = array_merge( $fetch_vars, $query_vars );
		$query_string = http_build_query( $vars );

		$url = get_bloginfo( 'url' ) . '/' . $wp->request . "?$query_string";

		// Set auth headers for remote fetch.
		$cookie_string = '';
		foreach ( $_COOKIE as $k => $v ) {
			if ( preg_match( '/(wordpress_test_cookie|wordpress_logged_in_|wp-settings-1|wp-settings-time-1)/', $k ) ) {
				$cookie_string .= $k . '=' . rawurlencode( $v ) . '; ';
			}
		}
		$cookie_string = trim( $cookie_string, '; ' );
		$headers       = [
			'Cookie' => $cookie_string,
		];

		// Redirects are followed only while they stay on this site, so the login cookies never leave it.
		$response = Debug_This_Loopback_Fetcher::get( $url, $headers['Cookie'] );
		if ( is_wp_error( $response ) ) {
			$buffer = $response->get_error_message();
		} else {
			$buffer = (string) $response['body'];
		}

		// Time and queries come from the block tagged with this request's key; the block is cut out of the buffer.
		$payload = Debug_This_Loopback_Payload::parse( $buffer, $key );

		if ( null !== $payload['time'] ) {
			self::$execution_time = $payload['time'];
		}

		if ( null !== $payload['queries'] ) {
			self::$queries = $payload['queries'];
		}

		$this->buffer = $payload['body'];
	}

	/**
	 * Tells whether the request asks for a report, and records the selected mode.
	 *
	 * An empty debug-this value falls back to the default mode (filterable through debug_this_default_mode).
	 *
	 * @return bool|null True when the query var is present, null otherwise.
	 */
	protected function is_debug() {
		// Read-only selector of the report to show: it changes no state, so no nonce applies.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET[ self::$query_var ] ) ) {
			$requested = wp_unslash( $_GET[ self::$query_var ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized on the next line.

			self::$mode = $requested ? sanitize_text_field( $requested ) : apply_filters( 'debug_this_default_mode', $this->default_mode );

			return true;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return null;
	}

	/**
	 * Tells whether the current user may use the debug reports (a logged-in super admin).
	 *
	 * @return bool
	 */
	protected function is_user_permitted() {
		return is_user_logged_in() && is_super_admin();
	}

	/**
	 * Tells whether the server name looks like a stage, dev or local environment.
	 *
	 * @return int|false Result of preg_match().
	 */
	protected function is_domain_permitted() {
		$server_name = isset( $_SERVER['SERVER_NAME'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_NAME'] ) ) : '';

		return preg_match( '/(stage|dev|local)/', $server_name );
	}

	/**
	 * Tells whether the report output must not be wrapped in a pre tag.
	 *
	 * @return bool
	 */
	public static function get_no_pre() {
		return self::$no_pre;
	}

	/**
	 * Runs the selected report and renders it.
	 *
	 * An unknown mode renders an error plus an example extension, so a developer sees how to add one.
	 * The report output is filterable through debug_this_output.
	 *
	 * @return void
	 */
	public function debug() {
		global $_debugger_extensions;
		if ( isset( $_debugger_extensions[ self::$mode ] ) && is_array( $_debugger_extensions[ self::$mode ] ) ) {
			$extension         = $_debugger_extensions[ self::$mode ];
			$this->debug       = call_user_func( $extension['callback'], $this->buffer, $this->original_template );
			$this->debug       = apply_filters( 'debug_this_output', $this->debug, self::$mode );
			$this->description = $extension['description'];
			$this->_render();
		} else {
			$debug  = '<span class="error">' . esc_html__( 'A debug extension could not be found.', 'debug-this' ) . "</span>\n\n";
			$debug .= $this->include_example_extension();

			$this->debug = $debug;
			$this->_render();
		}
	}

	/**
	 * Prints the content header followed by the report output.
	 *
	 * @return void
	 */
	protected function _render() { // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Name kept: add-ons may override it.
		// Content header (mode name, description, extension links): escaped inside the layout class.
		echo Debug_This_Layout::render_header( (string) self::$mode, (string) $this->description, (string) self::$debug_header ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		// Report HTML is built and escaped by the extension (Debug_This_Renderer escapes internally).
		echo $this->debug; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Builds the example extension snippet shown when a report is not found.
	 *
	 * @return string Markup with the example code entity-encoded (empty when the example file cannot be read).
	 */
	protected function include_example_extension() {
		// Read through WP_Filesystem (direct method) via the shared wrapper, never with file_get_contents().
		try {
			$output = ( new Debug_This_Filesystem() )->read( DEBUG_THIS_PATH . 'inc/example-extension.txt' );
		} catch ( RuntimeException $e ) {
			// The snippet is only a hint on an error screen: skip it instead of breaking the page.
			return '';
		}

		$output = htmlentities( str_replace( '$mode', self::$mode, $output ) );
		$output = '<p>' . esc_html__( 'Example Debug Extension', 'debug-this' ) . '</p>' . $output;

		return $output;
	}

	/**
	 * Adds the Debug This menu, with one submenu per report group, to the admin bar.
	 *
	 * @return void
	 */
	public function admin_bar() {
		global $wp_admin_bar, $wp;
		if ( ! is_super_admin() || ! is_admin_bar_showing() ) {
			return;
		}

		// Build out query string.
		$vars                     = $wp->query_vars;
		$vars[ self::$query_var ] = $this->default_mode;
		$query_string             = http_build_query( $vars );

		$wp_admin_bar->add_menu(
			[
				'id'    => 'debug_this',
				'title' => esc_html__( 'Debug This', 'debug-this' ),
				'href'  => "?$query_string",
			]
		);
		foreach ( $this->get_extensions_by_group() as $group => $extensions ) {
			if ( 'Hide' === $group ) {
				continue;
			}
			$group_title = ucwords( str_replace( '-', ' ', $group ) );
			$wp_admin_bar->add_menu(
				[
					'id'     => $group,
					'parent' => 'debug_this',
					'title'  => $group_title,
					'href'   => false,
				]
			);
			foreach ( $extensions as $id => $values ) {
				// Update query string.
				$vars[ self::$query_var ] = $id;
				$query_string             = http_build_query( $vars );
				$wp_admin_bar->add_menu(
					[
						'id'     => $id,
						'parent' => $group,
						'title'  => $values['name'],
						'href'   => "?$query_string",
					]
				);
			}
		}
	}

	/**
	 * Returns the registered reports grouped by group name.
	 *
	 * Public so Debug_This_Public builds the window's left panel from the same groups as the admin bar.
	 * The help report is skipped, and the groups unchecked in Tools > Debug This > Reports are dropped.
	 *
	 * @return array<string, array<string, array>> Reports keyed by group, then by report id.
	 */
	public function get_extensions_by_group() {
		global $_debugger_extensions;
		$grouped = [];
		foreach ( $_debugger_extensions as $id => $values ) {
			if ( 'help' === $id ) {
				continue;
			} else {
				$grouped[ $values['group'] ][ $id ] = $values;
			}
		}
		// Drop the groups unchecked in Tools > Debug This > Reports (affects admin bar and window sidebar).
		$hidden = Debug_This_Report_Groups::get_hidden();
		if ( ! empty( $hidden ) ) {
			$grouped = array_diff_key( $grouped, array_flip( $hidden ) );
		}

		ksort( $grouped );

		return $grouped;
	}

	/**
	 * Records the name of every fired hook for the Filters and Actions report.
	 *
	 * Hooked to the all action, so it must stay as small as possible.
	 *
	 * @return void
	 */
	public function log_current_filters_and_actions() {
		global $debug_this_current_filter;
		$debug_this_current_filter[] = current_filter();
	}

	/**
	 * Returns the URL of the current page without the debug-this query var, used to leave debug mode.
	 *
	 * With pretty permalinks the request path is enough; with plain permalinks the query vars are rebuilt
	 * without the active mode.
	 *
	 * @return string Relative URL.
	 */
	public static function get_escape_url() {
		global $wp;

		$permalinks = get_option( 'permalink_structure' );
		if ( $permalinks ) {
			$url = $wp->request;
		} else {
			$vars = $wp->query_vars;
			foreach ( $vars as $k => $v ) {
				if ( $v === self::$mode ) {
					unset( $vars[ $k ] );
				}
			}
			$url = ! empty( $vars ) ? '?' . http_build_query( $vars ) : '';
		}

		return $url;
	}

	/**
	 * Returns the relative URL of the current page with the active debug-this mode attached.
	 *
	 * @return string
	 */
	public static function get_current_debug_url() {
		$url = self::get_escape_url();
		// Check to see if we need to attach & or ? to the URL.
		if ( false !== strpos( $url, '?' ) ) {
			$url .= '&' . self::$query_var . '=' . self::$mode;
		} else {
			$url .= '?' . self::$query_var . '=' . self::$mode;
		}

		return $url;
	}

	/**
	 * Remembers the template WordPress selected so the Template report can show it.
	 *
	 * @param string $template Template file WordPress picked.
	 *
	 * @return string The template, unchanged.
	 */
	public function template_include_filter( $template ) {
		self::$template_included = $template;

		return $template;
	}

	/**
	 * Signs a loopback request: an HMAC of the timestamp and the nonce, keyed with the logged_in salt.
	 *
	 * The result is 64 hexadecimal characters; it is also the tag of the data block the loopback returns.
	 *
	 * @param string $time  Unix time the request was made.
	 * @param string $nonce Nonce created for the loopback action.
	 *
	 * @return string
	 */
	protected function sign_fetch( string $time, string $nonce ): string {
		return hash_hmac( 'sha256', $time . '|' . $nonce, wp_salt( 'logged_in' ) );
	}
}
