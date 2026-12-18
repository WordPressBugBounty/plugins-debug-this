<?php
/**
 * Finds which part of the site (core, a plugin, a theme...) a file or a URL belongs to.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Class Debug_This_Component_Finder
 *
 * Plugins and themes are named by the incidents detector, the other places are told apart by
 * their folder. One instance is meant to serve a whole report: it remembers what it already
 * looked up, because reports ask about thousands of files that mostly share a few folders.
 *
 * A component is an array with "type" (plugin, mu-plugin, theme, core, other, php, external or
 * none), "name" (plugin, theme or host name, empty when it makes no sense) and "file" (absolute path,
 * empty when there is none).
 */
class Debug_This_Component_Finder {

	/**
	 * Components by file path.
	 *
	 * @var array<string,array>
	 */
	private $files = [];

	/**
	 * Plugin and theme folders already identified (normalized, with a trailing slash), so the
	 * detector, which reads the plugin header, runs once per plugin and not once per file.
	 *
	 * @var array<string,array>
	 */
	private $roots = [];

	/**
	 * Real, normalized folders (with a trailing slash) by the folder as given, so each is resolved once.
	 *
	 * @var array<string,string>
	 */
	private $dirs = [];

	/**
	 * Finds the component of a file.
	 *
	 * @param string $file Absolute path. An empty path is code built into PHP (internal classes and functions).
	 *
	 * @return array{type:string,name:string,file:string}
	 */
	public function from_file( string $file ): array {
		if ( '' === $file ) {
			return [
				'type' => 'php',
				'name' => '',
				'file' => '',
			];
		}

		if ( ! isset( $this->files[ $file ] ) ) {
			$this->files[ $file ] = $this->classify( $file ) + [ 'file' => $file ];
		}

		return $this->files[ $file ];
	}

	/**
	 * Finds the component of a script or style URL.
	 *
	 * @param string $url Absolute URL, protocol relative URL or path from the site root.
	 *
	 * @return array{type:string,name:string,file:string}
	 */
	public function from_url( string $url ): array {
		if ( '' === $url ) {
			return [
				'type' => 'none',
				'name' => '',
				'file' => '',
			];
		}

		$file = $this->url_to_path( $url );

		if ( '' !== $file ) {
			return $this->from_file( $file );
		}

		// Not served by this site: a CDN, an API, a font host...
		return [
			'type' => 'external',
			'name' => (string) wp_parse_url( $url, PHP_URL_HOST ),
			'file' => '',
		];
	}

	/**
	 * Turns a URL of this site into the path of the file it serves.
	 *
	 * @param string $url URL to convert.
	 *
	 * @return string Absolute path, or an empty string when the URL is not from this site.
	 */
	private function url_to_path( string $url ): string {
		$url = (string) strtok( $url, '?#' );

		// A path such as /wp-includes/js/jquery/jquery.js: WordPress resolves it against the site URL.
		if ( 0 === strpos( $url, '/' ) && 0 !== strpos( $url, '//' ) ) {
			$url = site_url( $url );
		}

		$bare = $this->without_scheme( $url );

		// wp-content first: it usually sits inside the site URL, and has its own folder on disk.
		$bases = [
			$this->without_scheme( content_url() ) => WP_CONTENT_DIR,
			$this->without_scheme( site_url() )    => untrailingslashit( ABSPATH ),
		];

		foreach ( $bases as $base => $dir ) {
			if ( 0 === strpos( $bare, trailingslashit( $base ) ) ) {
				return $dir . substr( $bare, strlen( $base ) );
			}
		}

		return '';
	}

	/**
	 * Removes "http:" / "https:" so http and https versions of a URL compare equal.
	 *
	 * @param string $url URL.
	 *
	 * @return string URL starting with "//".
	 */
	private function without_scheme( string $url ): string {
		return (string) preg_replace( '#^https?:#i', '', $url );
	}

	/**
	 * Classifies a file as plugin, must-use plugin, theme, core or other.
	 *
	 * @param string $file Absolute path.
	 *
	 * @return array{type:string,name:string}
	 */
	private function classify( string $file ): array {
		// The real path, like the detector uses: PHP reports real paths even when a folder is a symlink.
		$real = realpath( $file );
		$path = wp_normalize_path( false !== $real ? $real : $file );

		foreach ( $this->roots as $root => $component ) {
			if ( 0 === strpos( $path, $root ) ) {
				return $component;
			}
		}

		$found = Debug_This_Culprit_Detector::detect( $file );

		if ( '' !== $found['type'] ) {
			$component = [
				'type' => $found['type'],
				'name' => $found['name'],
			];

			// A single file plugin has no folder of its own to remember.
			if ( '' !== $found['root'] ) {
				$this->roots[ $this->real_dir( $found['root'] ) ] = $component;
			}

			return $component;
		}

		$name = basename( $path, '.php' );

		if ( $this->is_inside( $path, WPMU_PLUGIN_DIR ) ) {
			return [
				'type' => 'mu-plugin',
				'name' => $name,
			];
		}

		// Drop-ins and other files in wp-content (checked before core: wp-content usually sits inside ABSPATH).
		if ( $this->is_inside( $path, WP_CONTENT_DIR ) ) {
			return [
				'type' => 'other',
				'name' => $name,
			];
		}

		if ( $this->is_inside( $path, ABSPATH ) ) {
			return [
				'type' => 'core',
				'name' => '',
			];
		}

		return [
			'type' => 'other',
			'name' => $name,
		];
	}

	/**
	 * Tells whether a file is inside a folder.
	 *
	 * @param string $path Normalized file path.
	 * @param string $dir  Folder path.
	 *
	 * @return bool
	 */
	private function is_inside( string $path, string $dir ): bool {
		return 0 === strpos( $path, $this->real_dir( $dir ) );
	}

	/**
	 * Gets the real, normalized path of a folder, with a trailing slash.
	 *
	 * The answer is remembered: the same few folders are asked about for every file of a report.
	 *
	 * @param string $dir Folder path.
	 *
	 * @return string
	 */
	private function real_dir( string $dir ): string {
		if ( ! isset( $this->dirs[ $dir ] ) ) {
			$real = realpath( $dir );

			$this->dirs[ $dir ] = trailingslashit( wp_normalize_path( false !== $real ? $real : $dir ) );
		}

		return $this->dirs[ $dir ];
	}
}
