<?php
/**
 * Plugin Name:             Debug This
 * Description:             Debug any WordPress page in one click, edit wp-config.php and .htaccess with automatic backups and rollback, and get e-mailed when a fatal error happens.
 * Version:                 1.0.2
 * Author:                  Razvan Aldea
 * Author URI:              https://profiles.wordpress.org/raldea89/
 * Requires:                5.2 or higher
 * License:                 GPLv3 or later
 * License URI:             http://www.gnu.org/licenses/gpl-3.0.html
 * Requires PHP:            8.1
 * Tested up to:            7.2
 *
 * Copyright 2012-2019        Brian Fegter        brian@fegter.com
 * Copyright 2012-2019        Chris Dillon        chris@strongplugins.com
 * Copyright 2019-2020        MachoThemes        office@machothemes.com
 * Copyright 2019-2023        WPChill            heyyy@wpchill.com
 * Copyright 2023             Razvan Aldea       razvan.aldea89@yahoo.ro
 *
 * Original Plugin URI:     https://strongplugins.com/plugins/debug-this
 * Original Author URI:     https://strongplugins.com
 * Original Author:         https://profiles.wordpress.org/cdillon27/
 *
 * NOTE:
 * Chris Dillon transferred ownership rights on: 01/20/2019 06:58:54 PM when ownership was handed over to MachoThemes
 * The MachoThemes ownership period started on: 01/20/2019 06:58:55 PM
 * SVN commit proof of ownership transferral: https://plugins.trac.wordpress.org/changeset/2015928/debug-this
 *
 * MachoThemes transferred ownership to WPChill on 5th of November, 2020.
 * WPChill transferred ownership to Razvan Aldea on 28th of October 2023.
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License, version 3, as
 * published by the Free Software Foundation.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA  02110-1301  USA
 *
 * @package Debug_This
 */

defined( 'ABSPATH' ) || die();

// Version constant so add-ons (for example Debug Pro) can check they are talking to a compatible lite.
if ( ! defined( 'DEBUG_THIS_VERSION' ) ) {
	define( 'DEBUG_THIS_VERSION', '1.0.2' );
}

// Absolute path and URL of the plugin folder, both with a trailing slash. Every file builds its paths from these,
// so none has to count directory levels with dirname() or call plugins_url().
if ( ! defined( 'DEBUG_THIS_PATH' ) ) {
	define( 'DEBUG_THIS_PATH', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'DEBUG_THIS_URL' ) ) {
	define( 'DEBUG_THIS_URL', plugin_dir_url( __FILE__ ) );
}

// Signals that lite is loaded. Fired on plugins_loaded, after every plugin file has been included.
add_action(
	'plugins_loaded',
	static function () {
		/**
		 * Fires once Debug This has loaded and its public functions and constants are available.
		 */
		do_action( 'debug_this_loaded' );
	}
);

// Loads every class file of the plugin in dependency order (see inc/bootstrap.php).
require_once DEBUG_THIS_PATH . 'inc/bootstrap.php';

// The table and the drop-in are created on activation and removed (drop-in only) on deactivation.
register_activation_hook( __FILE__, [ 'Debug_This_Incidents', 'activate' ] );
register_deactivation_hook( __FILE__, [ 'Debug_This_Incidents', 'deactivate' ] );

add_action( 'init', 'debug_this_init', 0 );

/**
 * Boots the plugin on init.
 *
 * Incident detection runs on every request because a fatal can happen anywhere. The admin page and its
 * tabs are created on the admin side only.
 *
 * @return void
 */
function debug_this_init() {
	new Debug_This();

	// Incident detection runs on every request (a fatal can happen anywhere); it only writes when one happens.
	new Debug_This_Incidents();

	// Tools > Debug This admin page (admin side only).
	if ( is_admin() ) {
		new Debug_This_Admin();

		// Every tab hooks itself into the admin page through its tab filter and action. Upsell comes right after
		// the real tabs so its cards only appear for the Pro tabs nobody else registered; Uninstall is the opt-in
		// "delete all data when the plugin is deleted" tab (the cleanup itself runs from uninstall.php).
		foreach (
			[
				Debug_This_General_Tab::class,
				Debug_This_Information_Tab::class,
				Debug_This_Reports_Tab::class,
				Debug_This_Configurations_Tab::class,
				Debug_This_Backups_Tab::class,
				Debug_This_Incidents_Tab::class,
				Debug_This_Upsell::class,
				Debug_This_Uninstall::class,
			] as $tab_class
		) {
			new $tab_class();
		}

		// Creates/upgrades the file versions table; a single cached option read once it is current.
		add_action( 'admin_init', [ 'Debug_This_Versions_Store', 'maybe_install' ] );
	}
}
