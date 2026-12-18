<?php
/**
 * Report groups: which groups of reports exist and which of them the user hid.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Owns the "hidden groups" setting of the Reports tab.
 *
 * The groups the user unchecked are stored (not the shown ones), so groups added by future
 * extensions are visible by default and a fresh install behaves exactly as before.
 *
 * Used by the front-end menu builder (`Debug_This`) and by the Reports tab, so neither has to reach
 * into the other.
 */
class Debug_This_Report_Groups {

	/**
	 * Option holding the groups the user unchecked in the Reports tab.
	 *
	 * Debug_This_Uninstall deletes it by this name.
	 *
	 * @var string
	 */
	const OPTION = 'debug_this_hidden_groups';

	/**
	 * Returns the groups the user chose to hide.
	 *
	 * Used on every front-end request that builds the menu, so it stays cheap and defensive.
	 *
	 * @return string[] Group names.
	 */
	public static function get_hidden(): array {
		$hidden = get_option( self::OPTION, [] );

		return is_array( $hidden ) ? array_map( 'strval', $hidden ) : [];
	}

	/**
	 * Lists every group of reports with its number of reports.
	 *
	 * Extensions are only loaded on the front end, so they are loaded here on demand.
	 * That way the list always matches what the front end can show.
	 *
	 * @return array<string,int> Group name => number of reports, sorted like the front-end menu.
	 */
	public static function get_known(): array {
		global $_debugger_extensions;

		// Registers every bundled extension (and any added by add-ons) once.
		if ( empty( $_debugger_extensions ) ) {
			include_once DEBUG_THIS_PATH . 'inc/extensions.php';
		}

		$groups = [];

		foreach ( (array) $_debugger_extensions as $id => $extension ) {
			// Same exclusions as the front-end menu: the help entry and the "Hide" group.
			if ( 'help' === $id || empty( $extension['group'] ) || 'Hide' === $extension['group'] ) {
				continue;
			}

			$group            = (string) $extension['group'];
			$groups[ $group ] = ( $groups[ $group ] ?? 0 ) + 1;
		}

		ksort( $groups );

		return $groups;
	}

	/**
	 * Stores which groups stay visible: every known group that was not checked becomes hidden.
	 *
	 * Only group names that really exist are kept, so posted junk never reaches the database.
	 *
	 * @param string[] $checked Group names the user left checked.
	 * @return void
	 */
	public static function save_visible( array $checked ): void {
		update_option( self::OPTION, array_values( array_diff( array_keys( self::get_known() ), $checked ) ) );
	}
}
