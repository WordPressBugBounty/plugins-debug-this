<?php
/**
 * File permissions extension.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Checks permissions and ownership of the WP root, config, content, plugins,
 * themes and uploads directories against recommended values.
 */
class Debug_This_Extension_File_Permissions extends Debug_This_Extension {

	/**
	 * Sets the extension identity.
	 */
	public function __construct() {
		$this->id          = 'file-permissions';
		$this->name        = esc_html__( 'File Permissions', 'debug-this' );
		$this->description = esc_html__( 'Info about WP root, plugins and theme directories.', 'debug-this' );
		$this->group       = 'Server';
	}

	/**
	 * Prints permissions/ownership info for the key WordPress paths.
	 *
	 * @param string $buffer   Unused.
	 * @param string $template Unused.
	 *
	 * @return string
	 */
	public function render( $buffer = '', $template = '' ) {
		// Read the server string defensively; it may be missing on CLI or exotic SAPIs.
		$software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';

		if ( ! preg_match( '/[Aa]pache/', $software ) ) {
			return esc_html__( 'This extension has only been tested on Apache.', 'debug-this' );
		}

		$legend = '<span class="okay">' . esc_html__( 'access', 'debug-this' ) . '</span> - <span class="error">' . esc_html__( 'no access', 'debug-this' ) . '</span>';
		$debug  = sprintf( esc_html__( 'Rubric: %s', 'debug-this' ), $legend );

		// Ownership lookups need the POSIX extension.
		if ( ! function_exists( 'posix_getpwuid' ) || ! function_exists( 'posix_getgrgid' ) ) {
			return '<span class="error">POSIX missing</span>';
		}

		// Identify the user/group PHP runs as, to compare against file owners.
		$user         = posix_getpwuid( getmyuid() );
		$group        = posix_getgrgid( getmygid() );

		// A UID/GID with no passwd/group entry (common in containers) yields false; the report reads ['name'] from both.
		if ( ! $user || ! $group ) {
			return '<span class="error">' . esc_html__( 'Could not determine the user PHP runs as.', 'debug-this' ) . '</span>';
		}

		$current_user = compact( 'user', 'group' );

		$debug .= '<h3 class="emphasize">' . esc_html__( 'WordPress User', 'debug-this' ) . '</h3>';
		$debug .= sprintf( esc_html__( 'User: %s', 'debug-this' ), esc_html( $user['name'] ) ) . "\n";
		$debug .= sprintf( esc_html__( 'Group: %s', 'debug-this' ), esc_html( $group['name'] ) );

		// WP root and optional root-level files.
		$debug .= $this->file_info( ABSPATH, '0755', $current_user );
		if ( file_exists( ABSPATH . '.htaccess' ) ) {
			$debug .= $this->file_info( ABSPATH . '.htaccess', '0604', $current_user );
		}

		if ( file_exists( ABSPATH . 'php.ini' ) ) {
			$debug .= $this->file_info( ABSPATH . 'php.ini', '0600', $current_user );
		}

		// wp-config.php may live in ABSPATH or one directory above it.
		if ( file_exists( ABSPATH . 'wp-config.php' ) ) {
			$debug .= $this->file_info( ABSPATH . 'wp-config.php', '0600', $current_user );
		} else {
			$parts = explode( '/', trim( ABSPATH, '/' ) );
			array_pop( $parts );
			$one_below = '/' . implode( '/', $parts ) . '/wp-config.php';
			if ( file_exists( $one_below ) ) {
				$debug .= $this->file_info( $one_below, '0600', $current_user );
			} else {
				$debug .= "<h3 class='emphasize error'>wp-config.php</h3>";
				$debug .= '<span class="error">' . esc_html__( "Couldn't find wp-config.php!", 'debug-this' ) . '</span>';
			}
		}

		// Content, plugins, themes and uploads directories.
		$debug  .= $this->file_info( WP_CONTENT_DIR, '0755', $current_user );
		$debug  .= $this->file_info( WP_PLUGIN_DIR, '0755', $current_user );
		$debug  .= $this->file_info( get_theme_root(), '0755', $current_user );
		$uploads = wp_upload_dir();
		$debug  .= $this->file_info( $uploads['basedir'], '0755', $current_user );

		return $debug;
	}

	/**
	 * Builds the permission/ownership block for a single path.
	 *
	 * Was a nested function inside render() originally, which would fatal if
	 * the extension ran twice in one request.
	 *
	 * @param string $file              Absolute path to inspect.
	 * @param string $recommended_perms Recommended octal permissions, e.g. '0755'.
	 * @param array  $current           Current PHP user/group (from posix_getpwuid/getgrgid).
	 *
	 * @return string
	 */
	private function file_info( $file, $recommended_perms, $current ) {
		$output = "<h3 class='emphasize'>" . esc_html( $file ) . '</h3>';
		$perms  = debug_this_get_file_perms( $file );

		if ( $perms ) {
			$perms_output = '';
			$rwx          = debug_this_convert_perms_to_rwx( $perms, $file );

			// Warn and suggest the chmod command when permissions differ from the recommendation.
			if ( $perms !== $recommended_perms ) {
				$perms_output = '<span class="error">' . sprintf( esc_html__( '%s %s Recommended: %s - To change, run: chmod %s %s', 'debug-this' ), $perms, $rwx, $recommended_perms, $recommended_perms, esc_html( $file ) ) . '</span>';
			}
			$perms  .= " $rwx";
			$output .= sprintf( esc_html__( 'Permissions: %s', 'debug-this' ), $perms_output ? $perms_output : $perms ) . "\n";
		}

		$own = debug_this_get_file_ownership( $file );
		if ( $own ) {
			// Digits 2 and 3 of the octal string are the owner and group permissions.
			$user_perm  = $perms[1];
			$group_perm = $perms[2];

			// Mark the owner/group red when PHP runs as them but lacks read access.
			if ( $current['user']['name'] === $own['user']['name'] && (int) $user_perm < 4 ) {
				$user = "<span class='error'>" . esc_html( $own['user']['name'] ) . '</span>';
			} else {
				$user = "<span class='okay'>" . esc_html( $own['user']['name'] ) . '</span>';
			}

			if ( $current['group']['name'] === $own['group']['name'] && (int) $group_perm < 4 ) {
				$group = "<span class='error'>" . esc_html( $own['group']['name'] ) . '</span>';
			} else {
				$group = "<span class='okay'>" . esc_html( $own['group']['name'] ) . '</span>';
			}

			// Neither owner nor group matches the PHP user: access is likely blocked.
			if ( $current['group']['name'] !== $own['group']['name'] && $current['user']['name'] !== $own['user']['name'] ) {
				$output .= '<span class="error">' . esc_html__( 'The current WordPress user might not have access to this file/folder.', 'debug-this' ) . "</span>\n";
			}

			$output .= sprintf( esc_html__( 'Owner/Group: %s:%s', 'debug-this' ), $user, $group ) . "\n";
		}

		return $output;
	}
}
