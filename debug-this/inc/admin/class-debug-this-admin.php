<?php
/**
 * Admin functionality of Debug This.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Registers the Tools > Debug This admin page.
 *
 * The page is tabbed and owns only the shell (menu, sidebar, tab list). Every tab, Lite's (see
 * inc/admin/tabs/) and other plugins' (for example Debug Pro), adds itself through the
 * `debug_this_admin_tabs` filter and prints its content on the `debug_this_admin_tab_{slug}` action.
 */
class Debug_This_Admin {

	/**
	 * Menu/page slug, used in admin.php?page=<slug>.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'debug-this';

	/**
	 * Capability required to see the page.
	 *
	 * @var string
	 */
	const CAPABILITY = 'manage_options';

	/**
	 * Slug of the tab shown when none (or an unknown one) is requested.
	 *
	 * @var string
	 */
	const DEFAULT_TAB = 'general';

	/**
	 * Dashicon used by a tab that has no (or an invalid) icon.
	 *
	 * @var string
	 */
	const DEFAULT_ICON = 'dashicons-admin-generic';

	/**
	 * Priority given to a tab that does not set one (lower is displayed first).
	 *
	 * @var int
	 */
	const DEFAULT_PRIORITY = 50;

	/**
	 * Unresolved incidents counted during this request (null until the first call).
	 *
	 * A static property, not a static variable, so tests can reset it between cases.
	 *
	 * @var int|null
	 */
	private static $unresolved_count = null;

	/**
	 * Hook suffix returned by add_menu_page(), used to recognise our own screen.
	 *
	 * @var string
	 */
	private $hook_suffix = '';

	/**
	 * Registers the admin hooks.
	 */
	public function __construct() {
		add_action( 'admin_menu', [ $this, 'register_menu' ] );

		// "Settings" link under the plugin name on the Plugins page. The basename is built from the
		// folder name (plain PHP) so it matches the key WordPress uses for this plugin's file.
		add_filter( 'plugin_action_links_' . basename( DEBUG_THIS_PATH ) . '/debug-this.php', [ $this, 'add_plugin_action_links' ] );

		// Old tools.php links (bookmarks, Debug Pro) are forwarded to the top-level page.
		add_action( 'admin_init', [ $this, 'redirect_legacy_url' ] );

		// Full-screen mode and the assets of the Tailwind shell.
		add_filter( 'admin_body_class', [ $this, 'add_body_class' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
	}

	/**
	 * Adds the top-level "Debug This" menu, with a bubble counting unresolved incidents.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		// add_menu_page() does not escape the menu title, so the bubble is built with escaped parts only.
		$menu_title = esc_html__( 'Debug This', 'debug-this' ) . $this->get_menu_bubble( self::get_unresolved_count() );

		$hook_suffix = add_menu_page(
			__( 'Debug This', 'debug-this' ),
			$menu_title,
			self::CAPABILITY,
			self::PAGE_SLUG,
			[ $this, 'render_page' ],
			'dashicons-sos',
			81
		);

		// Remember our screen and silence other plugins' notices on it (full-screen page).
		if ( is_string( $hook_suffix ) && '' !== $hook_suffix ) {
			$this->hook_suffix = $hook_suffix;

			add_action( 'load-' . $hook_suffix, [ $this, 'hide_foreign_notices' ] );
		}
	}

	/**
	 * Prints the admin page: a full-screen shell with the sidebar and the active tab's content.
	 *
	 * @return void
	 */
	public function render_page(): void {
		// The menu already hides the page, this stops direct URL access.
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'debug-this' ) );
		}

		$tabs        = self::get_tabs();
		$current_tab = self::get_current_tab( $tabs );

		?>
		<?php // The root is fixed to the viewport, so only our UI is visible. data-collapsed is driven by the shell script. ?>
		<div id="debug-this-app" class="group/app fixed inset-0 z-[99999] flex bg-gray-50 text-sm text-gray-900" data-collapsed="false">
			<?php $this->render_sidebar( $tabs, $current_tab ); ?>

