<?php
/**
 * Base class of the admin page tabs.
 *
 * @package Debug_This
 */

defined( 'ABSPATH' ) || die();

/**
 * Wires a tab into the admin page and gives it a one-time notice.
 *
 * A child class sets `TAB_SLUG`, returns its navigation entry from `get_definition()` and prints
 * its content in `render()`. It registers its own `admin_post_*` handlers after calling
 * `parent::__construct()`.
 *
 * A child that only the network super admin may use sets `SUPER_ADMIN_ONLY` to true.
 *
 * Security notes:
 * - The notice is stored per tab and per user id, so it is only ever shown to the admin who acted.
 * - Printing goes through `Debug_This_Admin::render_notice()`, which escapes everything.
 * - `authorize()` is the one place where a handler checks the capability and then the nonce.
 */
abstract class Debug_This_Tab {

	/**
	 * Prefix of the transient that carries a notice from a redirect to the next page view.
	 *
	 * The tab slug and the user id are appended. Debug_This_Uninstall deletes the transients by this prefix.
	 *
	 * @var string
	 */
	const NOTICE_PREFIX = 'debug_this_notice_';

	/**
	 * Lifetime of a stored notice in seconds (5 minutes; a plain number because
	 * WordPress time constants are not available in unit tests).
	 *
	 * @var int
	 */
	const NOTICE_TTL = 300;

	/**
	 * Notice types that map to a notice style.
	 *
	 * @var string[]
	 */
	const NOTICE_TYPES = [ 'success', 'warning', 'error', 'info' ];

	/**
	 * Slug of the tab (used in the navigation, the render action and the notice key).
	 *
	 * Every child class must override it; the empty default only declares the constant for the base class.
	 *
	 * @var string
	 */
	const TAB_SLUG = '';

	/**
	 * Whether, on multisite, only super admins may use the tab (one shared set of data for the network).
	 *
	 * @var bool
	 */
	const SUPER_ADMIN_ONLY = false;

	/**
	 * Registers the tab in the navigation and its content on the render action.
	 */
	public function __construct() {
		add_filter( 'debug_this_admin_tabs', [ $this, 'add_tab' ] );
		add_action( 'debug_this_admin_tab_' . static::TAB_SLUG, [ $this, 'render_if_permitted' ] );
	}

	/**
	 * Returns the navigation entry of the tab.
	 *
	 * Static so the admin class can also read it without an instance.
	 *
	 * @return array{label:string,priority:int,icon:string}
	 */
	abstract public static function get_definition(): array;

	/**
	 * Prints the tab content.
	 *
	 * Called by `render_if_permitted()` only, so it never has to check who is asking.
	 *
	 * @return void
	 */
	abstract public function render(): void;

	/**
	 * Adds the tab to the Debug This admin page, unless the user may not use it.
	 *
	 * @param mixed $tabs Tabs registered so far.
	 * @return array Tabs including this one (unchanged when the user may not use it).
	 */
	public function add_tab( $tabs ): array {
		// A faulty filter chain must not break the page: keep whatever array we were given.
		$tabs = is_array( $tabs ) ? $tabs : [];

		// The page itself already requires manage_options; only the network rule is added here.
		if ( ! $this->is_permitted() ) {
			return $tabs;
		}

		$tabs[ static::TAB_SLUG ] = static::get_definition();

		return $tabs;
	}

	/**
	 * Whether the current user may act on the tab: the page capability plus the network rule.
	 *
	 * @return bool
	 */
	protected function can_manage(): bool {
		return current_user_can( Debug_This_Admin::CAPABILITY ) && $this->is_permitted();
	}

	/**
	 * Whether the network rule lets the current user use the tab (the capability is checked elsewhere).
	 *
	 * @return bool
	 */
	protected function is_permitted(): bool {
		return ! static::SUPER_ADMIN_ONLY || ! is_multisite() || is_super_admin();
	}

	/**
	 * Whether the request shows this tab of the Debug This admin page to a permitted user.
	 *
	 * Used to load the tab's assets only where they are needed.
	 *
	 * @return bool
	 */
	protected function is_screen(): bool {
		// Read-only navigation arguments (no state change), compared against fixed values.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		if ( Debug_This_Admin::PAGE_SLUG !== $page || ! $this->can_manage() ) {
			return false;
		}

