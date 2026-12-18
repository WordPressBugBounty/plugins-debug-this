<?php
/**
 * Configurations tab: edits wp-config.php, .htaccess and the PHP ini file from the admin.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Adds the "Configurations" tab to Tools > Debug This.
 *
 * The tab shows one form per file. Nothing here touches the filesystem for
 * writing: a save builds the new file content with the pure editors and hands it
 * to `Debug_This_File_Versions::save()`, which stores a backup, writes safely,
 * checks the site and rolls back when the site breaks.
 *
 * Security model:
 * - Every write goes through `handle_save()`: capability, nonce, then a fixed whitelist of file keys.
 * - The browser never sends a path. The file is chosen in code from the file key.
 * - Submitted values are only read for names that exist in `Debug_This_Config_Settings::all()`
 *   and are validated there before they reach an editor.
 * - Constants the editor reports as read-only are never part of the "current" whitelist,
 *   so they cannot be written even if a forged request submits them.
 */
class Debug_This_Configurations_Tab extends Debug_This_Tab {

	/**
	 * Slug of the tab (the `tab` query argument and the render action suffix).
	 *
	 * @var string
	 */
	const TAB_SLUG = 'configurations';

	/**
	 * On multisite there is one shared set of files for the whole network, so only super admins may use the tab.
	 *
	 * @var bool
	 */
	const SUPER_ADMIN_ONLY = true;

	/**
	 * Action name of the admin-post.php handler, also the nonce action.
	 *
	 * @var string
	 */
	const SAVE_ACTION = 'debug_this_save_config';

	/**
	 * The only file keys a request may name. Each one maps to a file in `locate_file()`.
	 *
	 * @var string[]
	 */
	const FILE_KEYS = [ 'wp-config', 'htaccess', 'ini' ];

