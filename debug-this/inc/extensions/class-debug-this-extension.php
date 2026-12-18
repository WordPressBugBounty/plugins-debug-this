<?php
/**
 * Abstract base class for all Debug This extensions.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Base class every debug extension (mode) must extend.
 *
 * A child class only has to set its identity in its constructor and
 * implement render(). Registration against the plugin API
 * (add_debug_extension()) is handled here, so it is written only once.
 */
abstract class Debug_This_Extension {

	/**
	 * Unique mode id, used as the ?debug-this=<id> query value.
	 *
	 * @var string
	 */
	protected $id = '';

	/**
	 * Human readable label shown in the admin bar menu.
	 *
	 * @var string
	 */
	protected $name = '';

	/**
	 * Short description shown above the extension output.
	 *
	 * @var string
	 */
	protected $description = '';

	/**
	 * Admin bar group the extension is listed under.
	 *
	 * @var string
	 */
	protected $group = 'General';

	/**
	 * Registers the extension with the plugin.
	 *
	 * The callback is always render(), so Debug_This::debug() can call it
	 * with the buffered page and the original template.
	 *
	 * @return void
	 */
	public function register() {
		add_debug_extension(
			$this->id,
			$this->name,
			$this->description,
			[ $this, 'render' ],
			$this->group
		);
	}

	/**
	 * Whether the extension can run in the current environment.
	 *
	 * Override in children that depend on a minimum WordPress version, etc.
	 * Unavailable extensions are simply not registered.
	 *
	 * @return bool
	 */
	public function is_available() {
		return true;
	}

	/**
	 * Builds the extension output.
	 *
	 * @param string $buffer   Rendered page HTML (only used by "Rendered HTML" extensions).
	 * @param string $template Path of the template WordPress loaded for the request.
	 *
	 * @return string HTML to display.
	 */
	abstract public function render( $buffer = '', $template = '' );

	/**
	 * Prints a variable as readable, ordered HTML (tables).
	 *
	 * The markup is built by Debug_This_Renderer, which picks the layout from
	 * the shape of the data and escapes everything it prints.
	 *
	 * The $htmlentities and $force_plain arguments belonged to the old
	 * Kint / print_r output. They are kept, and ignored, so third party
	 * extensions that still pass them keep working.
	 *
	 * @param mixed $array        Value to print.
	 * @param bool  $htmlentities Unused, kept for backwards compatibility.
	 * @param bool  $force_plain  Unused, kept for backwards compatibility.
	 *
	 * @return string Escaped HTML.
	 */
	public function printer( $array, $htmlentities = false, $force_plain = false ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed, Universal.NamingConventions.NoReservedKeywordParameterNames.arrayFound -- Signature kept for backwards compatibility.
		return Debug_This_Renderer::render( $array );
	}
}
