<?php
/**
 * Attachments extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists the attachments of the current post.
 */
class Debug_This_Extension_Attachments extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'attachments';
		$this->name        = esc_html__( 'Attachments', 'debug-this' );
		$this->description = esc_html__( 'List of post attachments', 'debug-this' );
		$this->group       = 'Media';
	}

	/**
	 * Prints ID, mime type, URL and description for each attachment.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		global $post;

		$debug = '';

		// Fetch every attachment whose parent is the current post.
		$args        = [
			'post_type'      => 'attachment',
			'post_parent'    => $post->ID,
			'posts_per_page' => -1,
		];
		$attachments = get_children( $args );

		if ( $attachments ) {
			foreach ( $attachments as $attachment ) {
				// Titles, URLs and descriptions are written by authors and editors: every value is escaped.
				$title  = $attachment->post_title ? esc_html( $attachment->post_title ) : esc_html__( 'No Title', 'debug-this' );
				$debug .= "<h3 class='emphasize'>" . $title . '</h3>';
				$debug .= '<pre>';
				$debug .= '<ul>';
				$debug .= '<li>' . sprintf( esc_html__( 'ID: %s', 'debug-this' ), (int) $attachment->ID ) . '</li>';
				$debug .= '<li>' . sprintf( esc_html__( 'Mime Type: %s', 'debug-this' ), esc_html( $attachment->post_mime_type ) ) . '</li>';
				$url    = wp_get_attachment_url( $attachment->ID );
				$debug .= '<li>' . esc_html__( 'URL: ', 'debug-this' ) . '<a href="' . esc_url( $url ) . '">' . esc_html( (string) $url ) . '</a></li>';
				if ( $attachment->post_content ) {
					$debug .= '<li>' . sprintf( esc_html__( 'Description: %s', 'debug-this' ), esc_html( $attachment->post_content ) ) . '</li>';
				}
				$debug .= '</ul>';
				$debug .= '</pre>';
			}
		} else {
			$debug = esc_html__( 'No attachments found.', 'debug-this' );
		}

		return $debug;
	}
}
