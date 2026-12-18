<?php
/**
 * Upsell: shows the Debug Pro tabs in Lite, each with a card explaining what Pro does.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Class Debug_This_Upsell
 *
 * Adds one tab per Debug Pro feature to the Debug This admin page through the same
 * `debug_this_admin_tabs` filter extensions use, and prints an upsell card as the tab's content.
 *
 * Debug Pro wins when it is active: the filter runs last, so a tab that Pro already registered is
 * left alone (only flagged `pro` so the sidebar can badge it), and the card is printed only for
 * tabs this class added itself. The License tab is never listed here: it only exists once Pro is
 * installed, and it is how the PRO badge goes away.
 */
class Debug_This_Upsell {

	/**
	 * Filter priority: after every other plugin had its say, so "is the tab taken?" is reliable.
	 *
	 * @var int
	 */
	const FILTER_PRIORITY = 99;

	/**
	 * Placeholder of the Debug Pro page. Replace it before release, or filter it with `debug_this_pro_url`.
	 *
	 * @var string
	 */
	const PRO_URL = '';

	/**
	 * Slugs of the tabs this class added during the current get_tabs() call (slug => true).
	 *
	 * Rebuilt on every run of the filter, because get_tabs() is called more than once per request
	 * and a plugin may register a tab in between.
	 *
	 * @var array<string,bool>
	 */
	private array $injected = [];

	/**
	 * Registers the filter, and the content callback of every Pro tab.
	 */
	public function __construct() {
		add_filter( 'debug_this_admin_tabs', [ $this, 'add_tabs' ], self::FILTER_PRIORITY );

		// Every upsell of a Lite tab is printed from here, after the tab's own content.
		add_action( 'debug_this_admin_after_tab', [ $this, 'render_after_tab' ] );

		// The tab content is an action named after the slug, so each Pro slug gets its own callback.
		foreach ( array_keys( self::get_tab_slugs() ) as $slug ) {
			add_action(
				'debug_this_admin_tab_' . $slug,
				function () use ( $slug ): void {
					$this->render_card( $slug );
				},
				self::FILTER_PRIORITY
			);
		}
	}

	/**
	 * Adds the Pro tabs nobody registered, and flags every Pro tab as `pro`.
	 *
	 * @param mixed $tabs Tabs registered so far.
	 *
	 * @return array
	 */
	public function add_tabs( $tabs ): array {
		// A faulty filter chain must not break the page: keep whatever array we were given.
		$tabs           = is_array( $tabs ) ? $tabs : [];
		$this->injected = [];

		foreach ( self::get_tab_slugs() as $slug => $tab ) {
			if ( isset( $tabs[ $slug ] ) && is_array( $tabs[ $slug ] ) ) {
				// Debug Pro registered the real tab. Flag it even when an older Pro did not, so it is badged.
				$tabs[ $slug ]['pro'] = true;

				continue;
			}

			$tabs[ $slug ]           = $tab + [ 'pro' => true ];
			$this->injected[ $slug ] = true;
		}

		return $tabs;
	}

