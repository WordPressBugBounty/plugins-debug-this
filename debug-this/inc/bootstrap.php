<?php
/**
 * Loads every class file of the plugin, in dependency order.
 *
 * There is no autoloader, so the order of the list below matters: a file must come after the files it depends on.
 * A new class file must be added here. Paths are relative to the plugin root.
 *
 * @package Debug_This
 */

defined( 'ABSPATH' ) || die();

// Wrapped in a closure so the loop variables do not leak into the global scope of the including file.
( static function () {
	$files = [
		// Public functions first: the add-on API and the file helpers have no dependencies.
		'inc/functions.php',

		// Which report groups appear in the admin bar (read by the front-end controller and the Reports tab).
		'inc/class-debug-this-report-groups.php',

		// The front-end controller; it only needs the other classes at runtime, not at load time.
		'inc/class-debug-this.php',
		'inc/class-debug-this-loopback-payload.php', // Data block of the signed loopback fetch; used by the controller above at runtime.
		'inc/class-debug-this-loopback-fetcher.php', // Sends the loopback request; used by the controller above at runtime.
		'inc/class-debug-this-secret-masker.php', // Hides secret values in the reports; reads the redactor's pattern at runtime (loaded below).

		// Front-end (in-page debug window) and admin (Tools > Debug This) functionality.
		'public/class-debug-this-layout.php',
		'public/class-debug-this-public.php',
		'public/class-debug-this-renderer.php',
		'inc/admin/pdf-report/class-debug-this-pdf-report.php',
		'inc/admin/class-debug-this-admin.php',

		// The Lite tabs that need nothing else: General, Site Info (needs the PDF report above) and Reports.
		'inc/admin/tabs/class-debug-this-tab.php', // Parent of every tab: must precede them.
		'inc/admin/tabs/class-debug-this-general-tab.php',
		'inc/admin/tabs/class-debug-this-information-tab.php',
		'inc/admin/tabs/class-debug-this-reports-tab.php',

		// Encryption at rest: used by the versions store, the incident store and add-ons (see docs/hooks.md).
		'inc/security/class-debug-this-cipher-secrets.php', // Must precede every cipher.
		'inc/security/class-debug-this-field-cipher.php',
		'inc/security/class-debug-this-version-cipher.php',

		// Configurations and Backups: file services first (dependencies before dependents), then the editors and the tabs.
		'inc/files/class-debug-this-protected-files.php', // Decides which stored copies are encrypted; used by the versions store.
		'inc/files/class-debug-this-versions-store.php',
		'inc/files/class-debug-this-file-guard.php',
		'inc/files/class-debug-this-filesystem.php',
		'inc/files/class-debug-this-site-verifier.php',
		'inc/files/class-debug-this-option-lock.php', // Must precede the file versions service.
		'inc/files/class-debug-this-save-result.php',
		'inc/files/class-debug-this-save-options.php', // Built by the file versions service on every save, so it must precede it.
		'inc/files/class-debug-this-file-versions.php',
		'inc/config/class-debug-this-wpconfig-editor.php',
		'inc/config/class-debug-this-line-editor.php',
		'inc/config/class-debug-this-htaccess-editor.php',
		'inc/config/class-debug-this-ini-editor.php',
		'inc/config/class-debug-this-config-settings.php',
		'inc/admin/tabs/class-debug-this-configurations-tab.php',
		'inc/admin/tabs/class-debug-this-backups-tab.php',
		'inc/admin/uninstall/class-debug-this-uninstall.php',

		// Incidents: detection, storage and e-mail (dependencies first), then the tab and the upsell cards of the Pro tabs.
		'inc/incidents/class-debug-this-incident-database.php',
		'inc/incidents/class-debug-this-incident-proposal-codec.php', // Used by the store's payload methods.
		'inc/incidents/class-debug-this-incident-store.php',
		'inc/incidents/class-debug-this-incident-labels.php',
		'inc/incidents/class-debug-this-incident-redactor.php',
		'inc/incidents/class-debug-this-culprit-detector.php',
		'inc/incidents/class-debug-this-incident-settings.php',
		'inc/incidents/class-debug-this-incident-recorder.php',
		'inc/incidents/class-debug-this-incident-dropin.php',
		'inc/incidents/class-debug-this-incident-mailer.php',
		'inc/incidents/class-debug-this-incident-notice.php',
		'inc/incidents/class-debug-this-incidents.php',
		'inc/admin/tabs/class-debug-this-incidents-tab.php',
		'inc/admin/upsell/class-debug-this-upsell.php',
	];

	foreach ( $files as $file ) {
		require_once DEBUG_THIS_PATH . $file;
	}
} )();
