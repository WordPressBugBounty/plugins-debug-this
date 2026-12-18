<?php
/**
 * Runs when Debug This is deleted from the Plugins page.
 *
 * Data is only removed when the admin ticked "Delete all Debug This data" in the Uninstall tab.
 *
 * @package Debug_This
 */

// Only WordPress core sets this constant, so a direct request to the file does nothing.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	die();
}

// The rest of the plugin is not loaded here, so include just the cleanup class.
require_once __DIR__ . '/inc/admin/uninstall/class-debug-this-uninstall.php';

// The incidents table and the fatal-error drop-in are removed too, so their classes are included.
require_once __DIR__ . '/inc/incidents/class-debug-this-incident-database.php';
require_once __DIR__ . '/inc/incidents/class-debug-this-incident-dropin.php';

// Keep the data (backups hold wp-config.php copies) unless the admin explicitly asked to delete it.
if ( Debug_This_Uninstall::should_delete_data() ) {
	Debug_This_Uninstall::run();
}
