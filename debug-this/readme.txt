=== Debug This ===
Tags: debug, debugger, fatal error, recovery, auto recovery
Contributors: raldea89
Tested up to: 7.2
Requires at least: 5.2
Stable Tag: 1.0.2
Requires PHP: 8.1
License: GPLv3 or later

See what is happening inside any WordPress page with 60+ reports, edit wp-config.php and .htaccess with backups and rollback, and get e-mailed when a plugin or theme causes a fatal error.

== Description ==

For admins, developers, and support staff, **Debug This** shows what is going on inside your WordPress site. It does three things:

1. **Debug reports** - more than sixty reports about the page you are viewing (query, template, hooks, enqueued assets, rewrite rules, cron, cache, PHP and server details and more), opened from the admin bar in a window on the same page.
2. **Fatal-error catcher** - when a plugin or theme crashes the site, the error is recorded with the likely culprit, listed under Incidents and e-mailed to you.
3. **Safe file editor** - change `wp-config.php` constants, `.htaccess` and PHP settings from a form. Every save is backed up, the site is checked before and after, and a bad change is rolled back automatically.

It also gives you a Site Info page (with a PDF to send to support) and a Backups page to restore or download any earlier version of a file it changed.

**Debug reports, from the front-end admin bar**

* *The current WP_Query object*
* Blog info and options
* Embed providers
* Files in rendered HTML (CSS, images, JavaScript)
* Filters and actions
* Images sizes
* Globals and constants
* Menus
* Object cache stats
* Plugins, must-use plugins, and dropins
* Rewrite rules
* Queries
* PHP and server information
* Post attachments
* Post types
* Scripts and styles enqueued
* Shortcodes
* Sidebars and widgets
* Taxonomies and terms
* Themes
* Users
* WP cron schedules and jobs
* WP debug log

**Debug This** helps you save time and effort when trying to figure out what's going on. Instead of hardcoding debug snippets or writing complex unit
tests for small functionality, you can simply bring to the surface what you need right from the admin bar.

**New in 1.0**

* **In-page debug window** - pick a report from the admin bar and it opens in a resizable, dark window docked at the bottom of the current page. No page change, so you keep your place.
* **Left panel** - switch between all reports inside the window, with a filter box to find one fast.
* **Readable tables** - data is shown as ordered tables instead of raw `print_r` / Kint dumps: sort by any column, filter rows, and expand or collapse nested values.
* **Tools > Debug This** - a new admin page with everything below.
* **Incidents** - fatal errors are caught, stored and listed with the plugin or theme that caused them. You get an e-mail and an admin notice when your site breaks.
* **Site Info** - versions, limits, theme and plugins in one place, with a PDF download to send to support.
* **Configurations** - edit `wp-config.php` constants, `.htaccess` and PHP settings from a form. The site is checked before and after every save, and a bad change is rolled back automatically.
* **Backups** - every file Debug This changes is backed up first. Restore or download any version.
* Hold Ctrl / Cmd while clicking a report (or use "Open as full page") to open it as a regular page.

For example, when viewing a single post, you can see:

* a list of post attachments,
* which menus and sidebars are being displayed,
* the post type, post fields, and meta data,
* the current query variables and query string,
* the rewrite rules applied,
* the author,
* the terms,
* and much more.

**Debug This never changes your site because of an error.** It records what happened and tells you. Fixing it is up to you, or to the optional add-on below.

= Go further with Debug Pro =

Debug This finds the problem. **Debug Pro** is a separate, paid add-on that helps you fix it, and can keep your site online while you do. It plugs into the Debug This admin page, so everything stays in one place.

