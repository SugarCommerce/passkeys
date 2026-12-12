<?php
/**
 * Passkeys on WooCommerce's login forms and My Account.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Integrations\Shops;

/**
 * The button on My Account's and the checkout's login forms
 * (`woocommerce_login_form_end`), and the Passkeys section under Account
 * details (`woocommerce_after_edit_account_form`).
 *
 * @since 1.0.0
 */
final class WooCommerce extends Shop {

	/**
	 * Hook in.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'woocommerce_login_form_end', array( $this, 'login_button' ) );
		add_action( 'woocommerce_after_edit_account_form', array( $this, 'account' ) );
	}

	/**
	 * WooCommerce's login form fields.
	 *
	 * @since 1.0.0
	 *
	 * @return array{username: string, redirect: string, class: string}
	 */
	protected function fields(): array {
		return array(
			'username' => '#username',
			'redirect' => 'input[name="redirect"]',
			'class'    => 'woocommerce-button button',
		);
	}
}
