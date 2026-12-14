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
use SugarCommerce\Passkeys\Screens\Manage;
use SugarCommerce\Passkeys\Screens\Profile;

/**
 * Customers sign in on the shop's pages, never wp-login.php, and manage
 * their account there too. Each shop has its own file (WooCommerce,
 * EasyDigitalDownloads) over what they share (Shop). WooCommerce and Easy Digital Downloads each get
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
	 * Hook in each shop asked for.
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
		$shops  = (array) apply_filters( $this->context . '_shop_integrations', array( 'woocommerce', 'edd' ) );
		$manage = new Manage( $this->profile, $this->context );

		if ( in_array( 'woocommerce', $shops, true ) ) {
			( new WooCommerce( $this->login, $manage, $this->context ) )->hooks();
		}

		if ( in_array( 'edd', $shops, true ) ) {
			( new EasyDigitalDownloads( $this->login, $manage, $this->context ) )->hooks();
		}
	}
}
