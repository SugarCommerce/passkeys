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
use SugarCommerce\Passkeys\Screens\Manage;
use SugarCommerce\Passkeys\Screens\Templates;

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
	 * @param Login  $login   The login button.
	 * @param Manage $manage  The front-end Passkeys section.
	 * @param string $context The plugin's prefix, for filters.
	 */
	public function __construct(
		protected readonly Login $login,
		protected readonly Manage $manage,
		protected readonly string $context,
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
			$this->login->button( $this->fields() + array( 'fallback' => self::fallback() ) );
		}
	}

	/**
	 * The shop's name, for the account section's filter.
	 *
	 * @since 1.0.0
	 *
	 * @return string `woocommerce` or `edd`.
	 */
	abstract protected function name(): string;

	/**
	 * The shop's own classes for the list and its buttons, so the section
	 * looks like the rest of its account page.
	 *
	 * @since 1.0.0
	 *
	 * @return array{table_class: string, button_class: string}
	 */
	abstract protected function look(): array;

	/**
	 * The Passkeys section, on the shop's account page: the front-end one
	 * (Screens\Manage), compact and in the shop's look. Only for someone
	 * signed in; the shop shows a visitor its own login form.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function account(): void {
		if ( ! is_user_logged_in() ) {
			return;
		}

		/**
		 * Filter how the Passkeys section is drawn on a shop's account page:
		 * Manage::html()'s settings, such as `compact` false for the whole
		 * section, or `dates` and `buttons`.
		 *
		 * @param array<string, mixed> $args The settings.
		 * @param string               $shop `woocommerce` or `edd`.
		 *
		 * @since 1.0.0
		 */
		$args = (array) apply_filters(
			$this->context . '_shop_account_section',
			array(
				'compact'    => true,
				'signed_out' => 'none',
			) + $this->look(),
			$this->name()
		);

		// Never a preview from here: that is the editor's.
		unset( $args['preview'] );

		echo $this->manage->html( $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the templates.
	}

	/**
	 * Where a customer lands, signed in, when the form names nowhere: this
	 * page, or -- for a form the shop loads later through admin-ajax.php,
	 * as EDD's checkout login is -- the page that asked for it.
	 *
	 * @return string
	 */
	private static function fallback(): string {
		if ( wp_doing_ajax() ) {
			$referer = wp_get_referer();

			return false !== $referer ? $referer : home_url( '/' );
		}

		return Templates::current_url();
	}
}
