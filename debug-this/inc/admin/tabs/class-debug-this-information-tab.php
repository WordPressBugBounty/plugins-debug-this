<?php
/**
 * Site Info tab: a read-only summary of the site and server, with a PDF download.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Class Debug_This_Information_Tab
 *
 * Prints the WordPress, server, theme and plugin details as cards, and streams the same data as a PDF.
 * Extensions add sections or rows through the `debug_this_admin_information` filter; both the screen
 * and the PDF read the data from get_information(), so the file always matches what is displayed.
 */
class Debug_This_Information_Tab extends Debug_This_Tab {

	/**
	 * Slug of the tab.
	 *
	 * @var string
	 */
	const TAB_SLUG = 'information';

	/**
	 * On multisite the tab shows server details and network-wide data, so only super admins may use it.
	 *
	 * @var bool
	 */
	const SUPER_ADMIN_ONLY = true;

	/**
	 * Action name used by the "Download PDF" form (admin-post.php) and its nonce.
	 *
	 * @var string
	 */
	const PDF_ACTION = 'debug_this_download_site_info_pdf';

	/**
	 * Registers the tab, its content and the PDF handler.
	 */
	public function __construct() {
		parent::__construct();

		// The PDF is streamed from admin-post.php (logged-in users only, no nopriv hook).
		add_action( 'admin_post_' . self::PDF_ACTION, [ $this, 'handle_download_pdf' ] );
	}

	/**
	 * Returns the tab definition (label, order and icon).
	 *
	 * @return array{label:string,priority:int,icon:string}
	 */
	public static function get_definition(): array {
		return [
			'label'    => __( 'Site Info', 'debug-this' ),
			'priority' => 20,
			'icon'     => 'dashicons-info-outline',
		];
	}