	/**
	 * Prints the upsell card of a tab, unless Debug Pro printed the real screen.
	 *
	 * @param string $slug Slug of the tab being displayed.
	 *
	 * @return void
	 */
	public function render_card( string $slug ): void {
		// Only for tabs this class added: with Pro active the real content is printed and the card never is.
		if ( empty( $this->injected[ $slug ] ) || ! current_user_can( Debug_This_Admin::CAPABILITY ) ) {
			return;
		}

		$content = self::get_card_content( $slug );

		if ( empty( $content ) ) {
			return;
		}

		$incident = $this->get_requested_incident();
		?>
		<div class="debug-this-upsell max-w-2xl">
			<span class="inline-block rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold uppercase text-amber-800">
				<?php esc_html_e( 'PRO', 'debug-this' ); ?>
			</span>
			<h2 class="mt-3 text-xl font-semibold text-gray-900"><?php echo esc_html( $content['title'] ); ?></h2>
			<p class="mt-2 text-base text-gray-600"><?php echo esc_html( $content['intro'] ); ?></p>

			<?php if ( null !== $incident ) { ?>
				<div class="mt-4 rounded-lg border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900">
					<p class="m-0 font-semibold">
						<?php
						/* translators: %s: plugin or theme name (or "your site" when none was identified). */
						echo esc_html( sprintf( __( 'About the error in %s', 'debug-this' ), self::get_culprit_name( $incident ) ) );
						?>
					</p>
					<p class="m-0 mt-1"><?php echo esc_html( $content['incident'] ); ?></p>
				</div>
			<?php } ?>

			<ul class="mt-4 list-disc space-y-1 pl-5 text-gray-700">
				<?php foreach ( $content['points'] as $point ) { ?>
					<li><?php echo esc_html( $point ); ?></li>
				<?php } ?>
			</ul>

			<p class="mt-6">
				<?php self::render_coming_soon_button(); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Returns the Pro tabs shown in Lite: slug => tab data (label, priority, icon).
	 *
	 * The values match the ones Debug Pro registers for the same slugs.
	 *
	 * @return array<string,array{label:string,priority:int,icon:string}>
	 */
	public static function get_tab_slugs(): array {
		return [
			'ai-assistant' => [
				'label'    => __( 'AI Assistant', 'debug-this' ),
				'priority' => 33,
				'icon'     => 'dashicons-superhero-alt',
			],
			'recovery'     => [
				'label'    => __( 'Recovery', 'debug-this' ),
				'priority' => 35,
				'icon'     => 'dashicons-backup',
			],
		];
	}

	/**
	 * Returns the URL of the Debug Pro page.
	 *
	 * @return string
	 */
	public static function get_pro_url(): string {
		/**
		 * Filters the URL the upsell buttons point to.
		 *
		 * @param string $url Address of the Debug Pro page.
		 */
		$url = apply_filters( 'debug_this_pro_url', self::PRO_URL );

		return is_string( $url ) ? $url : self::PRO_URL;
	}

	/**
	 * Returns the texts of one upsell card.
	 *
	 * @param string $slug Slug of the tab.
	 *
	 * @return array{title:string,intro:string,incident:string,points:string[]}|array{} Empty for an unknown slug.
	 */
	protected static function get_card_content( string $slug ): array {
		switch ( $slug ) {
			case 'ai-assistant':
				return [
					'title'    => __( 'Find and fix problems with AI', 'debug-this' ),
					'intro'    => __( 'The AI Assistant looks at what is going wrong on your site and proposes a fix you can review before anything is saved. It runs on your own OpenAI or Anthropic API key: you pay the provider directly and stay in control of the model.', 'debug-this' ),
					'incident' => __( 'Debug Pro would analyse this error, explain the likely cause and propose a fix for the file, using the AI provider and API key you connect.', 'debug-this' ),
					'points'   => [
						__( 'Finds the likely cause from the error, the logs and your site setup.', 'debug-this' ),
						__( 'Shows the proposed fix side by side with your file, so you can edit it first.', 'debug-this' ),
						__( 'Masks passwords, keys and tokens before anything leaves your site.', 'debug-this' ),
						__( 'Backs up every file it changes, so a fix can be undone in one click.', 'debug-this' ),
						__( 'Choose OpenAI or Anthropic and pick a model from the live list.', 'debug-this' ),
						__( 'Add your own instructions to every request.', 'debug-this' ),
						__( 'The API key is stored encrypted.', 'debug-this' ),
					],
				];

			case 'recovery':
				return [
					'title'    => __( 'Get the site back online automatically', 'debug-this' ),
					'intro'    => __( 'When a plugin or theme crashes your site, Recovery switches it off for you, so visitors are back in seconds instead of hours.', 'debug-this' ),
					'incident' => __( 'Debug Pro would have switched this off automatically, and lets you switch it back on from here after a safety test.', 'debug-this' ),
					'points'   => [
						__( 'Deactivates the plugin that crashed the site, or falls back to a default theme.', 'debug-this' ),
						__( 'Stops after a few repeats, so it never switches the same thing off in a loop.', 'debug-this' ),
						__( 'Reactivates it with one click, and tests the site afterwards.', 'debug-this' ),
						__( 'Optional Autonomous WP: lets the AI fix an error without waiting for you, with a backup and a rollback.', 'debug-this' ),
					],
				];
		}

		return [];
	}

	/**
	 * Reads the incident the visitor came from (`incident` in the URL), when it exists.
	 *
	 * The id is a read-only view parameter: it only decides which words the card uses, and an
	 * invalid or pruned id simply gives the generic card.
	 *
	 * @return array<string,mixed>|null
	 */
	protected function get_requested_incident(): ?array {
		if ( ! isset( $_GET['incident'] ) || ! class_exists( 'Debug_This_Incident_Store' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return null;
		}

		// Ids are lowercase hex, 12 characters: anything else is dropped before the lookup.
		$id = preg_replace( '/[^a-f0-9]/', '', sanitize_text_field( wp_unslash( $_GET['incident'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( ! is_string( $id ) || 12 !== strlen( $id ) ) {
			return null;
		}

		return Debug_This_Incident_Store::get( $id );
	}

	/**
	 * Returns the name of the plugin or theme of an incident.
	 *
	 * @param array<string,mixed> $incident An incident.
	 *
	 * @return string
	 */
	protected static function get_culprit_name( array $incident ): string {
		if ( '' === (string) ( $incident['culprit_slug'] ?? '' ) ) {
			return __( 'your site', 'debug-this' );
		}

		return (string) ( '' !== (string) ( $incident['culprit_name'] ?? '' ) ? $incident['culprit_name'] : $incident['culprit_slug'] );
	}

	/**
	 * Prints the upsell that belongs under a Lite tab.
	 *
	 * Hooked to `debug_this_admin_after_tab`, which Debug_This_Admin fires at the end of every
	 * tab. Lite tabs never print upsells themselves: add a case here to upsell under another tab.
	 *
	 * @param mixed $current_tab Slug of the tab that was just displayed.
	 *
	 * @return void
	 */
	public function render_after_tab( $current_tab ): void {
		// Never show a sales pitch to someone who already has Pro, or to a user who cannot open the page.
		if ( Debug_This_Admin::is_pro_licensed() || ! current_user_can( Debug_This_Admin::CAPABILITY ) ) {
			return;
		}

		// Only the General tab has an upsell for now.
		if ( Debug_This_Admin::DEFAULT_TAB === $current_tab ) {
			$this->render_pro_overview();
		}
	}

	/**
	 * Prints the "what Debug Pro can do" card shown under the General tab.
	 *
	 * @return void
	 */
	protected function render_pro_overview(): void {
		?>
		<section class="mt-8 max-w-4xl rounded-lg border border-amber-200 bg-amber-50 p-6">
			<span class="inline-block rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold uppercase text-amber-800">
				<?php esc_html_e( 'PRO', 'debug-this' ); ?>
			</span>
			<h3 class="m-0 mt-3 text-lg font-semibold text-gray-900"><?php esc_html_e( 'Fix problems faster with Debug Pro', 'debug-this' ); ?></h3>
			<p class="mt-2 text-gray-700">
				<?php esc_html_e( 'Debug This finds the problem. Debug Pro helps you fix it, and can even keep your site online while you do.', 'debug-this' ); ?>
			</p>

			<ul class="mt-4 grid gap-3 p-0 sm:grid-cols-2" style="list-style:none;">
				<?php foreach ( self::get_pro_features() as $feature ) { ?>
					<li class="m-0 rounded-lg bg-white p-4">
						<span class="block font-semibold text-gray-900"><?php echo esc_html( $feature['title'] ); ?></span>
						<span class="mt-1 block text-gray-600"><?php echo esc_html( $feature['text'] ); ?></span>
					</li>
				<?php } ?>
			</ul>

			<p class="mt-6 mb-0">
				<?php self::render_coming_soon_button(); ?>
			</p>
		</section>
		<?php
	}

	/**
	 * Returns the Debug Pro features listed in the General tab upsell.
	 *
	 * @return array<int,array{title:string,text:string}>
	 */
	protected static function get_pro_features(): array {
		return [
			[
				'title' => __( 'AI Assistant', 'debug-this' ),
				'text'  => __( 'Explains the cause of an error and proposes a fix you review before anything is saved.', 'debug-this' ),
			],
			[
				'title' => __( 'Your own AI provider', 'debug-this' ),
				'text'  => __( 'Connect OpenAI or Anthropic with your own API key, stored encrypted. Secrets are masked before anything leaves your site.', 'debug-this' ),
			],
			[
				'title' => __( 'Automatic Recovery', 'debug-this' ),
				'text'  => __( 'Switches off the plugin or theme that crashed the site, so visitors are back in seconds. Reactivate it after a safety test.', 'debug-this' ),
			],
			[
				'title' => __( 'Autonomous WP', 'debug-this' ),
				'text'  => __( 'Optionally lets the AI fix an error without waiting for you, with a backup and a one-click rollback.', 'debug-this' ),
			],
		];
	}

	/**
	 * Prints the disabled "Get Debug Pro" button with a "Coming soon" label beside it.
	 *
	 * Debug Pro is not on sale yet, so the button is a real disabled <button> (not a link
	 * styled to look off): it cannot be clicked, focused or followed. To go on sale again,
	 * print the link to self::get_pro_url() here instead.
	 *
	 * @return void
	 */
	protected static function render_coming_soon_button(): void {
		?>
		<span class="inline-flex items-center gap-3">
			<button type="button" disabled aria-disabled="true" class="inline-block cursor-not-allowed rounded-lg border-0 bg-gray-200 px-5 py-2.5 text-sm font-medium text-gray-500">
				<?php esc_html_e( 'Get Debug Pro', 'debug-this' ); ?>
			</button>
			<span class="text-sm font-medium text-gray-600"><?php esc_html_e( 'Coming soon', 'debug-this' ); ?></span>
		</span>
		<?php
	}
}
