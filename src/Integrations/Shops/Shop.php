<?php
/**
 * What every shop integration shares: the button, the account section and
 * where a customer lands.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Integrations\Shops;

use SugarCommerce\Passkeys\Screens\Login;
use SugarCommerce\Passkeys\Screens\Profile;

/**
 * A shop's integration says which of its hooks to use and which fields its
 * login form has; the drawing is the same for every shop.
 *
 * @since 1.0.0
 */
abstract class Shop {

	/**
	 * Make one.
	 *
	 * @since 1.0.0
	 *
	 * @param Login   $login   The login button.
	 * @param Profile $profile The Passkeys section.
	 */
	public function __construct(
		protected readonly Login $login,
		protected readonly Profile $profile,
	) {}

	/**
	 * Hook into the shop's templates.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	abstract public function hooks(): void;

	/**
	 * The shop's login form fields, for Login::button().
	 *
	 * @since 1.0.0
	 *
	 * @return array{username: string, redirect: string, class: string}
	 */
	abstract protected function fields(): array;

	/**
	 * The button, at the end of the shop's login form, once anyone has a
	 * passkey and while nobody is signed in.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function login_button(): void {
		if ( $this->login->wanted() ) {
			$this->login->button( $this->fields() + array( 'fallback' => self::here() ) );
		}
	}

	/**
	 * The Passkeys section, on the shop's account page.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function account(): void {
		if ( is_user_logged_in() ) {
			$this->profile->render( wp_get_current_user() );
		}
	}

	/**
	 * This page: where a customer signing in from it lands again, signed in.
	 *
	 * @return string
	 */
	private static function here(): string {
		$path = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- esc_url_raw() is the sanitising; the sign-in route validates it again.

		return set_url_scheme( 'http://' . wp_parse_url( home_url(), PHP_URL_HOST ) . $path );
	}
}
