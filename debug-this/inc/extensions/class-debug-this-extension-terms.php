<?php
/**
 * Post terms extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists the terms attached to the current single post, grouped by taxonomy.
 */
class Debug_This_Extension_Terms extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'terms';
		$this->name        = esc_html__( 'Post Terms', 'debug-this' );
		$this->description = esc_html__( 'All terms for the current single post/page', 'debug-this' );
		$this->group       = 'Taxonomy';
	}

	/**
	 * Prints the post's terms for every taxonomy that has any.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		global $post;

		if ( ! is_singular() ) {
			return '<span class="error">' . esc_html__( 'This mode only works on single pages/posts.', 'debug-this' ) . '</span>';
		}

		$debug      = '';
		$taxonomies = get_taxonomies( '', 'names' );

		foreach ( $taxonomies as $taxonomy ) {
			$terms = wp_get_post_terms( $post->ID, $taxonomy );

			// Skip taxonomies the post has no terms in.
			if ( $terms ) {
				$debug .= "<h3 class='emphasize'>$taxonomy</h3>";
				$debug .= '<pre>';
				$debug .= '<ul>';
				foreach ( $terms as $term ) {
					$debug .= '<li>' . sprintf( esc_html__( 'Term ID #%s - %s - %s', 'debug-this' ), $term->term_id, $term->slug, $term->name ) . '</li>';
				}
				$debug .= '</ul>';
				$debug .= '</pre>';
			}
		}

		return $debug;
	}
}
