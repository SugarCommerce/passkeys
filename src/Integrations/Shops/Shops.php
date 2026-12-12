<?php
/**
 * Passkeys on a shop's own login form and account page.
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
 * Customers sign in on the shop's pages, never wp-login.php, and manage
 * their account there too. WooCommerce and Easy Digital Downloads each get
 * the "Sign in with a passkey" button on their login forms and the
 * Passkeys section on their account page; a site without the shop has
 * none of its hooks fire, so both are always hooked.
 *
 *     ( new Shops( $login, $profile, 'myplugin' ) )->hooks();
 *
 * Each can be turned off: `{context}_shop_integrations` answers which
 * (`woocommerce`, `edd`).
 *
 * @since 1.0.0
 */
final class Shops {

	/**
	 * Make one.
	 *
	 * @since 1.0.0
	 *
	 * @param Login   $login   The login button.
	 * @param Profile $profile The Passkeys section.
	 * @param string  $context The plugin's prefix, for the filter.
	 */
	public function __construct(
		private readonly Login $login,
		private readonly Profile $profile,
		private readonly string $context,
	) {}

	/**
	 * Hook in.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function hooks(): void {
		/**
		 * Filter which shops get passkeys on their login form and account page.
		 *
		 * @param string[] $shops `woocommerce` and `edd`.
		 *
		 * @since 1.0.0
		 */
		$shops = (array) apply_filters( $this->context . '_shop_integrations', array( 'woocommerce', 'edd' ) );

		if ( in_array( 'woocommerce', $shops, true ) ) {
			add_action( 'woocommerce_login_form_end', array( $this, 'woocommerce_login' ) );
			add_action( 'woocommerce_after_edit_account_form', array( $this, 'account' ) );
		}

		if ( in_array( 'edd', $shops, true ) ) {
			add_action( 'edd_login_fields_after', array( $this, 'edd_login' ) );
			add_action( 'edd_profile_editor_after', array( $this, 'account' ) );
		}
	}

	/**
	 * The button on WooCommerce's login forms: My Account's and the checkout's.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function woocommerce_login(): void {
		if ( $this->login->wanted() ) {
			$this->login->button(
				array(
					'username' => '#username',
					'redirect' => 'input[name="redirect"]',
					'fallback' => self::here(),
					'class'    => 'woocommerce-button button',
				)
			);
		}
	}

	/**
	 * The button on Easy Digital Downloads' login form and block.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function edd_login(): void {
		if ( $this->login->wanted() ) {
			$this->login->button(
				array(
					'username' => '#edd_user_login',
					'redirect' => 'input[name="edd_redirect"]',
					'fallback' => self::here(),
					'class'    => 'button edd-submit',
				)
			);
		}
	}

	/**
	 * The Passkeys section under the shop's account details.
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
