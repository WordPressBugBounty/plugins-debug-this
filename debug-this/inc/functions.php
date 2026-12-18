<?php
/**
 * Public functions of the plugin: the add-on API (registering reports, header links) and file helpers.
 *
 * Loaded from inc/bootstrap.php before any report is registered.
 *
 * @package Debug_This
 */

defined( 'ABSPATH' ) || die();

/**
 * Registers a debug report in the global registry. Public API used by add-ons.
 *
 * @param string   $id          Report slug, used as the value of the debug-this query var.
 * @param string   $name        Label shown in the admin bar and the window sidebar.
 * @param string   $description Short description shown in the report header.
 * @param callable $callback    Receives ( $buffer, $template ) and returns the report output.
 * @param string   $group       Group the report is listed under.
 * @return void
 */
function add_debug_extension( $id, $name, $description, $callback, $group = 'General' ) {
	global $_debugger_extensions;
	$_debugger_extensions[ $id ] = [
		'name'        => $name,
		'description' => $description,
		'callback'    => $callback,
		'group'       => $group,
	];
}

/**
 * Removes a debug report from the global registry.
 *
 * @param string $id Report slug.
 * @return void
 */
function remove_debug_extension( $id ) {
	global $_debugger_extensions;
	if ( isset( $_debugger_extensions[ $id ] ) ) {
		unset( $_debugger_extensions[ $id ] );
	}
}

/**
 * Appends a link to the list printed in the report header.
 *
 * Every part is escaped here, so a caller can pass raw values. Values that were already escaped (for example
 * by wp_nonce_url() or esc_html__()) are not escaped twice.
 *
 * @param string $url     Link target.
 * @param string $label   Link text (plain text; HTML tags are not kept).
 * @param string $classes Optional CSS classes.
 * @return void
 */
function add_debug_header_link( $url, $label, $classes = '' ) {
	$item = '<li><a href="' . esc_url( (string) $url ) . '" class="' . esc_attr( (string) $classes ) . '">' . esc_html( (string) $label ) . '</a></li>';

	Debug_This::$debug_header = Debug_This::$debug_header . $item;
}

/**
 * Returns the owner and the group of a file.
 *
 * @param string $file Absolute file path.
 * @return array{user: array, group: array}|false Ownership data, or false when the POSIX extension is missing,
 *                                                the file cannot be read or the owner/group is not in the system database.
 */
function debug_this_get_file_ownership( $file ) {
	// The POSIX extension is absent on Windows and some hardened PHP builds.
	if ( ! function_exists( 'posix_getpwuid' ) || ! function_exists( 'posix_getgrgid' ) ) {
		return false;
	}

	$stat = stat( $file );
	if ( ! $stat ) {
		return false;
	}

	$group = posix_getgrgid( $stat[5] );
	$user  = posix_getpwuid( $stat[4] );

	// A UID/GID with no passwd/group entry (common in containers) yields false; callers read ['name'] from both.
	if ( ! $user || ! $group ) {
		return false;
	}

	return compact( 'user', 'group' );
}

/**
 * Returns the last four octal digits of the permissions of a file, for example 0644.
 *
 * @param string $file Absolute file path.
 * @return string
 */
function debug_this_get_file_perms( $file ) {
	return substr( sprintf( '%o', fileperms( $file ) ), - 4 );
}

/**
 * Converts octal permissions to the rwx notation, for example drwxr-xr-x.
 *
 * @param string $perms Octal permissions as returned by debug_this_get_file_perms().
 * @param string $file  Absolute path, used to tell a directory from a file.
 * @return string
 */
function debug_this_convert_perms_to_rwx( $perms, $file ) {
	$rwx    = [
		'---',
		'--x',
		'-w-',
		'-wx',
		'r--',
		'r-x',
		'rw-',
		'rwx',
	];
	$type   = is_dir( $file ) ? 'd' : '-';
	$user   = $perms[1];
	$group  = $perms[2];
	$public = $perms[3];

	return $type . $rwx[ $user ] . $rwx[ $group ] . $rwx[ $public ];
}

