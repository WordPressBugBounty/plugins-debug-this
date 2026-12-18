<?php
/**
 * General tab: what Debug This does and how to use it.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Class Debug_This_General_Tab
 *
 * The default tab of the admin page. It is a read-only welcome screen: a short intro, the quick start
 * steps and one card per Lite feature, each linking to the real tab so the list never goes stale.
 * Upsells are not printed here: Debug_This_Upsell adds them through the `debug_this_admin_after_tab` action.
 */
class Debug_This_General_Tab extends Debug_This_Tab {

	/**
	 * Slug of the tab. It is the page's default tab, so it is read from the admin class.
	 *
	 * @var string
	 */
	const TAB_SLUG = Debug_This_Admin::DEFAULT_TAB;

	/**
	 * Returns the tab definition (label, order and icon).
	 *
	 * Public and static because the admin class falls back to it when a filter removed the default tab.
	 *
	 * @return array{label:string,priority:int,icon:string}
	 */
	public static function get_definition(): array {
		return [
			'label'    => __( 'General', 'debug-this' ),
			'priority' => 10,
			'icon'     => 'dashicons-admin-home',
		];
	}

	/**
	 * Prints the tab: intro, quick start and the Lite feature cards.
	 *
	 * @return void
	 */
	public function render(): void {
		?>
		<div class="max-w-4xl space-y-8">

			<?php // Intro: one short paragraph, no marketing. ?>
			<section>
				<h2 class="m-0 text-xl font-semibold text-gray-900"><?php esc_html_e( 'Welcome to Debug This', 'debug-this' ); ?></h2>
				<p class="mt-2 text-base text-gray-600">
					<?php esc_html_e( 'See what WordPress is doing behind the page you are looking at, catch fatal errors as they happen, and edit the files that usually break a site, safely and without leaving the dashboard.', 'debug-this' ); ?>
				</p>
			</section>

			<?php // Quick start: how to reach the front-end debug window. ?>
			<section>
				<h3 class="m-0 text-base font-semibold text-gray-900"><?php esc_html_e( 'Quick start', 'debug-this' ); ?></h3>
				<ol class="mt-2 list-decimal space-y-1 pl-5 text-gray-700">
					<li><?php esc_html_e( 'Visit your site while logged in as an administrator.', 'debug-this' ); ?></li>
					<li><?php esc_html_e( 'Open the "Debug This" menu in the admin bar and pick a report.', 'debug-this' ); ?></li>
					<li><?php esc_html_e( 'The report opens in a window docked to the page. Switch reports from its sidebar, or hold Ctrl / Cmd while clicking to open one as a full page.', 'debug-this' ); ?></li>
				</ol>
			</section>

			<?php // What Lite includes: each card links to its tab. ?>
			<section>
				<h3 class="m-0 text-base font-semibold text-gray-900"><?php esc_html_e( 'What is included', 'debug-this' ); ?></h3>
				<div class="mt-3 grid gap-4 sm:grid-cols-2">
					<?php foreach ( self::get_features() as $slug => $feature ) { ?>
						<a href="<?php echo esc_url( Debug_This_Admin::get_tab_url( $slug ) ); ?>" class="block rounded-lg border border-gray-200 bg-white p-4 no-underline shadow-sm hover:border-blue-200">
							<span class="block font-semibold text-gray-900"><?php echo esc_html( $feature['title'] ); ?></span>
							<span class="mt-1 block text-gray-600"><?php echo esc_html( $feature['text'] ); ?></span>
						</a>
					<?php } ?>
				</div>
			</section>

			<?php // Access note. ?>
			<p class="text-gray-500">
				<?php esc_html_e( 'Only administrators can see the reports and this page. Visitors never see anything.', 'debug-this' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Returns the Lite features shown on the tab, keyed by the slug of the tab they open.
	 *
	 * @return array<string,array{title:string,text:string}>
	 */
	protected static function get_features(): array {
		return [
			'reports'        => [
				'title' => __( 'Reports', 'debug-this' ),
				'text'  => __( 'Sixty reports on queries, hooks, templates, scripts, cron jobs and more. Choose which groups appear in the admin bar.', 'debug-this' ),
			],
			'information'    => [
				'title' => __( 'Site Info', 'debug-this' ),
				'text'  => __( 'Versions, limits, theme and plugins in one place, with a PDF download to send to support.', 'debug-this' ),
			],
			'incidents'      => [
				'title' => __( 'Incidents', 'debug-this' ),
				'text'  => __( 'Fatal errors are caught and listed with the plugin or theme that caused them, and you can be notified by e-mail.', 'debug-this' ),
			],
			'configurations' => [
				'title' => __( 'Configurations', 'debug-this' ),
				'text'  => __( 'Edit wp-config.php, .htaccess and PHP settings from a form. The site is checked after every save.', 'debug-this' ),
			],
			'backups'        => [
				'title' => __( 'Backups', 'debug-this' ),
				'text'  => __( 'Every file Debug This changes is backed up first. Restore or download any version.', 'debug-this' ),
			],
		];
	}
}