			<div class="flex min-w-0 flex-1 flex-col">
				<?php // Fixed h-16 (no vertical padding) so the header matches the sidebar brand row height exactly. ?>
				<header class="flex h-16 shrink-0 items-center justify-between gap-4 border-b border-gray-200 bg-white px-6">
					<span class="truncate text-base font-semibold text-gray-900">
						<?php echo esc_html( $tabs[ $current_tab ]['label'] ); ?>
					</span>
					<a
						href="<?php echo esc_url( admin_url() ); ?>"
						class="inline-flex shrink-0 items-center gap-1 rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 no-underline hover:bg-gray-100 hover:text-gray-900"
					>
						<span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span>
						<?php esc_html_e( 'Back to dashboard', 'debug-this' ); ?>
					</a>
				</header>

				<main class="flex-1 overflow-y-auto p-6">
			<div class="debug-this-tab debug-this-tab-<?php echo esc_attr( $current_tab ); ?> rounded-lg border border-gray-200 bg-white p-6 shadow-sm">
				<?php
				/**
				 * Prints the content of one tab of the Debug This admin page.
				 *
				 * The dynamic part is the tab slug registered through the
				 * `debug_this_admin_tabs` filter. Callbacks are responsible for
				 * their own capability and nonce checks on any action they handle.
				 */
				/**
				 * Fires before the content of ANY tab of the admin page.
				 *
				 * Lets extensions (e.g. Debug Pro) print extra information or
				 * options above a tab, including the tabs Lite owns.
				 *
				 * @param string $current_tab Slug of the tab being displayed.
				 */
				do_action( 'debug_this_admin_before_tab', $current_tab );

				/**
				 * Fires before the content of one specific tab.
				 *
				 * The dynamic part is the tab slug, e.g. `debug_this_admin_before_tab_reports`.
				 */
				do_action( 'debug_this_admin_before_tab_' . $current_tab );

				do_action( 'debug_this_admin_tab_' . $current_tab );

				/**
				 * Fires after the content of one specific tab.
				 *
				 * The dynamic part is the tab slug, e.g. `debug_this_admin_after_tab_reports`.
				 */
				do_action( 'debug_this_admin_after_tab_' . $current_tab );

