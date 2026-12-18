<?php
/**
 * Context extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists the conditional tags that are true for the current request.
 */
class Debug_This_Extension_Context extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'context';
		$this->name        = esc_html__( 'Context', 'debug-this' );
		$this->description = esc_html__( 'Conditional Context Tags', 'debug-this' );
		$this->group       = 'Query';
	}

	/**
	 * Prints every conditional flag of $wp_query that is truthy.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		global $wp_query;

		$conditionals = [
			'is_single',
			'is_preview',
			'is_page',
			'is_archive',
			'is_date',
			'is_year',
			'is_month',
			'is_day',
			'is_time',
			'is_author',
			'is_category',
			'is_tag',
			'is_tax',
			'is_search',
			'is_feed',
			'is_comment_feed',
			'is_trackback',
			'is_home',
			'is_404',
			'is_embed',
			'is_paged',
			'is_admin',
			'is_attachment',
			'is_singular',
			'is_robots',
			'is_posts_page',
			'is_post_type_archive',
		];

		// Only list the flags that are currently true.
		$debug = '<pre><ul>';
		foreach ( $conditionals as $conditional ) {
			if ( $wp_query->$conditional ) {
				$debug .= "<li>$conditional</li>";
			}
		}
		$debug .= '</ul></pre>';

		// Let other code add or alter context information.
		return apply_filters( 'debug_context', $debug );
	}
}