	/**
	 * Registers the tab, its render action, the save handler and the stylesheet.
	 */
	public function __construct() {
		parent::__construct();
		add_action( 'admin_post_' . self::SAVE_ACTION, [ $this, 'handle_save' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
	}

	/**
	 * Returns the tab definition (label, order and icon).
	 *
	 * @return array{label:string,priority:int,icon:string}
	 */
	public static function get_definition(): array {
		return [
			'label'    => __( 'Configurations', 'debug-this' ),
			'priority' => 25,
			'icon'     => 'dashicons-admin-settings',
		];
	}

	/**
	 * Loads the tab stylesheet, only on Tools > Debug This > Configurations.
	 *
	 * @return void
	 */
	public function enqueue_assets(): void {
		if ( ! $this->is_screen() ) {
			return;
		}

		wp_enqueue_style(
			'debug-this-admin',
			DEBUG_THIS_URL . 'assets/css/debug-this-admin.css',
			[],
			DEBUG_THIS_VERSION
		);
	}

	/**
	 * Prints the tab: the notice of the last save and one form per file.
	 *
	 * @return void
	 */
	public function render(): void {
		?>
		<div class="debug-this-config">
			<?php $this->render_notice(); ?>

			<p>
				<?php esc_html_e( 'Change the most useful settings of your site files without editing them by hand. Only the settings you change are written, everything else stays exactly as it is.', 'debug-this' ); ?>
			</p>
			<p>
				<?php esc_html_e( 'Every save keeps a backup of the previous file, then checks that the site still answers. If it does not, the previous version is put back automatically.', 'debug-this' ); ?>
			</p>

			<?php
			$this->render_section(
				'wp-config',
				'wp-config.php',
				__( 'Constants are written as define() lines in wp-config.php. A constant that is defined in a way that cannot be edited safely is shown disabled.', 'debug-this' )
			);

			$this->render_section(
				'htaccess',
				'.htaccess',
				__( 'Rules are kept inside a marked "Debug This" block. Everything outside the block is never touched.', 'debug-this' )
			);

			$this->render_section( 'ini', $this->get_ini_info()['name'], $this->get_ini_intro() );
			?>
		</div>
		<?php
	}

	/**
	 * Saves one section (admin-post.php handler).
	 *
	 * Flow: capability, nonce, file key whitelist, read the current file, validate the
	 * submitted values, build the new content, save through the versions service, store a
	 * notice and redirect. The service is only called when something really changed.
	 *
	 * @return void
	 */
	public function handle_save(): void {
		// Capability first (plus super admin on multisite), then the nonce.
		$this->authorize( self::SAVE_ACTION );

		// The nonce was verified above; the key is only ever compared with a fixed list.
		$file_key = isset( $_POST['file_key'] ) && is_string( $_POST['file_key'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			? sanitize_key( wp_unslash( $_POST['file_key'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			: '';

		// An unknown key can only come from a forged request, so stop instead of redirecting.
		if ( ! in_array( $file_key, self::FILE_KEYS, true ) ) {
			wp_die( esc_html__( 'Unknown file.', 'debug-this' ), '', [ 'response' => 400 ] );
		}

		$label = $this->get_file_label( $file_key );

		// A forged request must not write a section the page shows as disabled.
		$support = $this->get_section_support( $file_key );

		if ( ! $support['enabled'] ) {
			$this->finish(
				'error',
				/* translators: %s: file name. */
				sprintf( __( '%s was not changed: this section is disabled on this server.', 'debug-this' ), $label )
			);
		}

		// Read the file the same way the service will write it (guard-resolved absolute path).
		try {
			$file = $this->locate_file( $file_key );
		} catch ( Throwable $e ) {
			// The reason is deliberately not shown: it can contain paths.
			$this->finish(
				'error',
				/* translators: %s: file name. */
				sprintf( __( '%s could not be read, so nothing was changed.', 'debug-this' ), $label )
			);
		}

		// Lost-update guard: checkboxes mean "absent = off", so a form built from an older file
		// would silently flip switches changed meanwhile. A missing or different hash stops the save.
		$posted_hash = isset( $_POST['content_hash'] ) && is_string( $_POST['content_hash'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			? sanitize_text_field( wp_unslash( $_POST['content_hash'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			: '';

		if ( ! hash_equals( hash( 'sha256', $file['content'] ), $posted_hash ) ) {
			$this->finish(
				'error',
				__( 'The file changed since you opened this page. Reload the page and try again.', 'debug-this' )
			);
		}

		// Current values, with the read-only ones left out: that list is the whitelist for changed().
		$current = [];

		foreach ( $this->read_state( $file_key, $file['content'] ) as $name => $row ) {
			if ( ! $row['readonly'] ) {
				$current[ $name ] = $row['value'];
			}
		}

		$result = Debug_This_Config_Settings::changed( $current, $this->get_submitted_values( $file_key ) );

		// One invalid value stops the whole section: nothing is saved, the user fixes it first.
		if ( [] !== $result['errors'] ) {
			$this->finish(
				'error',
				/* translators: %s: file name. */
				sprintf( __( '%s was not changed. Fix these values and save again:', 'debug-this' ), $label ),
				array_values( $result['errors'] )
			);
		}

		// Nothing differs from the file: do not create a version or touch the file.
		if ( [] === $result['changed'] ) {
			$this->finish(
				'info',
				/* translators: %s: file name. */
				sprintf( __( 'No changes to save in %s.', 'debug-this' ), $label )
			);
		}

		// The editors validate again and refuse anything unsafe (malformed markers, unparsable file).
		try {
			$content = $this->build_content( $file_key, $file['content'], $result['changed'] );
		} catch ( RuntimeException $e ) {
			$this->finish(
				'error',
				/* translators: 1: file name, 2: reason (a fixed sentence from the editor). */
				sprintf( __( '%1$s was not changed. %2$s', 'debug-this' ), $label, $e->getMessage() )
			);
		}

		// The service backs up, writes safely, checks the site and rolls back when it breaks.
		$save = Debug_This_File_Versions::instance()->save(
			$file['path'],
			$content,
			[
				'source'        => 'configurations',
				'user_id'       => get_current_user_id(),
				// Re-checked by the service under its lock: closes the gap between the read above and the write.
				'expected_hash' => $posted_hash,
			]
		);

		$notice = $this->notice_from_result( $save, $label );

		$this->finish( $notice['type'], $notice['message'], $notice['details'] );
	}

	/**
	 * Finds the file of a section and reads it.
	 *
	 * The path comes from code (never from the request) and goes through the file guard,
	 * which is the same resolution the versions service applies when it writes. A missing
	 * `.htaccess` or ini file is not an error: it reads as an empty string and is created
	 * by the first save.
	 *
	 * @param string $file_key One of FILE_KEYS.
	 * @return array{path: string, content: string} Canonical absolute path and current content.
	 * @throws RuntimeException When the guard refuses the path or the file cannot be read.
	 */
	protected function locate_file( string $file_key ): array {
		$allow_new = true;

		if ( 'wp-config' === $file_key ) {
			// Same location rule as WordPress core; the file must already exist.
			$path      = Debug_This_File_Guard::get_wp_config_path();
			$allow_new = false;
		} elseif ( 'htaccess' === $file_key ) {
			$path = ABSPATH . '.htaccess';
		} else {
			$path = $this->get_ini_info()['path'];
		}

		$absolute = Debug_This_File_Guard::resolve( $path, $allow_new );
		$content  = '';

		// A file that does not exist yet reads as empty; anything else is read through WP_Filesystem.
		if ( file_exists( $absolute ) ) {
			$content = ( new Debug_This_Filesystem() )->read( $absolute );
		}

		return [
			'path'    => $absolute,
			'content' => $content,
		];
	}

	/**
	 * Returns the value a constant has in the running request.
	 *
	 * Overridable so tests can inject values without defining global constants.
	 *
	 * @param string $name Constant name (a registry key, never request input).
	 * @return array{defined: bool, value: mixed}
	 */
	protected function get_running_value( string $name ): array {
		if ( defined( $name ) ) {
			return [
				'defined' => true,
				'value'   => constant( $name ),
			];
		}

		return [
			'defined' => false,
			'value'   => null,
		];
	}

	/**
	 * Returns the human label of a file section.
	 *
	 * @param string $file_key One of FILE_KEYS.
	 * @return string
	 */
	protected function get_file_label( string $file_key ): string {
		if ( 'wp-config' === $file_key ) {
			return 'wp-config.php';
		}

		if ( 'htaccess' === $file_key ) {
			return '.htaccess';
		}

		return $this->get_ini_info()['name'];
	}

	/**
	 * Decides which ini file is used and whether editing it can have any effect.
	 *
	 * `ABSPATH/php.ini` wins when it exists, otherwise `ABSPATH/.user.ini` is used (and
	 * created on the first save). `.user.ini` is only honoured by CGI/FastCGI/FPM, so under
	 * mod_php (`apache2handler`) without a `php.ini` the section is disabled: a file that
	 * does nothing would look like a successful save.
	 *
	 * @return array{path: string, name: string, using_php_ini: bool, supported: bool}
	 */
	protected function get_ini_info(): array {
		$php_ini       = ABSPATH . 'php.ini';
		$using_php_ini = file_exists( $php_ini );

		return [
			'path'          => $using_php_ini ? $php_ini : ABSPATH . '.user.ini',
			'name'          => $using_php_ini ? 'php.ini' : '.user.ini',
			'using_php_ini' => $using_php_ini,
			'supported'     => $using_php_ini || 'apache2handler' !== $this->get_sapi(),
		];
	}

	/**
	 * Returns the PHP server API name (overridable so tests can simulate mod_php).
	 *
	 * @return string For example `fpm-fcgi`, `cgi-fcgi` or `apache2handler`.
	 */
	protected function get_sapi(): string {
		return php_sapi_name();
	}

	/**
	 * Tells whether a section can be used on this server, with the reason when it cannot.
	 *
	 * @param string $file_key One of FILE_KEYS.
	 * @return array{enabled: bool, reason: string} Reason is plain text (escape on output).
	 */
	protected function get_section_support( string $file_key ): array {
		if ( 'htaccess' === $file_key ) {
			// WordPress sets these globals from SERVER_SOFTWARE; a filter lets a site override a wrong guess.
			global $is_apache, $is_litespeed;

			/**
			 * Filters whether the .htaccess section is usable on this server.
			 *
			 * Useful behind a reverse proxy, where the detected server software can be wrong.
			 *
			 * @param bool $supported True when the server is Apache or LiteSpeed.
			 */
			$supported = (bool) apply_filters( 'debug_this_htaccess_supported', ( $is_apache || $is_litespeed ) );

			return [
				'enabled' => $supported,
				'reason'  => $supported ? '' : __( 'This server does not look like Apache or LiteSpeed (for example it is nginx), so .htaccess rules would have no effect here. If your site does use .htaccess, the debug_this_htaccess_supported filter turns this section on.', 'debug-this' ),
			];
		}

		if ( 'ini' === $file_key ) {
			$info = $this->get_ini_info();

			return [
				'enabled' => $info['supported'],
				'reason'  => $info['supported'] ? '' : __( 'PHP runs as an Apache module (mod_php) and there is no php.ini in the WordPress folder. A .user.ini file would be ignored, so a save would look successful but change nothing. Create a php.ini file in the WordPress folder to edit it here.', 'debug-this' ),
			];
		}

		if ( 'wp-config' === $file_key ) {
			// Backups of wp-config.php are encrypted; without that, a change could not be backed up, so it is not allowed.
			$available = $this->is_backup_encryption_available();

			return [
				'enabled' => $available,
				'reason'  => $available ? '' : __( 'Backups of wp-config.php are stored encrypted, which needs real AUTH_KEY and AUTH_SALT values in wp-config.php (at least 32 characters, not the placeholder text). Until then nothing can be saved here, because a change could not be backed up.', 'debug-this' ),
			];
		}

		return [
			'enabled' => true,
			'reason'  => '',
		];
	}

	/**
	 * Reads the current value of every setting of a file.
	 *
	 * @param string $file_key One of FILE_KEYS.
	 * @param string $content  Current file content.
	 * @return array<string, array{readonly: bool, value: mixed}> Setting name => state.
	 *         `value` is null when the setting is not set in the file.
	 */
	protected function read_state( string $file_key, string $content ): array {
		$names = array_keys( Debug_This_Config_Settings::all()[ $file_key ] );
		$state = [];

		if ( 'wp-config' === $file_key ) {
			foreach ( Debug_This_Wpconfig_Editor::read( $content, $names ) as $name => $row ) {
				// "missing" is editable (the editor inserts it), "readonly" is shown but never written.
				$state[ $name ] = [
					'readonly' => 'readonly' === $row['state'],
					'value'    => $row['value'],
				];
			}
		} elseif ( 'htaccess' === $file_key ) {
			foreach ( Debug_This_Htaccess_Editor::read( $content ) as $name => $is_on ) {
				$state[ $name ] = [
					'readonly' => false,
					'value'    => $is_on,
				];
			}
		} else {
			foreach ( Debug_This_Ini_Editor::read( $content, $names ) as $name => $value ) {
				$state[ $name ] = [
					'readonly' => false,
					'value'    => $value,
				];
			}
		}

		return $state;
	}

	/**
	 * Collects the posted values of one section, for registry names only.
	 *
	 * Field names are `settings[NAME]`. Any other posted key is ignored, and so is
	 * anything that is not a plain string, so tampered input never reaches the validator.
	 *
	 * @param string $file_key One of FILE_KEYS.
	 * @return array<string, string> Setting name => raw posted value (unslashed).
	 */
	protected function get_submitted_values( string $file_key ): array {
		// Called after check_admin_referer(); values are validated by Debug_This_Config_Settings.
		$posted = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			? wp_unslash( $_POST['settings'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			: [];

		$submitted = [];

		foreach ( array_keys( Debug_This_Config_Settings::all()[ $file_key ] ) as $name ) {
			if ( isset( $posted[ $name ] ) && is_string( $posted[ $name ] ) ) {
				$submitted[ $name ] = $posted[ $name ];
			}
		}

		return $submitted;
	}

	/**
	 * Builds the new file content with the editor of the section.
	 *
	 * @param string               $file_key Section key.
	 * @param string               $content  Current content.
	 * @param array<string, mixed> $changed  Validated changed values.
	 * @return string New content.
	 * @throws RuntimeException When the editor refuses the change.
	 */
	protected function build_content( string $file_key, string $content, array $changed ): string {
		if ( 'wp-config' === $file_key ) {
			return Debug_This_Wpconfig_Editor::apply( $content, $changed );
		}

		if ( 'htaccess' === $file_key ) {
			return Debug_This_Htaccess_Editor::apply( $content, $changed );
		}

		// Ini values are strings, while the registry returns PHP ints for number settings.
		return Debug_This_Ini_Editor::apply( $content, array_map( 'strval', $changed ) );
	}

	/**
	 * Turns the service result into a notice (the shared outcome logic lives in the base class).
	 *
	 * @param Debug_This_Save_Result $result Result of the save.
	 * @param string                 $label  File name for the message.
	 * @return array{type: string, message: string, details: string[]}
	 */
	protected function notice_from_result( Debug_This_Save_Result $result, string $label ): array {
		return $this->result_notice(
			$result,
			[
				/* translators: %s: file name. */
				'working'     => sprintf( __( '%s was saved and the site still answers.', 'debug-this' ), $label ),
				/* translators: %s: file name. */
				'rolled_back' => sprintf( __( '%s was NOT changed: the site stopped answering after the save, so the previous version was restored automatically.', 'debug-this' ), $label ),
				/* translators: %s: file name. */
				'failed'      => sprintf( __( 'The change to %s broke the site and the previous version could NOT be restored automatically. Restore it by hand now.', 'debug-this' ), $label ),
				/* translators: %s: file name. */
				'pending'     => sprintf( __( 'The change to %s was saved but could not be confirmed as working (status: pending).', 'debug-this' ), $label ),
				/* translators: %s: file name. */
				'incomplete'  => sprintf( __( 'The save of %s did not finish cleanly. The file may have been changed: check the site and read the details below.', 'debug-this' ), $label ),
				/* translators: %s: file name. */
				'none'        => sprintf( __( '%s was not changed.', 'debug-this' ), $label ),
			]
		);
	}

	/**
	 * Returns the intro text of the ini section, with the cache and verification warnings.
	 *
	 * @return string Plain text.
	 */
	protected function get_ini_intro(): string {
		$info = $this->get_ini_info();

		if ( $info['using_php_ini'] ) {
			return __( 'Edited in php.ini in the WordPress folder. The server-wide php.ini is never touched. Some hosts keep the per-site ini file somewhere else and then ignore this one.', 'debug-this' );
		}

		return __( 'Edited in .user.ini in the WordPress folder (created on the first save). The server-wide php.ini is never touched. PHP caches .user.ini for about 5 minutes (user_ini.cache_ttl, 300 seconds by default), so a change can take a few minutes to apply. Some hosts keep the per-site ini file somewhere else and then ignore this one.', 'debug-this' );
	}

	/**
	 * Prints one file section: a form with a switch or text field per setting and one Save button.
	 *
	 * @param string $file_key One of FILE_KEYS.
	 * @param string $label    File name shown in the heading.
	 * @param string $intro    Plain text introduction.
	 * @return void
	 */
	protected function render_section( string $file_key, string $label, string $intro ): void {
		$support  = $this->get_section_support( $file_key );
		$settings = Debug_This_Config_Settings::all()[ $file_key ];
		$state    = [];
		$problem  = '';
		$hash     = '';

		// Read the file so the form shows the real values. A failure only disables this section.
		try {
			$file  = $this->locate_file( $file_key );
			$state = $this->read_state( $file_key, $file['content'] );
			$hash  = hash( 'sha256', $file['content'] );

			// A read-only wp-config.php (or folder) would make every save fail: say so up front and disable
			// the section.
			if ( 'wp-config' === $file_key && ! $this->is_file_writable( $file['path'] ) ) {
				$problem = __( 'wp-config.php cannot be edited: the file or its folder is read-only for PHP. Change its permissions to edit these settings here, or add the constants to the file by hand. Until then, the values below are shown but cannot be saved.', 'debug-this' );
			}

			// Hand-edited markers: the editor refuses to guess, so editing is off until fixed.
			if ( 'htaccess' === $file_key && ! Debug_This_Htaccess_Editor::is_well_formed( $file['content'] ) ) {
				$problem = __( 'The "# BEGIN Debug This" and "# END Debug This" lines in .htaccess are damaged (one is missing, duplicated or out of order). Fix or remove them by hand to edit this section.', 'debug-this' );
			}
		} catch ( Throwable $e ) {
			// The reason is not printed: it can contain paths.
			$problem = __( 'This file could not be read, so it cannot be edited here.', 'debug-this' );
		}

		// Disabled when the server cannot use the file, or when the file is unreadable or damaged.
		$disabled = ! $support['enabled'] || '' !== $problem;

		?>
		<form class="debug-this-config__section" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ACTION ); ?>" />
			<input type="hidden" name="file_key" value="<?php echo esc_attr( $file_key ); ?>" />
			<?php
			// Hidden inputs without an id: wp_nonce_field() would print the same id once per form.
			?>
			<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( self::SAVE_ACTION ) ); ?>" />
			<?php wp_referer_field(); ?>
			<?php
			// Fingerprint of the file as shown: a save is refused if the file changed meanwhile.
			?>
			<input type="hidden" name="content_hash" value="<?php echo esc_attr( $hash ); ?>" />

			<h2><?php echo esc_html( $label ); ?></h2>
			<p class="description"><?php echo esc_html( $intro ); ?></p>

			<?php
			// Section-level notices use the shared Tailwind-only helper (no wp-admin notice classes).
			if ( ! $support['enabled'] ) {
				Debug_This_Admin::render_notice( 'warning', $support['reason'] );
			}

			if ( '' !== $problem ) {
				Debug_This_Admin::render_notice( 'error', $problem );
			}

			if ( 'ini' === $file_key && $support['enabled'] ) {
				Debug_This_Admin::render_notice( 'info', __( 'After a save the site is checked, but that check cannot prove that ini changes took effect: PHP may not have reloaded the file yet. Compare the values on the Information tab after a few minutes.', 'debug-this' ) );
			}

			// The backup is encrypted with keys from this very file: say what that means for old backups.
			if ( 'wp-config' === $file_key && $support['enabled'] ) {
				Debug_This_Admin::render_notice( 'info', __( 'Every save keeps an encrypted backup of wp-config.php. The key comes from AUTH_KEY and AUTH_SALT in this file, which are never stored in the database. If you change those security keys, the earlier backups and any other data encrypted with them (for example stored AI proposals) can no longer be read.', 'debug-this' ) );
			}
			?>

			<div class="debug-this-config__rows">
				<?php
				foreach ( $settings as $name => $setting ) {
					if ( ! isset( $state[ $name ] ) ) {
						// No state without a readable file: show the setting empty and disabled.
						$state[ $name ] = [
							'readonly' => false,
							'value'    => null,
						];
					}

					$this->render_field( $file_key, (string) $name, $setting, $state[ $name ], $disabled );
				}
				?>
			</div>

			<p class="submit">
				<button type="submit" class="button button-primary"<?php echo $disabled ? ' disabled' : ''; ?>>
					<?php
					/* translators: %s: file name. */
					echo esc_html( sprintf( __( 'Save %s', 'debug-this' ), $label ) );
					?>
				</button>
			</p>
		</form>
		<?php
	}

	/**
	 * Prints one setting row: label, help, notes and the switch or text field.
	 *
	 * @param string                                           $file_key         File key.
	 * @param string                                           $name             Setting name (a registry key).
	 * @param array{label: string, type: string, help: string} $setting          Registry entry.
	 * @param array{readonly: bool, value: mixed}              $row              Current state.
	 * @param bool                                             $section_disabled Whether the whole section is off.
	 * @return void
	 */
	protected function render_field( string $file_key, string $name, array $setting, array $row, bool $section_disabled ): void {
		$id       = 'debug-this-config-' . $file_key . '-' . $name;
		$disabled = $section_disabled || $row['readonly'];
		$value    = $row['value'];
		$notes    = [];

		// Only wp-config constants have a running value that can differ from the file.
		if ( 'wp-config' === $file_key ) {
			$running = $this->get_running_value( $name );

			if ( $row['readonly'] ) {
				$notes[] = __( 'Defined in a way that cannot be edited here.', 'debug-this' );

				// Show what PHP is really using, since the file value cannot be read safely.
				$value   = $running['value'];
				$notes[] = $running['defined']
					/* translators: %s: running value of the constant. */
					? sprintf( __( 'Running value: %s', 'debug-this' ), $this->format_value( $running['value'] ) )
					: __( 'It is not defined in the running site.', 'debug-this' );
			} elseif ( $running['defined'] && $this->comparable( $running['value'] ) !== $this->comparable( $value ) ) {
				if ( null === $value ) {
					// WordPress defines many of these itself, so "not in the file" is normal, not a warning.
					/* translators: %s: running value of the constant. */
					$notes[] = sprintf( __( 'Not set in the file. Running value: %s (the WordPress default, or set somewhere else).', 'debug-this' ), $this->format_value( $running['value'] ) );
				} else {
					// Set elsewhere (for example an mu-plugin), so saving here may not change what runs.
					/* translators: %s: running value of the constant. */
					$notes[] = sprintf( __( 'Running value: %s. It differs from the file, so it is also set somewhere else (for example a plugin).', 'debug-this' ), $this->format_value( $running['value'] ) );
				}
			}

			// The site check cannot see an admin lock-out, so warn where it can happen.
			if ( 'FORCE_SSL_ADMIN' === $name ) {
				$notes[] = __( 'The automatic site check cannot detect a lock-out of the admin area. Make sure HTTPS works before turning this on; you can restore the previous file from the Backups tab.', 'debug-this' );
			}
		}

		$help_id = $id . '-help';

		?>
		<div class="debug-this-config__row">
			<div class="debug-this-config__label">
				<span id="<?php echo esc_attr( $id ); ?>-label" class="debug-this-config__name"><?php echo esc_html( $setting['label'] ); ?></span>
				<code><?php echo esc_html( $name ); ?></code>
				<p id="<?php echo esc_attr( $help_id ); ?>" class="description">
					<?php echo esc_html( $setting['help'] ); ?>
					<?php foreach ( $notes as $note ) { ?>
						<br /><span class="debug-this-config__note"><?php echo esc_html( $note ); ?></span>
					<?php } ?>
				</p>
			</div>
			<div class="debug-this-config__control">
				<?php if ( 'bool' === $setting['type'] ) { ?>
					<?php // A real checkbox (keyboard and screen reader friendly), visually replaced by the label below. ?>
					<input
						type="checkbox"
						class="debug-this-switch__input"
						id="<?php echo esc_attr( $id ); ?>"
						name="settings[<?php echo esc_attr( $name ); ?>]"
						value="1"
						aria-labelledby="<?php echo esc_attr( $id ); ?>-label"
						aria-describedby="<?php echo esc_attr( $help_id ); ?>"
						<?php echo is_scalar( $value ) && filter_var( $value, FILTER_VALIDATE_BOOLEAN ) ? 'checked' : ''; ?>
						<?php echo $disabled ? 'disabled' : ''; ?>
					/>
					<label class="debug-this-switch" for="<?php echo esc_attr( $id ); ?>">
						<?php // Text, not just colour, tells the state: only one of the two words is visible. ?>
						<span class="debug-this-switch__text debug-this-switch__text--on"><?php esc_html_e( 'On', 'debug-this' ); ?></span>
						<span class="debug-this-switch__text debug-this-switch__text--off"><?php esc_html_e( 'Off', 'debug-this' ); ?></span>
					</label>
				<?php } else { ?>
					<input
						type="text"
						class="regular-text"
						id="<?php echo esc_attr( $id ); ?>"
						name="settings[<?php echo esc_attr( $name ); ?>]"
						value="<?php echo esc_attr( $this->format_value( $value ) ); ?>"
						aria-labelledby="<?php echo esc_attr( $id ); ?>-label"
						aria-describedby="<?php echo esc_attr( $help_id ); ?>"
						autocomplete="off"
						spellcheck="false"
						<?php echo $disabled ? 'disabled' : ''; ?>
					/>
				<?php } ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Formats a value for display in a text field or a note (plain text, escape on output).
	 *
	 * @param mixed $value Value from a file or from a running constant.
	 * @return string
	 */
	protected function format_value( $value ): string {
		if ( null === $value ) {
			return '';
		}

		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}

		// Arrays and objects (a constant can hold one) are never printed.
		return is_scalar( $value ) ? (string) $value : __( '(complex value)', 'debug-this' );
	}

	/**
	 * Normalises a value so a file value and a running value can be compared fairly.
	 *
	 * A constant missing from the file (null) counts as "false", so a switch that is not in
	 * the file and is off at runtime does not trigger a note.
	 *
	 * @param mixed $value File or running value.
	 * @return string
	 */
	protected function comparable( $value ): string {
		return strtolower( trim( $this->format_value( null === $value ? false : $value ) ) );
	}

	/**
	 * Tells whether a save could write the file, so the page can warn before the user tries.
	 *
	 * Same rule as the filesystem service: the file itself must be writable (wp-config.php at 0444 is a
	 * common hardening step, and the service refuses it) and so must its folder, because the new content
	 * is written to a temporary file next to it and then moved over the original.
	 *
	 * @param string $absolute Absolute path of an existing file, already validated by the file guard.
	 * @return bool
	 */
	protected function is_file_writable( string $absolute ): bool {
		return wp_is_writable( $absolute ) && wp_is_writable( dirname( $absolute ) );
	}

	/**
	 * Tells whether wp-config.php backups can be encrypted on this site (overridable so tests can simulate it).
	 *
	 * @return bool
	 */
	protected function is_backup_encryption_available(): bool {
		return Debug_This_Version_Cipher::is_available();
	}
}
