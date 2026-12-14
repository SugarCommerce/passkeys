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
 * editor (`edd_profile_editor_after`), and on the checkout's login form
 * (`edd_checkout_login_fields_after`). EDD can load that form after the
 * page, so on the checkout the button's script is loaded up front and
 * picks the button up when it arrives.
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
		add_action( 'edd_profile_editor_after', array( $this, 'profile_section' ) );
		add_action( 'edd_checkout_login_fields_after', array( $this, 'login_button' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'checkout_scripts' ) );
	}

	/**
	 * The Passkeys section under EDD's profile editor, in a box titled
	 * like the editor's own (a fieldset and its legend), so it reads as
	 * part of the page.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function profile_section(): void {
		ob_start();
		$this->account();
		$section = (string) ob_get_clean();

		if ( '' === trim( $section ) ) {
			return;
		}

		printf(
			'<fieldset class="edd-profile-passkeys"><legend>%s</legend>%s</fieldset>',
			esc_html__( 'Passkeys', 'sugarcommerce' ),
			$section // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the templates.
		);
	}

	/**
	 * The button's script and style on the checkout, ready for a login form
	 * EDD loads later.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function checkout_scripts(): void {
		if ( function_exists( 'edd_is_checkout' ) && edd_is_checkout() && $this->login->wanted() ) {
			$this->login->enqueue();
		}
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

	/**
	 * The account section's filter calls EDD `edd`.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	protected function name(): string {
		return 'edd';
	}

	/**
	 * EDD's table and its buttons, in the colour its settings choose.
	 *
	 * @since 1.0.0
	 *
	 * @return array{table_class: string, button_class: string}
	 */
	protected function look(): array {
		$colour = function_exists( 'edd_get_button_color_class' ) ? (string) edd_get_button_color_class() : '';

		return array(
			'table_class'  => 'edd-table',
			'button_class' => trim( 'edd-submit button ' . $colour ),
		);
	}
}
