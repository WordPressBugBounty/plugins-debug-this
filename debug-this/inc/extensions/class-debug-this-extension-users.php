<?php
/**
 * All users extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists all users with their data.
 */
class Debug_This_Extension_Users extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'users';
		$this->name        = esc_html__( 'All Users', 'debug-this' );
		$this->description = esc_html__( 'List of all users', 'debug-this' );
		$this->group       = 'Users';
	}

	/**
	 * Prints each user under a heading with their login.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		$debug = '';

		foreach ( get_users() as $user ) {
			// Older WP versions expose user_login directly, newer ones through ->data.
			$login  = property_exists( $user, 'data' ) ? $user->data->user_login : $user->user_login;
			$debug .= '<h3 class="emphasize">' . esc_html( $login ) . '</h3>';
			$debug .= $this->printer( $user );
		}

		return $debug;
	}
}
