<?php
/**
 * Human-readable texts for incident fields.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Class Debug_This_Incident_Labels
 *
 * Kept apart from the crash-time code: translating needs the text domain, which is not loaded
 * during a crash, so incidents store codes and these maps turn them into text when they are shown.
 *
 * The codes written by Debug Pro (deactivated, theme_switched, repeat_limit...) are mapped here too,
 * so a row Pro changed reads correctly in Lite's list and in the e-mail. An unknown code falls back
 * to a generic text.
 */
class Debug_This_Incident_Labels {

	/**
	 * Describes what was done to the site.
	 *
	 * @param array<string,mixed> $incident An incident.
	 *
	 * @return string
	 */
	public static function action( array $incident ): string {
		$name = (string) ( $incident['culprit_name'] ?? '' );

		switch ( $incident['action'] ?? 'none' ) {
			case 'deactivated':
				/* translators: %s: plugin name. */
				return sprintf( __( 'Plugin "%s" was deactivated automatically.', 'debug-this' ), $name );

			case 'theme_switched':
				/* translators: %s: theme name. */
				return sprintf( __( 'Theme "%s" was replaced by a default theme.', 'debug-this' ), $name );

			default:
				return self::reason( (string) ( $incident['reason'] ?? '' ) );
		}
	}

	/**
	 * Explains why nothing was switched off.
	 *
	 * @param string $reason Reason code (set by Debug This for the first three, by Debug Pro for the others).
	 *
	 * @return string
	 */
	public static function reason( string $reason ): string {
		// Lite alone never changes the site, so an empty reason means "nothing was changed".
		if ( '' === $reason ) {
			return __( 'Nothing was changed on your site.', 'debug-this' );
		}

		$map = [
			'unidentified'      => __( 'The cause could not be traced to one plugin or theme, so nothing was changed.', 'debug-this' ),
			'must_use'          => __( 'The error is in a must-use plugin, which cannot be switched off from here. Nothing was changed.', 'debug-this' ),
			'resource_limit'    => __( 'A memory or time limit was hit, which does not prove the file is broken. Nothing was changed.', 'debug-this' ),
			'disabled'          => __( 'Automatic deactivation is turned off. Nothing was changed.', 'debug-this' ),
			'protected'         => __( 'The error is in Debug Pro or Debug This, which are never switched off automatically.', 'debug-this' ),
			'not_active'        => __( 'The plugin or theme is not active, so there was nothing to switch off.', 'debug-this' ),
			'repeat_limit'      => __( 'It already failed several times in the last hour, so automatic deactivation was paused.', 'debug-this' ),
			'no_fallback_theme' => __( 'No default theme is installed to fall back to. Nothing was changed.', 'debug-this' ),
			'failed'            => __( 'The automatic switch-off did not work. Nothing was changed.', 'debug-this' ),
		];

		return $map[ $reason ] ?? __( 'No automatic action was taken.', 'debug-this' );
	}

	/**
	 * Returns the label of an incident status.
	 *
	 * @param string $status Status code.
	 *
	 * @return string
	 */
	public static function status( string $status ): string {
		$map = [
			'detected'          => __( 'Detected', 'debug-this' ),
			'deactivated'       => __( 'Switched off', 'debug-this' ),
			'proposed'          => __( 'Fix proposed', 'debug-this' ),
			'applied'           => __( 'Fix applied', 'debug-this' ),
			'reverted'          => __( 'Reverted', 'debug-this' ),
			'rejected'          => __( 'Rejected', 'debug-this' ),
			'reactivated'       => __( 'Resolved', 'debug-this' ),
			'dismissed'         => __( 'Dismissed', 'debug-this' ),
			'autonomous_fixed'  => __( 'Fixed automatically', 'debug-this' ),
			'autonomous_failed' => __( 'Automatic fix failed', 'debug-this' ),
		];

		return $map[ $status ] ?? $status;
	}
}
