<?php
/**
 * Works out which part of the site ran a database query.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Class Debug_This_Query_Source
 *
 * Turns the "caller" text WordPress saves with each query (a comma separated call stack, e.g.
 * "require('wp-blog-header.php'), ..., get_option, wpdb->query") into WordPress core, a plugin
 * or a theme. Same idea as Query Monitor: every function or method of the stack is traced to the
 * file that defines it, a plugin anywhere in the stack wins, otherwise the most specific of the
 * other components does. Core is only reported when nothing else is involved.
 *
 * One instance is meant to resolve all the queries of a report: it remembers what it already
 * traced, because many queries share the same calls.
 */
class Debug_This_Query_Source {

	/**
	 * Which component wins when no plugin is involved (lower wins). Core is the fallback, so it is last.
	 *
	 * @var array<string,int>
	 */
	const RANK = [
		'mu-plugin' => 1,
		'theme'     => 2,
		'other'     => 3,
		'core'      => 4,
	];

	/**
	 * Resolved calls, by call text.
	 *
	 * @var array<string,array|null>
	 */
	private $frames = [];

	/**
	 * Finds the component behind each file.
	 *
	 * @var Debug_This_Component_Finder
	 */
	private $finder;

	/**
	 * Sets the collaborators.
	 *
	 * @param Debug_This_Component_Finder $finder Component finder.
	 */
	public function __construct( Debug_This_Component_Finder $finder ) {
		$this->finder = $finder;
	}

	/**
	 * Finds the component responsible for a call stack.
	 *
	 * @param string $stack Comma separated call stack saved by WordPress (outermost call first).
	 *
	 * @return array{type:string,name:string} "type" is plugin, mu-plugin, theme, core, other or unknown.
	 */
	public function resolve( string $stack ): array {
		$best = null;

		foreach ( $this->call_stack( $stack ) as $frame ) {
			$component = $this->frame_component( $frame );

			if ( null === $component ) {
				continue;
			}

			// A plugin cannot be anything else, so there is no need to look further.
			if ( 'plugin' === $component['type'] ) {
				$best = $component;
				break;
			}

			if ( null === $best || self::RANK[ $component['type'] ] < self::RANK[ $best['type'] ] ) {
				$best = $component;
			}
		}

		return [
			'type' => $best['type'] ?? 'unknown',
			'name' => $best['name'] ?? '',
		];
	}

	/**
	 * Lists the calls of a stack, the last call first.
	 *
	 * @param string $stack Comma separated call stack saved by WordPress (outermost call first).
	 *
	 * @return string[]
	 */
	public function call_stack( string $stack ): array {
		// The last call is the most telling one, so it comes first.
		return array_reverse( array_map( 'trim', explode( ',', $stack ) ) );
	}

	/**
	 * Finds the component of one call of the stack.
	 *
	 * @param string $frame One call, e.g. "get_option", "Foo->bar" or "require_once('wp-load.php')".
	 *
	 * @return array{type:string,name:string}|null Null when the call can't be traced to a file.
	 */
	private function frame_component( string $frame ): ?array {
		if ( ! array_key_exists( $frame, $this->frames ) ) {
			$file = $this->frame_file( $frame );

			$this->frames[ $frame ] = '' === $file ? null : $this->finder->from_file( $file );
		}

		return $this->frames[ $frame ];
	}

	/**
	 * Finds the file that defines (or, for include and require, is loaded by) a call.
	 *
	 * @param string $frame One call of the stack.
	 *
	 * @return string Absolute path, or an empty string when unknown.
	 */
	private function frame_file( string $frame ): string {
		if ( preg_match( '/^(?:require|include)(?:_once)?\(\'(.+)\'\)$/', $frame, $matches ) ) {
			return $this->include_path( $matches[1] );
		}

		// Hook calls such as do_action('init') carry their argument, only the function name matters.
		$frame = (string) preg_replace( '/\(.*\)$/', '', $frame );

		if ( preg_match( '/^([\w\\\\]+)(?:->|::)(\w+)$/', $frame, $matches ) ) {
			return $this->method_file( $matches[1], $matches[2] );
		}

		// Closures and anything else odd do not match, they are left out.
		if ( preg_match( '/^[\w\\\\]+$/', $frame ) ) {
			return $this->function_file( $frame );
		}

		return '';
	}

	/**
	 * Rebuilds the path of an included file.
	 *
	 * WordPress cuts ABSPATH and WP_CONTENT_DIR from these paths, so a leading slash marks a file in wp-content.
	 *
	 * @param string $path Path as written in the call stack.
	 *
	 * @return string Absolute path.
	 */
	private function include_path( string $path ): string {
		return '/' === $path[0] ? WP_CONTENT_DIR . $path : ABSPATH . $path;
	}

	/**
	 * Finds the file of a method.
	 *
	 * @param string $class_name Class name from the stack.
	 * @param string $method     Method name from the stack.
	 *
	 * @return string Absolute path, or an empty string when unknown.
	 */
	private function method_file( string $class_name, string $method ): string {
		// Never autoload: names come from a saved text, and only code that already ran can have asked for a query.
		if ( ! class_exists( $class_name, false ) || ! method_exists( $class_name, $method ) ) {
			return '';
		}

		// The database layer (wpdb or a drop-in extending it) runs the query, it is not who asked for it.
		if ( is_a( $class_name, 'wpdb', true ) ) {
			return '';
		}

		try {
			return (string) ( new ReflectionMethod( $class_name, $method ) )->getFileName();
		} catch ( ReflectionException $e ) {
			return '';
		}
	}

	/**
	 * Finds the file of a function.
	 *
	 * @param string $function_name Function name from the stack.
	 *
	 * @return string Absolute path, or an empty string for unknown and built-in PHP functions.
	 */
	private function function_file( string $function_name ): string {
		if ( ! function_exists( $function_name ) ) {
			return '';
		}

		try {
			return (string) ( new ReflectionFunction( $function_name ) )->getFileName();
		} catch ( ReflectionException $e ) {
			return '';
		}
	}
}