* **AI Assistant** - explains the likely cause of a PHP error or a slow page and proposes a fix. You see the change side by side with your file and can edit it before anything is saved.
* **Your own AI provider** - connect OpenAI or Anthropic with your own API key (stored encrypted). You pay the provider directly and choose the model. Passwords, keys and tokens are masked before anything leaves your site.
* **Automatic Recovery** - when a plugin or theme crashes the site, it is switched off for you (or the site falls back to a default theme), so visitors are back in seconds instead of hours. Reactivate it with one click and the site is tested afterwards. It stops after a few repeats, so it never loops.
* **Autonomous WP** - optional and off by default. When a fatal error happens, the AI analyses it and writes the fix **without waiting for you**, while the broken plugin is still switched off. It only acts on plugins and themes you allow, changes a few files inside that plugin or theme folder, checks the PHP syntax, and backs up every file first. The plugin is reactivated and the site is tested. If the test fails, it is switched off again and the backup is restored. You get an e-mail telling you what was done and why.
* **Safety first** - every file written by Debug Pro is backed up, can be rolled back from the Backups tab, and every AI request is logged.

Debug Pro needs Debug This to run. The AI features send redacted error and code details to the AI provider you configure. Nothing is sent until you set up a provider, and Autonomous WP stays off until you turn it on.

== Installation ==

1. Upload to your plugins folder, usually `wp-content/plugins/`
2. Activate the plugin on the plugin screen.
3. Navigate to the front-end of your website and hover over the 'Debug This' menu item in the admin bar.
4. Optional: open Tools > Debug This in the admin area for Site Info, Incidents, Configurations and Backups.

== Frequently Asked Questions ==

**How do I use Debug This?**

1. Make sure the admin bar is enabled in your user profile.
2. Visit any page/post/archive on your website and you will see a Debug This menu item on the admin bar.
3. Click a report. It opens in a window at the bottom of the page. Drag the bar on the window's top edge to resize it, use the left panel to switch reports, and press Esc to close it.

**Who can see Debug This?**

The debug reports and the in-page window are only for super admins and are hidden from everyone else. The Tools > Debug This admin page is for users who can manage options.

**What happens when my site has a fatal error?**

Debug This records the error, finds the plugin or theme that caused it, lists it under Incidents and e-mails the site admin (you can turn the e-mail off or add recipients). It does not deactivate anything or edit any file. Debug Pro can do that for you.

**Is it safe to edit wp-config.php and .htaccess here?**

Every save makes a backup first, checks that your site still loads, and rolls the file back on its own if it does not. Only a fixed list of settings can be changed, and only by users who can manage options. You can restore any earlier version from the Backups tab.

**What is Debug Pro, and do I need it?**

You do not need it. Everything above works without it. Debug Pro is an optional paid add-on that adds an AI Assistant, Automatic Recovery and Autonomous WP on top of the free plugin. It does not remove or limit any free feature.

**What is Autonomous WP?**

It is a Debug Pro feature that lets the AI fix a fatal error on its own, without waiting for you, with a backup before every change and a rollback if the fix does not work. It is optional, off by default, and limited to the plugins and themes you allow.

**Does Debug This send any data to other sites?**

No. The free plugin makes no external requests. Debug Pro sends redacted data to the AI provider you choose, only after you configure one.

**Is my data stored safely?**

Stored AI proposals and wp-config.php backups are encrypted in the database with a key derived from AUTH_KEY and AUTH_SALT in wp-config.php. Changing those keys makes them unreadable.

**What PHP version is this compatible with?**

PHP 8.1 or higher.

**Can I still open a report as a full page?**

Yes. Hold Ctrl / Cmd while clicking the admin bar item, click "Open as full page" in the window, or visit the URL with `?debug-this=<mode>` directly.

**Can I request new debug modes?**

Certainly! In order to keep the plugin lightweight and performant, requests that are too localized for the greater good may be refused. If that happens, I will gladly help you build your own debug mode.

**Can I alter the plugin or build my own debug modes?**

