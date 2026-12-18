<?php
/**
 * Dynamic menus extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Lists the dynamic (admin-created) menus, their items and locations.
 */
class Debug_This_Extension_Menus_Dynamic extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'menus_dynamic';
		$this->name        = esc_html__( 'Dynamic Menus', 'debug-this' );
		$this->description = esc_html__( 'Dynamic Menus and Locations', 'debug-this' );
		$this->group       = 'Menus';
	}

	/**
	 * Prints menu locations and every menu with its items.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		$debug  = '<h3>' . esc_html__( 'Dynamic Menu Locations', 'debug-this' ) . '</h3>';
		$debug .= $this->printer( get_nav_menu_locations() );
		$debug .= '<h3>' . esc_html__( 'Dynamic Menus', 'debug-this' ) . '</h3>';

		// Attach the menu items to each menu object so they are printed together.
		$menus = wp_get_nav_menus( [ 'orderby' => 'name' ] );
		foreach ( $menus as $id => $menu ) {
			$menus[ $id ]->items = wp_get_nav_menu_items( $menu->term_id );
		}
		$debug .= $this->printer( $menus );

		return $debug;
	}
}