				/**
				 * Fires after the content of ANY tab of the admin page.
				 *
				 * @param string $current_tab Slug of the tab being displayed.
				 */
				do_action( 'debug_this_admin_after_tab', $current_tab );
				?>
			</div>
				</main>
			</div>
		</div>
		<?php
	}

	/**
	 * Returns the registered tabs, sorted by their order.
	 *
	 * Extensions add tabs with the `debug_this_admin_tabs` filter, as
	 * `slug => [ 'label' => string, 'priority' => int, 'icon' => string ]`.
	 * `priority` (lower is displayed first) replaces the former `order` key,
	 * which is still read when `priority` is missing. `icon` is a dashicon
	 * class. Anything malformed is dropped or defaulted so a faulty extension
	 * cannot break the page.
	 *
	 * @return array<string,array{label:string,priority:int,icon:string,pro:bool}> Tabs keyed by slug.
	 */
	public static function get_tabs(): array {
		/**
		 * Filters the tabs of the Debug This admin page.
		 *
		 * Starts empty: every tab, Lite's (General, Site Info, Reports, ...) and add-ons', adds itself here.
		 *
		 * @param array $tabs Tabs keyed by slug, each `[ 'label' => string, 'priority' => int, 'icon' => string, 'pro' => bool, 'badge' => int ]`.
		 *                    `pro` is optional: true marks a Debug Pro feature, which gets a PRO badge until Pro is licensed.
		 *                    `badge` is optional: a count shown next to the label, hidden when 0.
		 */
		$filtered = apply_filters( 'debug_this_admin_tabs', [] );

		// A callback that returned something unusable is ignored; the default tab is restored below.
		$filtered = is_array( $filtered ) ? $filtered : [];

		$clean = [];

		foreach ( $filtered as $slug => $tab ) {
			// Slugs end up in a URL and in a hook name, so only keep sanitized ones.
			$slug = sanitize_key( (string) $slug );

			if ( '' === $slug || ! is_array( $tab ) || empty( $tab['label'] ) || ! is_string( $tab['label'] ) ) {
				continue;
			}

			// `priority` wins; the legacy `order` key keeps older extensions in place.
			if ( isset( $tab['priority'] ) ) {
				$priority = (int) $tab['priority'];
			} elseif ( isset( $tab['order'] ) ) {
				$priority = (int) $tab['order'];
			} else {
				$priority = self::DEFAULT_PRIORITY;
			}

			$clean[ $slug ] = [
				'label'    => $tab['label'],
				'priority' => $priority,
				'icon'     => self::sanitize_icon( $tab['icon'] ?? '' ),
				// A Debug Pro feature: the sidebar shows a PRO badge on it until Pro is licensed.
				'pro'      => ! empty( $tab['pro'] ),
				// Optional counter shown next to the label; a non-numeric or zero value hides it.
				'badge'    => isset( $tab['badge'] ) ? absint( $tab['badge'] ) : 0,
			];
		}

		// The default tab must always exist, whatever the filter did.
		if ( ! isset( $clean[ self::DEFAULT_TAB ] ) ) {
			$clean[ self::DEFAULT_TAB ] = Debug_This_General_Tab::get_definition() + [
				'pro'   => false,
				'badge' => 0,
			];
		}

		// Lowest priority first; tabs sharing a priority are sorted by slug so the order is predictable.
		uksort(
			$clean,
			static function ( $slug_a, $slug_b ) use ( $clean ): int {
				return [ $clean[ $slug_a ]['priority'], (string) $slug_a ] <=> [ $clean[ $slug_b ]['priority'], (string) $slug_b ];
			}
		);

		return $clean;
	}

	/**
	 * Resolves the active tab from the `tab` query argument.
	 *
	 * @param array|null $tabs Registered tabs; looked up when omitted.
	 *
	 * @return string A registered tab slug, the default one when the request is unknown.
	 */
	public static function get_current_tab( ?array $tabs = null ): string {
		$tabs = null === $tabs ? self::get_tabs() : $tabs;

		// Read-only navigation argument, so no nonce is needed; it is checked against the whitelist.
		$requested = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : self::DEFAULT_TAB; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		return isset( $tabs[ $requested ] ) ? $requested : self::DEFAULT_TAB;
	}

	/**
	 * Builds the admin URL of a tab (the page is a top-level menu, so it lives in admin.php).
	 *
	 * @param string $slug Tab slug.
	 *
	 * @return string Escaping is left to the caller.
	 */
	public static function get_tab_url( string $slug ): string {
		return add_query_arg(
			[
				'page' => self::PAGE_SLUG,
				'tab'  => $slug,
			],
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Forwards the old Tools > Debug This URL to the top-level page.
	 *
	 * Links to tools.php?page=debug-this exist in bookmarks and in Debug Pro,
	 * and they would be refused now that the page is not a Tools sub-page.
	 *
	 * @return void
	 */
	public function redirect_legacy_url(): void {
		global $pagenow;

		// Read-only navigation arguments (no state change), compared against fixed values.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		if ( 'tools.php' !== $pagenow || self::PAGE_SLUG !== $page ) {
			return;
		}

		// Keep every simple argument (tab, notices...). Arrays and objects are dropped.
		$args = [];

		foreach ( $_GET as $key => $value ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( is_string( $value ) ) {
				$args[ sanitize_key( (string) $key ) ] = sanitize_text_field( wp_unslash( $value ) );
			}
		}

		// The target is always our own admin page, so a safe redirect is enough.
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Adds the full-screen body class, only on the Debug This page.
	 *
	 * The class is printed by the server, so the WordPress chrome is hidden from
	 * the first paint (a script-added class would flash the admin menu first).
	 *
	 * @param string $classes Space-separated body classes.
	 *
	 * @return string The classes, plus ours on our page.
	 */
	public function add_body_class( $classes ): string {
		$classes = is_string( $classes ) ? $classes : '';

		if ( $this->is_plugin_screen() ) {
			$classes .= ' debug-this-fullscreen ';
		}

		return $classes;
	}

	/**
	 * Loads the Tailwind stylesheet and the sidebar script, only on our page.
	 *
	 * @param string $hook_suffix Hook suffix of the admin screen being loaded.
	 *
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix = '' ): void {
		if ( '' === $this->hook_suffix || $hook_suffix !== $this->hook_suffix ) {
			return;
		}

		$version = DEBUG_THIS_VERSION;

		// Dashicons are loaded by wp-admin already; the dependency makes the order explicit.
		wp_enqueue_style(
			'debug-this-admin-app',
			DEBUG_THIS_URL . 'assets/css/debug-this-admin-app.css',
			[ 'dashicons' ],
			$version
		);

		// Styles of the legacy tab markup (notices, tables) are needed on every tab now, not only Configurations.
		wp_enqueue_style(
			'debug-this-admin',
			DEBUG_THIS_URL . 'assets/css/debug-this-admin.css',
			[],
			$version
		);

		// In the footer: the script runs once the shell exists and before the first paint.
		wp_enqueue_script(
			'debug-this-admin-shell',
			DEBUG_THIS_URL . 'assets/js/debug-this-admin-shell.js',
			[],
			$version,
			true
		);
	}

	/**
	 * Removes every other plugin's admin notice from our full-screen page.
	 *
	 * Runs on `load-{page}`, before the notices are printed. Our own tabs print
	 * their notices inline, so nothing of ours is lost.
	 *
	 * @return void
	 */
	public function hide_foreign_notices(): void {
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
		remove_all_actions( 'network_admin_notices' );
		remove_all_actions( 'user_admin_notices' );
	}

	/**
	 * Tells whether the request is for the Debug This page.
	 *
	 * @return bool
	 */
	protected function is_plugin_screen(): bool {
		// Read-only navigation argument (no state change), compared against a fixed value.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		return is_admin() && self::PAGE_SLUG === $page;
	}

	/**
	 * Returns the number of unresolved incidents.
	 *
	 * Lite counts the incidents it stores that still need attention (Detected,
	 * Switched off, Fix proposed, Rejected, Reverted, Automatic fix failed): one
	 * indexed COUNT(*), once per request. The result is cached, because the menu
	 * bubble and the Incidents tab badge both ask for it.
	 *
	 * @return int Zero when there is none.
	 */
	public static function get_unresolved_count(): int {
		// Per-request cache: the second caller gets the number without a second query.
		if ( null !== self::$unresolved_count ) {
			return self::$unresolved_count;
		}

		$count = 0;

		if ( class_exists( 'Debug_This_Incident_Store' ) ) {
			// The menu is built before admin_init, so the table is checked here too (one option read).
			Debug_This_Incident_Database::maybe_upgrade();

			$count = Debug_This_Incident_Store::count_unresolved();
		}

		/**
		 * Filters the number shown in the menu bubble and on the Incidents tab badge.
		 *
		 * @param int $count Unresolved incidents; 0 hides the badges.
		 */
		self::$unresolved_count = absint( apply_filters( 'debug_this_unresolved_incidents_count', $count ) );

		return self::$unresolved_count;
	}

	/**
	 * Builds the menu bubble, using core's own markup so it matches the other menu counters.
	 *
	 * @param int $count Unresolved incidents.
	 *
	 * @return string HTML, empty when there is nothing to show.
	 */
	protected function get_menu_bubble( int $count ): string {
		if ( $count < 1 ) {
			return '';
		}

		return sprintf(
			' <span class="update-plugins count-%1$d"><span class="plugin-count" aria-hidden="true">%2$s</span><span class="screen-reader-text">%3$s</span></span>',
			$count,
			esc_html( number_format_i18n( $count ) ),
			esc_html(
				sprintf(
					/* translators: %s: number of unresolved incidents. */
					_n( '%s unresolved incident', '%s unresolved incidents', $count, 'debug-this' ),
					number_format_i18n( $count )
				)
			)
		);
	}

	/**
	 * Prints the sidebar: brand, one link per tab and the icon-only toggle.
	 *
	 * Labels sit in spans that the `data-collapsed` state hides, so the same markup
	 * serves both the "icon + text" and the "icon only" display.
	 *
	 * @param array<string,array{label:string,priority:int,icon:string,pro:bool,badge:int}> $tabs        Registered tabs.
	 * @param string                                                                        $current_tab Slug of the active tab.
	 *
	 * @return void
	 */
	protected function render_sidebar( array $tabs, string $current_tab ): void {
		// Asked once for the whole sidebar: the PRO badge is shown on Pro tabs until Pro is licensed.
		$pro_licensed = self::is_pro_licensed();
		?>
		<aside class="flex w-64 shrink-0 flex-col border-r border-gray-200 bg-white transition-[width] duration-200 group-data-[collapsed=true]/app:w-16">
			<div class="flex h-16 items-center gap-3 border-b border-gray-200 px-5">
				<span class="dashicons dashicons-sos shrink-0 text-blue-700" aria-hidden="true"></span>
				<span class="truncate text-base font-semibold text-gray-900 group-data-[collapsed=true]/app:hidden">
					<?php esc_html_e( 'Debug This', 'debug-this' ); ?>
				</span>
			</div>

			<nav class="flex-1 overflow-y-auto p-3" aria-label="<?php esc_attr_e( 'Debug This sections', 'debug-this' ); ?>">
				<ul class="m-0 flex list-none flex-col gap-1 p-0">
					<?php foreach ( $tabs as $slug => $tab ) { ?>
						<?php $is_active = $slug === $current_tab; ?>
						<li class="m-0">
							<a
								href="<?php echo esc_url( self::get_tab_url( $slug ) ); ?>"
								title="<?php echo esc_attr( $tab['label'] ); ?>"
								aria-label="<?php echo esc_attr( $tab['label'] ); ?>"
								<?php echo $is_active ? 'aria-current="page"' : ''; ?>
								class="flex items-center gap-3 rounded-lg px-3 py-2 font-medium no-underline transition-colors group-data-[collapsed=true]/app:justify-center <?php echo $is_active ? 'bg-blue-50 text-blue-700' : 'text-gray-700 hover:bg-gray-100 hover:text-gray-900'; ?>"
							>
								<span class="dashicons <?php echo esc_attr( $tab['icon'] ); ?> shrink-0" aria-hidden="true"></span>
								<span class="truncate group-data-[collapsed=true]/app:hidden"><?php echo esc_html( $tab['label'] ); ?></span>
								<?php if ( ! empty( $tab['badge'] ) ) { ?>
									<?php // Same look as the menu bubble; the full text is for screen readers only. ?>
									<span class="ml-auto inline-flex min-w-[1.25rem] shrink-0 items-center justify-center rounded-full bg-red-600 px-1.5 py-0.5 text-[11px] font-semibold leading-none text-white group-data-[collapsed=true]/app:hidden">
										<span aria-hidden="true"><?php echo esc_html( number_format_i18n( (int) $tab['badge'] ) ); ?></span>
										<span class="screen-reader-text">
											<?php
											echo esc_html(
												sprintf(
													/* translators: %s: number of unresolved incidents. */
													_n( '%s unresolved incident', '%s unresolved incidents', (int) $tab['badge'], 'debug-this' ),
													number_format_i18n( (int) $tab['badge'] )
												)
											);
											?>
										</span>
									</span>
								<?php } ?>
								<?php if ( ! empty( $tab['pro'] ) && ! $pro_licensed ) { ?>
									<span class="ml-auto shrink-0 rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase leading-none text-amber-800 group-data-[collapsed=true]/app:hidden">
										<?php esc_html_e( 'PRO', 'debug-this' ); ?>
									</span>
								<?php } ?>
							</a>
						</li>
					<?php } ?>
				</ul>
			</nav>

			<div class="border-t border-gray-200 p-3">
				<?php // The shell script flips data-collapsed and swaps the label between these two texts. ?>
				<button
					type="button"
					data-debug-this-sidebar-toggle
					data-label-collapse="<?php esc_attr_e( 'Collapse sidebar', 'debug-this' ); ?>"
					data-label-expand="<?php esc_attr_e( 'Expand sidebar', 'debug-this' ); ?>"
					aria-expanded="true"
					aria-label="<?php esc_attr_e( 'Collapse sidebar', 'debug-this' ); ?>"
					title="<?php esc_attr_e( 'Collapse sidebar', 'debug-this' ); ?>"
					class="flex w-full cursor-pointer items-center gap-3 rounded-lg border-0 bg-transparent px-3 py-2 text-sm font-medium text-gray-600 hover:bg-gray-100 hover:text-gray-900 group-data-[collapsed=true]/app:justify-center"
				>
					<span class="dashicons dashicons-arrow-left-alt2 shrink-0 transition-transform group-data-[collapsed=true]/app:rotate-180" aria-hidden="true"></span>
					<span class="truncate group-data-[collapsed=true]/app:hidden"><?php esc_html_e( 'Collapse', 'debug-this' ); ?></span>
				</button>
			</div>
		</aside>
		<?php
	}

	/**
	 * Validates a tab icon.
	 *
	 * The value ends up in a class attribute, so only a dashicon class is accepted.
	 *
	 * @param mixed $icon Icon requested by a tab.
	 *
	 * @return string A dashicon class, the default one when the value is unusable.
	 */
	protected static function sanitize_icon( $icon ): string {
		if ( is_string( $icon ) && 1 === preg_match( '/^dashicons-[a-z0-9-]+$/', $icon ) ) {
			return $icon;
		}

		return self::DEFAULT_ICON;
	}

	/**
	 * Adds a "Settings" link to this plugin's row on the Plugins page.
	 *
	 * @param mixed $links Action links WordPress built for the row (Deactivate, Edit...).
	 *
	 * @return array The links with the Settings link in front.
	 */
	public function add_plugin_action_links( $links ): array {
		$links = is_array( $links ) ? $links : [];

		// The page needs manage_options, so other users would only see a link to an error screen.
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return $links;
		}

		$settings = sprintf(
			'<a href="%s">%s</a>',
			esc_url( self::get_tab_url( self::DEFAULT_TAB ) ),
			esc_html__( 'Settings', 'debug-this' )
		);

		return array_merge( [ 'settings' => $settings ], $links );
	}

	/**
	 * Tells whether Debug Pro is active with a valid license.
	 *
	 * Debug Pro answers the `debug_this_pro_licensed` filter with true only when it is active and
	 * its license is valid. The sidebar shows the PRO badge on Pro tabs while this is false, so a
	 * Pro that is installed but unlicensed is badged too.
	 *
	 * @return bool
	 */
	public static function is_pro_licensed(): bool {
		/**
		 * Filters whether Debug Pro is active and licensed.
		 *
		 * @param bool $licensed False unless an add-on says otherwise.
		 */
		return true === apply_filters( 'debug_this_pro_licensed', false );
	}

	/**
	 * Prints a notice styled only with Tailwind utilities.
	 *
	 * Deliberately NOT using the WordPress `notice` classes: wp-admin styles them with its own rules
	 * and its JavaScript moves every `.notice` element to the top of the page, which broke the look
	 * and position of our notices. One shared helper keeps every tab consistent.
	 *
	 * @param string   $type    One of `success`, `warning`, `error`, `info` (anything else counts as `info`).
	 * @param string   $message Plain text headline (escaped here).
	 * @param string[] $details Optional plain text lines shown as a list under the headline (escaped here).
	 * @return void
	 */
	public static function render_notice( string $type, string $message, array $details = [] ): void {
		// Full class names are written out (never built from pieces) so the Tailwind scanner finds them.
		$styles = [
			'success' => 'border-emerald-200 border-l-emerald-500 bg-emerald-50 text-emerald-900',
			'warning' => 'border-amber-200 border-l-amber-500 bg-amber-50 text-amber-900',
			'error'   => 'border-red-200 border-l-red-500 bg-red-50 text-red-900',
			'info'    => 'border-sky-200 border-l-sky-500 bg-sky-50 text-sky-900',
		];

		// Unknown types fall back to the neutral style instead of printing an unstyled box.
		$type = isset( $styles[ $type ] ) ? $type : 'info';

		// Errors interrupt screen readers (alert), the rest is announced politely (status).
		$role = 'error' === $type ? 'alert' : 'status';

		// Drop anything that is not a non-empty string, so a bad value never prints an empty bullet.
		$details = array_filter( array_map( 'strval', $details ), 'strlen' );

		?>
		<div class="my-4 rounded-md border border-l-4 px-4 py-3 text-sm leading-5 <?php echo esc_attr( $styles[ $type ] ); ?>" role="<?php echo esc_attr( $role ); ?>">
			<p class="m-0 font-semibold"><?php echo esc_html( $message ); ?></p>
			<?php if ( [] !== $details ) { ?>
				<ul class="mt-2 mb-0 list-disc space-y-1 pl-5">
					<?php foreach ( $details as $detail ) { ?>
						<li class="m-0"><?php echo esc_html( $detail ); ?></li>
					<?php } ?>
				</ul>
			<?php } ?>
		</div>
		<?php
	}
}