	/**
	 * Prints the tab: the PDF button, then one card per section.
	 *
	 * @return void
	 */
	public function render(): void {
		?>
		<?php // A POST form (not a link) so the nonce is not exposed in the URL or browser history. ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::PDF_ACTION ); ?>" />
			<?php wp_nonce_field( self::PDF_ACTION ); ?>
			<?php submit_button( __( 'Download PDF', 'debug-this' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php

		// The sections are laid out as cards in a two-column grid (see .debug-this-info in the admin CSS).
		echo '<div class="debug-this-info">';

		// Every cell value is escaped on output, see the loop below.
		foreach ( self::get_information() as $section => $rows ) {
			// A section the filter left malformed would break the table, skip it.
			if ( ! is_array( $rows ) ) {
				continue;
			}
			?>
			<section class="debug-this-info__card">
				<h2><?php echo esc_html( $section ); ?></h2>
				<table class="widefat striped">
					<tbody>
						<?php foreach ( $rows as $label => $value ) { ?>
							<tr>
								<th scope="row"><?php echo esc_html( $label ); ?></th>
								<td>
									<?php
									if ( is_array( $value ) ) {
										// Lists (active plugins) are printed one item per line.
										foreach ( $value as $item ) {
											echo esc_html( $item ) . '<br />';
										}
									} else {
										echo esc_html( $value );
									}
									?>
								</td>
							</tr>
						<?php } ?>
					</tbody>
				</table>
			</section>
			<?php
		}

		echo '</div>';
	}

	/**
	 * Streams the tab as a PDF download (admin-post.php handler).
	 *
	 * Uses the same data as the tab (get_information()), so the file always matches the screen and
	 * includes rows added through the `debug_this_admin_information` filter.
	 *
	 * @return void
	 */
	public function handle_download_pdf(): void {
		// Capability first, then the nonce: the report holds server details, so both must pass.
		$this->authorize( self::PDF_ACTION );

		$report = new Debug_This_Pdf_Report();
		$report->add_title(
			__( 'Debug This - Site information', 'debug-this' ),
			[
				get_bloginfo( 'name' ) . ' (' . get_option( 'home' ) . ')',
				/* translators: %s: date and time the report was generated. */
				sprintf( __( 'Generated: %s', 'debug-this' ), wp_date( 'Y-m-d H:i:s T' ) ),
			]
		);

		// Same sections and rows as the tab; the report class drops anything that is not text.
		foreach ( self::get_information() as $section => $rows ) {
			if ( ! is_array( $rows ) ) {
				continue;
			}

			$report->add_heading( (string) $section );

			foreach ( $rows as $label => $value ) {
				$report->add_row( (string) $label, $value );
			}
		}

		$pdf = $report->render();

		// Drop anything already buffered (stray notices), it would corrupt the binary file.
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		// Date-only file name: the site name is not used, so no user-controlled text reaches the header.
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="debug-this-site-info-' . gmdate( 'Ymd' ) . '.pdf"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		header( 'X-Content-Type-Options: nosniff' );

		// Binary PDF data, not HTML: escaping would corrupt it.
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Collects the site and server details shown in the tab and in the PDF.
	 *
	 * @return array<string,array<string,string|string[]>> Section title => label => value.
	 */
	private static function get_information(): array {
		global $wpdb;

		// get_plugins() lives in an admin-only file, make sure it is loaded.
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$theme       = wp_get_theme();
		$parent      = $theme->parent();
		$yes         = __( 'Yes', 'debug-this' );
		$no          = __( 'No', 'debug-this' );
		$not_defined = __( 'Not defined', 'debug-this' );

		// Active plugins as "Name (version)", network active ones included by is_plugin_active().
		$plugins = [];
		foreach ( get_plugins() as $file => $data ) {
			if ( is_plugin_active( $file ) ) {
				$plugins[] = $data['Name'] . ' (' . $data['Version'] . ')';
			}
		}

		$information = [
			__( 'WordPress', 'debug-this' ) => [
				__( 'WordPress version', 'debug-this' )   => get_bloginfo( 'version' ),
				__( 'Site URL', 'debug-this' )            => get_option( 'siteurl' ),
				__( 'Home URL', 'debug-this' )            => get_option( 'home' ),
				__( 'Multisite', 'debug-this' )           => is_multisite() ? $yes : $no,
				__( 'Language', 'debug-this' )            => get_locale(),
				__( 'Timezone', 'debug-this' )            => function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : (string) get_option( 'timezone_string' ),
				__( 'HTTPS', 'debug-this' )               => is_ssl() ? $yes : $no,
				__( 'WP_DEBUG', 'debug-this' )            => defined( 'WP_DEBUG' ) ? ( WP_DEBUG ? $yes : $no ) : $not_defined,
				__( 'WP_MEMORY_LIMIT', 'debug-this' )     => defined( 'WP_MEMORY_LIMIT' ) ? (string) WP_MEMORY_LIMIT : $not_defined,
				__( 'External object cache', 'debug-this' ) => wp_using_ext_object_cache() ? $yes : $no,
				__( 'Permalink structure', 'debug-this' ) => (string) get_option( 'permalink_structure' ),
			],
			__( 'Server', 'debug-this' )    => [
				__( 'PHP version', 'debug-this' )         => PHP_VERSION,
				__( 'Database version', 'debug-this' )    => (string) $wpdb->db_version(),
				__( 'Web server', 'debug-this' )          => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '',
				__( 'PHP memory limit', 'debug-this' )    => (string) ini_get( 'memory_limit' ),
				__( 'Max execution time', 'debug-this' )  => (string) ini_get( 'max_execution_time' ),
				__( 'Max input vars', 'debug-this' )      => (string) ini_get( 'max_input_vars' ),
				__( 'Post max size', 'debug-this' )       => (string) ini_get( 'post_max_size' ),
				__( 'Upload max filesize', 'debug-this' ) => (string) ini_get( 'upload_max_filesize' ),
				__( 'Max file uploads', 'debug-this' )    => (string) ini_get( 'max_file_uploads' ),
			],
			__( 'Theme', 'debug-this' )     => [
				__( 'Active theme', 'debug-this' ) => $theme->get( 'Name' ) . ' (' . $theme->get( 'Version' ) . ')',
				__( 'Parent theme', 'debug-this' ) => $parent ? $parent->get( 'Name' ) . ' (' . $parent->get( 'Version' ) . ')' : '—',
			],
			__( 'Plugins', 'debug-this' )   => [
				__( 'Active plugins', 'debug-this' )   => $plugins,
				__( 'Must-use plugins', 'debug-this' ) => (string) count( get_mu_plugins() ),
			],
		];

		/**
		 * Filters the details listed in the Information tab.
		 *
		 * Extensions can add sections or rows. Values are escaped on output.
		 *
		 * @param array $information Section title => label => string|string[] value.
		 */
		$filtered = apply_filters( 'debug_this_admin_information', $information );

		// Fall back to our own data if a callback returned something unusable.
		return is_array( $filtered ) ? $filtered : $information;
	}
}