Yes! Visit the [Extend section](https://wordpress.org/plugins/debug-this/other_notes/) to find out how you can thoroughly extend Debug This for your own needs.

== Screenshots ==

1. The in-page debug window showing the cron jobs report, with the left panel of reports.
2. Nested data expands inside sortable, filterable tables.
3. Site Info - versions, limits, theme and plugins in one place, with a PDF download.
4. Configurations - edit wp-config.php constants, .htaccess and PHP settings from a form.
5. Incidents - fatal errors are caught and listed with the plugin or theme that caused them.
6. Backups - restore or download any earlier version of a file Debug This changed.
7. Debug Pro (optional add-on): the AI Assistant proposes a fix and shows it side by side with your file before anything is saved.
8. Debug Pro (optional add-on): Automatic Recovery and Autonomous WP outcomes listed in Incidents.

== Extend ==

= Debug This Functions =

New debug modes can be created easily:

`
add_debug_extension(
	$mode,
	$menu_label,
	$description,
	$callback,
	$group = 'General'
);
`

**Example**

`
add_debug_extension(
	'actions',
	__('Actions', 'debug-this'),
	__('$wp_actions contains all active registered actions', 'debug-this'),
	'foo_callback',
	'Filters And Actions'
);
function foo_callback($buffer, $template){
	global $wp_actions;
	// Renders arrays and objects as sortable, filterable tables (all output is escaped).
	return Debug_This_Renderer::render($wp_actions);
}
`

The callback returns HTML. Use `Debug_This_Renderer::render( $data )` for any array, object or string, and escape anything you build yourself.

You can add links to the header of a debug mode page. Place this code within your debug callback function.

`add_debug_header_link('http://urltolink', 'Link Label');`


Extensions can be removed as well using `remove_debug_extension($mode);`


**Saved Queries and Execution Time**

Retrieve saved queries and execution time by using the following static properties:

* `Debug_This::$execution_time`
* `Debug_This::$queries` - SAVEQUERIES must defined as true

**URL Helpers**

* `Debug_This::get_current_debug_url()` - current URL with the debug query
* `Debug_This::get_escape_url()` - used for the debug escape link that links to original page URL
* `Debug_This_Public::is_embed()` - true while a report is rendered inside the in-page window (`?debug-this-embed=1`)

= WP Actions =

* `debug_this` - receives the $mode arg - outputs the debug code sent from the extension modes. The default action is set to priority 5. This allows you to prepend or append any output without conflict using less or greater priorities.
* `debug_this_incident_recorded` - receives `$incident`, `$is_new` - fires when a fatal error was stored, inside the request that crashed. This is how add-ons such as Debug Pro react to an incident. Keep callbacks fast, and do not send e-mail or make HTTP requests from them.

= WP Filters =

There are a few filters you can use to customize Debug This to your needs:

* `debug_this_template` - receives $template arg - Use your own template
* `debug_this_default_mode`  - receives $mode arg - Alters the mode for the parent DT admin bar button link and the report the window falls back to.
* `debug_this_output` - receives $output, $mode args - Filter debug content before it's rendered
* `debug_this_admin_tabs` - receives $tabs arg - Add or change the tabs of the Tools > Debug This page. Each tab prints its content on the `debug_this_admin_tab_{slug}` action.

= JavaScript =

To access the built-in Debug This JS functionality, enqueue your custom script with the dependency set to `debug-this`. Your script will inherit a jQuery dependency.

**Object: debugThis**

* `debugThis.mode` - current mode
* `debugThis.defaultMode`
* `debugThis.template` - current included template
* `debugThis.queryVar` - the defined query string variable

**Functions:**

* `isDebug()`
* `getDebugMode()` - uses `isDebug()`

**Events:**

A jQuery `debug-this` event is fired from the footer. You can hook into this event with the following;
`
jQuery(document).bind('debug-this', function(event, debugThis){
	console.log(debugThis);
});
`

= Helper Functions =

There are three included functions to help you work with files.

* `debug_this_get_file_ownership($file)` - returns `array('name' => $name, 'group' => $group)`
* `debug_this_get_file_perms($file)` - returns string - Example: 0775
* `debug_this_convert_perms_to_rwx($perms)` - returns string - converts permission number to RWX format - Example: 0755 folder becomes drwxr-xr-x


== Changelog ==

= 1.0.2 - 18.12.2026 =
* Update: CLAUDE.md and other development-only files are no longer included in the plugin package

= 1.0.1 - 18.12.2026 =
* Update: Development-only folders are no longer included in the plugin package

= 1.0.0 - 18.12.2026 =
* New: Debug modes open in a resizable, dark window on the current page instead of a new page
* New: Left panel inside the window to switch between modes
* New: Output is displayed as sortable, filterable tables (Kint and print_r removed)
* New: Debug This admin page
* New: Incidents tab - fatal errors are caught, stored and listed with the plugin or theme that caused them, with an e-mail and an admin notice
* New: Site Info tab with a PDF download
* New: Reports settings to choose which report groups appear in the admin bar
* New: Configurations and Backups tabs to edit wp-config.php, .htaccess and PHP ini settings with versioned file backups
* New: Optional Debug Pro add-on (AI Assistant, Automatic Recovery, Autonomous WP) builds on the new admin page and incident hooks
* New: Stored AI proposals are encrypted in the database (wp-config.php backups already were); a shared encryption API for add-ons
* New: Uninstall tab to choose what is removed when the plugin is deleted
* New: Loopback requests for reports are signed and verified
* Update: Security hardening of file editing, backups, incident e-mails and the PDF report
* Update: Requires PHP 8.1 or higher
* Update: Tested up to WP 7.2
* Fix: Debug action hook priority and accepted arguments

= 0.6.7 - 28.01.2024 =
* Update: Tested up to WP 6.7

= 0.6.6 - 18.03.2025 =
* Fix: Fixed URL query vars

= 0.6.5 - 28.01.2024 =
* Update: Tested up to WP 6.7

= 0.6.4 - 07.01.2022 =
* Display bug fix
* Added: Sanitization and escapes

= 0.6.3 - October 10, 2019 =
* Translation file update

= 0.6.2 - September 12, 2019 =
* Translation ready

= 0.6.1 - June 19, 2018 =
* Fix bug with anonymous functions in Filters report.

= 0.6 - May 22, 2018 =
* Fix bug with static methods in Filters report.

= 0.5.2 - November 17, 2017 =
* Improve error handling.

= 0.5.1 - December 27, 2016 =
* Prevent conflict with Kint Debugger when Debug Bar is active.

= 0.5 - December 15, 2016 =
* Update for WordPress 4.4+
* Add error handling.
* Add mode for unserialized options.
* Add mode for active plugins.
* Add `<pre>` tags conditionally (not every mode).
* Compatible with Kint wrapper plugins.
* Compatible with custom error logs.
* Remove Bootstrap stylesheet.
* Update POT file.

= 0.4 - August 29, 2015 =
* Fix display of global array variables.
* Fix display of current template.
* Fix use of a deprecated function.

= 0.3.2 - April 17, 2015 =
* Improve SAVEQUERIES check.

= 0.3.1 - March 17, 2015 =
* Fix non-static method call. Thanks [Daniele "Mte90" Scasciafratte](https://wordpress.org/support/profile/mte90).
* Fix output for TwentyFifteen theme.
* Replace close button "X" with Dashicon.

= 0.3 =
* Added advanced remote fetch for buffer
* Added real saved queries and execution time from original URL - can now be accessed as static properties $queries and $execution_time
* Added `get_current_debug_url()` method - exposes current URL with debug query
* Added post-meta debug mode. Created new menu section for queried object
* Updated bloginfo mode to true bloginfo values
* Updated wp-debug mode with better logic
* Added functionality for adding header links to the debug mode screen via `add_debug_header_link($url, $label, $classes = '')`
* Added reset debug log functionality with debug header link for wp-debug mode

= 0.2.2 =
* Added backwards compatibility to 3.3.
* Added support for no pretty permalinks.

= 0.2.1 =
* Critical fix for PHP <= 5.2 Removed anonymous functions.
* Fixed undefined $debug notices for all versions.

= 0.02 =
* Added new debug modes: Apache modules, PHP loaded extensions, file permissions, php.ini, $_SERVER, and execution time.
* Added three functions for getting file ownership and permissions
	* `debug_this_get_file_ownership($file)`
	* `debug_this_get_file_perms($file)`
	* `debug_this_convert_perms_to_rwx($perms)`

= 0.01 =
* Debug This Creation

== Upgrade notice ==

= 1.0.2 =
Packaging cleanup only; no functional changes.

= 1.0.1 =
Packaging cleanup only; no functional changes.

= 1.0.0 =
Major update: reports open in an in-page window with sortable tables, and the new Tools > Debug This page adds Incidents, Site Info, Configurations and Backups. Requires PHP 8.1 or higher.
