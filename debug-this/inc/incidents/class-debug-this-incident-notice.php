<?php
/**
 * Admin notice about caught fatal errors.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Class Debug_This_Incident_Notice
 *
 * One summary notice on every admin screen until someone dismisses it. It reads a single
 * autoloaded option, so it adds no query, and it is only built for users who can manage options.
 */
class Debug_This_Incident_Notice {

	/**
	 * Action name of the dismiss link (admin-post).
	 *
	 * @var string
	 */
	const DISMISS_ACTION = 'debug_this_dismiss_incident_notice';

	/**
	 * Registers the notice and the dismiss handler.
	 *
	 * @return void
	 */
	public function __construct() {
		add_action( 'admin_notices', [ $this, 'render' ] );
		add_action( 'admin_post_' . self::DISMISS_ACTION, [ $this, 'handle_dismiss' ] );
	}

	/**
	 * Prints the notice.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! $this->is_allowed() ) {
			return;
		}

		$state = Debug_This_Incident_Store::notice_state();

		if ( $state['count'] < 1 ) {
			return;
		}

		$review  = Debug_This_Admin::get_tab_url( 'incidents' );
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::DISMISS_ACTION ), self::DISMISS_ACTION );
		$time    = wp_date( get_option( 'time_format' ), $state['time'] );

		if ( $state['count'] > 1 ) {
			/* translators: %d: number of fatal errors. */
			$text = sprintf( _n( '%d fatal error was caught since you last looked.', '%d fatal errors were caught since you last looked.', $state['count'], 'debug-this' ), $state['count'] );
		} elseif ( 'deactivated' === $state['action'] ) {
			/* translators: 1: plugin name, 2: time. */
			$text = sprintf( __( 'A fatal error in %1$s caused a 500 at %2$s. The plugin was deactivated automatically and your site is back online.', 'debug-this' ), $state['culprit'], $time );
		} elseif ( 'theme_switched' === $state['action'] ) {
			/* translators: 1: theme name, 2: time. */
			$text = sprintf( __( 'A fatal error in %1$s caused a 500 at %2$s. The theme was replaced by a default theme and your site is back online.', 'debug-this' ), $state['culprit'], $time );
		} else {
			/* translators: %s: time. */
			$text = sprintf( __( 'A fatal error caused a 500 at %s. Nothing was changed on your site.', 'debug-this' ), $time );
		}

		printf(
			'<div class="notice notice-error"><p><strong>%1$s</strong> %2$s</p><p><a href="%3$s">%4$s</a> &nbsp;|&nbsp; <a href="%5$s">%6$s</a></p></div>',
			esc_html__( 'Debug This:', 'debug-this' ),
			esc_html( $text ),
			esc_url( $review ),
			esc_html__( 'Review', 'debug-this' ),
			esc_url( $dismiss ),
			esc_html__( 'Dismiss', 'debug-this' )
		);
	}

	/**
	 * Dismisses the notice for everyone and goes back.
	 *
	 * @return void
	 */
	public function handle_dismiss(): void {
		if ( ! $this->is_allowed() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'debug-this' ), '', [ 'response' => 403 ] );
		}

		check_admin_referer( self::DISMISS_ACTION );

		Debug_This_Incident_Store::clear_notice();

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * Tells whether the current user may see and dismiss the notice.
	 *
	 * Same rule as the Incidents tab: the capability, plus super admin on multisite.
	 *
	 * @return bool
	 */
	private function is_allowed(): bool {
		return current_user_can( 'manage_options' ) && ( ! is_multisite() || is_super_admin() );
	}
}
