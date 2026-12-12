<?php
/**
 * Passkeys on Easy Digital Downloads' login form and profile editor.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Integrations\Shops;

/**
 * The button on the [edd_login] form and the Login block
 * (`edd_login_fields_after`), and the Passkeys section below the profile
 * editor (`edd_profile_editor_after`). Not on the checkout's login form:
 * EDD can load that after the page, when the button's script has already
 * looked for it.
 *
 * @since 1.0.0
 */
final class EasyDigitalDownloads extends Shop {

	/**
	 * Hook in.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'edd_login_fields_after', array( $this, 'login_button' ) );
		add_action( 'edd_profile_editor_after', array( $this, 'account' ) );
	}

	/**
	 * EDD's login form fields.
	 *
	 * @since 1.0.0
	 *
	 * @return array{username: string, redirect: string, class: string}
	 */
	protected function fields(): array {
		return array(
			'username' => '#edd_user_login',
			'redirect' => 'input[name="edd_redirect"]',
			'class'    => 'button edd-submit',
		);
	}
}