		// get_current_tab() validates the requested tab against the registered ones.
		return Debug_This_Admin::get_current_tab() === static::TAB_SLUG;
	}

	/**
	 * Stores a notice for the current user, redirects back to the tab and stops the request.
	 *
	 * @param string   $type    One of NOTICE_TYPES.
	 * @param string   $message Plain-text headline.
	 * @param string[] $details Plain-text lines shown under the headline.
	 * @return never
	 */
	protected function finish( string $type, string $message, array $details = [] ): never {
		set_transient(
			$this->notice_key(),
			[
				'type'    => $type,
				'message' => $message,
				'details' => $details,
			],
			self::NOTICE_TTL
		);

		wp_safe_redirect( Debug_This_Admin::get_tab_url( static::TAB_SLUG ) );
		exit;
	}

	/**
	 * Returns and deletes the notice stored by the last action of this user.
	 *
	 * @return array{type: string, message: string, details: string[]}|null Null when there is none.
	 */
	protected function take_notice(): ?array {
		$key    = $this->notice_key();
		$notice = get_transient( $key );

		if ( ! is_array( $notice ) || ! isset( $notice['message'] ) || ! is_string( $notice['message'] ) ) {
			return null;
		}

		// Shown once: delete it before printing so a reload does not repeat it.
		delete_transient( $key );

		return [
			'type'    => isset( $notice['type'] ) && in_array( $notice['type'], self::NOTICE_TYPES, true ) ? $notice['type'] : 'info',
			'message' => $notice['message'],
			'details' => isset( $notice['details'] ) && is_array( $notice['details'] ) ? array_filter( array_map( 'strval', $notice['details'] ) ) : [],
		];
	}

	/**
	 * Takes the stored notice, if any, and prints it.
	 *
	 * @return void
	 */
	protected function render_notice(): void {
		$notice = $this->take_notice();

		if ( null === $notice ) {
			return;
		}

		// Shared Tailwind-only notice (escaping and the screen reader role are handled there).
		Debug_This_Admin::render_notice( $notice['type'], $notice['message'], $notice['details'] );
	}

	/**
	 * Stops the request unless the user may act and the nonce is valid.
	 *
	 * The order matters: a user without the capability never reaches the nonce check,
	 * and nothing below runs when either check fails (core dies on a bad nonce).
	 *
	 * @param string $action      Admin-post action, also the nonce action.
	 * @param string $nonce_field Request key that carries the nonce.
	 * @return void
	 */
	protected function authorize( string $action, string $nonce_field = '_wpnonce' ): void {
		if ( ! $this->can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'debug-this' ), '', [ 'response' => 403 ] );
		}

		check_admin_referer( $action, $nonce_field );
	}

	/**
	 * Returns the transient key of the notice of this tab for the current user.
	 *
	 * @return string
	 */
	private function notice_key(): string {
		return static::NOTICE_PREFIX . static::TAB_SLUG . '_' . get_current_user_id();
	}

	/**
	 * Turns the outcome of a file save or restore into a notice.
	 *
	 * Each outcome has its own wording so the user can tell them apart. The caller supplies the wording
	 * (it names the file or the version) and this method only decides which outcome applies:
	 * - `working`    saved and the site still answers.
	 * - `rolled_back` the site broke and the previous file was put back automatically.
	 * - `failed`     the site broke and the previous file could not be put back (the service reports
	 *                this as `error`; kept so a `failed` result is never described as a rollback).
	 * - `pending`    written but not confirmed as working (several causes, so the headline stays neutral
	 *                and the service message in the details carries the reason).
	 * - `incomplete` an `error` with a stored version: it happened after the file was written, so the
	 *                file may have changed and the notice must never claim it was not.
	 * - `none`       an `error` without a stored version: the service stopped before writing anything.
	 *
	 * @param Debug_This_Save_Result $result   Result of the save or restore.
	 * @param array<string,string>   $messages Headline per outcome, with the keys listed above.
	 * @return array{type: string, message: string, details: string[]}
	 */
	protected function result_notice( Debug_This_Save_Result $result, array $messages ): array {
		// The service message only matters when something is off, so a clean save carries no details.
		$details = '' === $result->message ? [] : [ $result->message ];

		// Only the matching arm runs, so the `$messages` lookups in the other arms are never evaluated.
		return match ( $result->status ) {
			'working' => $this->build_notice( 'success', $messages['working'] ),
			'failed'  => $this->build_notice( 'error', $result->rolled_back ? $messages['rolled_back'] : $messages['failed'], $details ),
			'pending' => $this->build_notice( 'warning', $messages['pending'], $details ),
			// Any other status is an `error`: a stored version means the file may already have changed.
			default   => $this->build_notice( 'error', $result->version_id > 0 ? $messages['incomplete'] : $messages['none'], $details ),
		};
	}

	/**
	 * Builds the notice array that finish() and render_notice() work with.
	 *
	 * @param string   $type    One of NOTICE_TYPES.
	 * @param string   $message Plain-text headline.
	 * @param string[] $details Plain-text lines shown under the headline.
	 * @return array{type: string, message: string, details: string[]}
	 */
	private function build_notice( string $type, string $message, array $details = [] ): array {
		return [
			'type'    => $type,
			'message' => $message,
			'details' => $details,
		];
	}

	/**
	 * Prints the tab content, unless the current user may not use the tab.
	 *
	 * This is what the render action calls. The page already checks the capability before it fires the action;
	 * this one check (capability plus the network rule) stops any other caller of the action, so no tab repeats it.
	 *
	 * @return void
	 */
	public function render_if_permitted(): void {
		if ( ! $this->can_manage() ) {
			return;
		}

		$this->render();
	}
}
