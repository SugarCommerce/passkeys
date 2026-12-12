<?php
/**
 * The front-end and notice markup, in template files a theme can copy.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Screens;

use SugarCommerce\Templates\Loader;

/**
 * One loader per context (sugarcommerce/templates) over this library's
 * `templates/` folder. A theme overrides a template by copying it to
 * `{theme}/{context-with-dashes}/` -- `simple-passkeys/login/form.php` for
 * the context `simple_passkeys` -- and `{CONTEXT}_TEMPLATE_DEBUG_MODE`
 * ignores every copy.
 *
 * @since 1.0.0
 */
final class Templates {

	/**
	 * The templates' version: raised whenever a theme's copy should follow
	 * a change to the markup.
	 *
	 * @since 1.0.0
	 */
	public const string VERSION = '1.0.0';

	/**
	 * The loaders made, by context.
	 *
	 * @var array<string, Loader>
	 */
	private static array $loaders = array();

	/**
	 * The loader for a context.
	 *
	 * @since 1.0.0
	 *
	 * @param string $context The plugin's prefix.
	 *
	 * @return Loader
	 */
	public static function loader( string $context ): Loader {
		$debug = strtoupper( $context ) . '_TEMPLATE_DEBUG_MODE';

		return self::$loaders[ $context ] ??= new Loader(
			$context,
			dirname( __DIR__, 2 ) . '/templates/',
			str_replace( '_', '-', $context ) . '/',
			self::VERSION,
			defined( $debug ) && constant( $debug )
		);
	}

	/**
	 * The address being shown: where a visitor signing in from it lands
	 * again, signed in.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function current_url(): string {
		$path = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- esc_url_raw() is the sanitising; the sign-in route validates it again.

		return set_url_scheme( 'http://' . wp_parse_url( home_url(), PHP_URL_HOST ) . $path );
	}
}
