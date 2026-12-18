<?php
/**
 * Blog info extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Shows every key/value available through get_bloginfo().
 */
class Debug_This_Extension_Bloginfo extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'bloginfo';
		$this->name        = esc_html__( 'Blog Info', 'debug-this' );
		$this->description = esc_html__( 'Key/Values for get_bloginfo() or bloginfo()', 'debug-this' );
	}

	/**
	 * Prints all get_bloginfo() values.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		$bloginfo = [];

		// Query each supported key so the output shows the value per key.
		foreach ( $this->get_keys() as $key ) {
			$bloginfo[ $key ] = get_bloginfo( $key );
		}

		return $this->printer( $bloginfo );
	}

	/**
	 * Keys supported by get_bloginfo().
	 *
	 * @return string[]
	 */
	private function get_keys() {
		return [
			'name',
			'description',
			'wpurl',
			'url',
			'admin_email',
			'charset',
			'version',
			'html_type',
			'language',
			'stylesheet_url',
			'stylesheet_directory',
			'template_url',
			'template_directory',
			'pingback_url',
			'atom_url',
			'rdf_url',
			'rss_url',
			'rss2_url',
			'comments_atom_url',
			'comments_rss2_url',
		];
	}
}
