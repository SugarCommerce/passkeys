<?php
/**
 * The browser client, and the words it shows.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Screens;

use SugarCommerce\Plugin\Assets;

/**
 * Registers passkeys.js once per plugin, and holds every sentence the
 * scripts show, translated here so the scripts carry none.
 *
 * @since 1.0.0
 */
final class Scripts {

	/**
	 * Register the client and return its handle.
	 *
	 * @since 1.0.0
	 *
	 * @param string $context The plugin's prefix.
	 *
	 * @return string The handle.
	 */
	public static function client( string $context ): string {
		$handle = $context . '-passkeys-client';

		if ( ! wp_script_is( $handle, 'registered' ) ) {
			Assets::register_script( $handle, __FILE__, 'js/passkeys.js' );
		}

		return $handle;
	}

	/**
	 * The client's address, for a page that fetches it only when it is
	 * wanted -- a checkout whose sign-in is a step of its own -- with
	 * `import()`. It puts itself on `window` either way.
	 *
	 * @since 1.1.0
	 *
	 * @param string $context The plugin's prefix.
	 *
	 * @return string '' when the file is not there.
	 */
	public static function client_url( string $context ): string {
		$script = wp_scripts()->query( self::client( $context ) );

		if ( ! $script || ! is_string( $script->src ) ) {
			return '';
		}

		return $script->ver ? add_query_arg( 'ver', (string) $script->ver, $script->src ) : $script->src;
	}

	/**
	 * Load the Passkeys section's script and styles (profile.js, with the
	 * client, and passkeys.css): for a section drawn by a plugin of its
	 * own, such as an owner type's (Owners\Screen).
	 *
	 * @since 1.1.0
	 *
	 * @param string $context The plugin's prefix.
	 *
	 * @return void
	 */
	public static function manage( string $context ): void {
		Assets::enqueue_script( $context . '-passkeys-profile', __FILE__, 'js/profile.js', array( self::client( $context ) ) );
		Assets::enqueue_style( $context . '-passkeys', __FILE__, 'css/passkeys.css' );
	}

	/**
	 * The words the scripts show.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	public static function words(): array {
		return array(
			'unsupported' => __( 'This browser cannot use passkeys.', 'sugarcommerce' ),
			'exists'      => __( 'This device already has a passkey for your account.', 'sugarcommerce' ),
			'browser'     => __( 'The browser could not use a passkey. Please try again.', 'sugarcommerce' ),
			'blocked'     => __( 'Your browser did not show a passkey prompt. Please try again. If it still does not appear, close the browser completely and open it again. A security warning in the address bar, or a password manager extension, can also stop it.', 'sugarcommerce' ),
			'distrusted'  => __( 'Your browser does not trust this site\'s security certificate, so it will not use a passkey here. If the certificate was only just fixed, close the browser completely and open it again.', 'sugarcommerce' ),
			'confirm'     => __( 'Confirm with a passkey', 'sugarcommerce' ),
			'confirmed'   => __( 'Confirmed. Now make your change again.', 'sugarcommerce' ),
			'cancelled'   => __( 'No passkey was used: the prompt was closed or timed out.', 'sugarcommerce' ),
			'generic'     => __( 'Something went wrong. Please try again.', 'sugarcommerce' ),
			'unexpected'  => __( 'This site did not answer as expected. Try again, or sign in another way.', 'sugarcommerce' ),
			'working'     => __( 'Waiting for your passkey…', 'sugarcommerce' ),
			'signed_in'   => __( 'Signed in. Taking you there…', 'sugarcommerce' ),
			'adding'      => __( 'Follow the prompt on your device…', 'sugarcommerce' ),
			'added'       => __( 'Passkey added.', 'sugarcommerce' ),
			'revoked'     => __( 'Passkey revoked.', 'sugarcommerce' ),
			'renamed'     => __( 'Passkey renamed.', 'sugarcommerce' ),
			'revoke_ask'  => __( 'Revoke this passkey? It will no longer sign in, and anywhere it is signed in will be signed out.', 'sugarcommerce' ),
			'rename'      => __( 'Rename', 'sugarcommerce' ),
			'revoke'      => __( 'Revoke', 'sugarcommerce' ),
			'save'        => __( 'Save', 'sugarcommerce' ),
			'cancel'      => __( 'Cancel', 'sugarcommerce' ),
			'never'       => __( 'Never', 'sugarcommerce' ),
			'synced'      => __( 'Synced passkey', 'sugarcommerce' ),
			'device'      => __( 'On one device', 'sugarcommerce' ),
			'none'        => __( 'No passkeys yet.', 'sugarcommerce' ),
			'only_title'      => __( 'Passwords', 'sugarcommerce' ),
			'only_label'      => __( 'Sign in with passkeys only', 'sugarcommerce' ),
			'only_help'       => __( 'Your password stops working everywhere, so nobody can phish it or guess it. If you lose your passkeys, a recovery code gets you in.', 'sugarcommerce' ),
			'only_required'   => __( 'Your role signs in with passkeys only.', 'sugarcommerce' ),
			'only_not_ready'  => __( 'First add a second passkey or make recovery codes, so losing one passkey cannot lock you out.', 'sugarcommerce' ),
			'only_no_passkey' => __( 'Until you add a passkey, your password still works.', 'sugarcommerce' ),
			'only_on'         => __( 'Passkeys only is on: your password no longer works.', 'sugarcommerce' ),
			'only_off'        => __( 'Your password works again.', 'sugarcommerce' ),
			'other_on'        => __( 'This account signs in with passkeys only.', 'sugarcommerce' ),
			'other_required'  => __( 'Their role signs in with passkeys only. To let them use their password again, revoke their passkeys.', 'sugarcommerce' ),
			'other_allow'     => __( 'Let them use their password again', 'sugarcommerce' ),
			'codes_title'     => __( 'Recovery codes', 'sugarcommerce' ),
			'codes_help'      => __( 'Lost every passkey? Type one of these in the password box to sign in. Each works once.', 'sugarcommerce' ),
			'codes_none'      => __( 'No recovery codes yet.', 'sugarcommerce' ),
			'codes_one'       => __( '1 recovery code left.', 'sugarcommerce' ),
			/* translators: %d: how many recovery codes are left. */
			'codes_many'      => __( '%d recovery codes left.', 'sugarcommerce' ),
			'codes_make'      => __( 'Make Recovery Codes', 'sugarcommerce' ),
			'codes_first'     => __( 'Add a passkey first: a recovery code is for the day you cannot use it.', 'sugarcommerce' ),
			'codes_remake'    => __( 'Make New Codes', 'sugarcommerce' ),
			'codes_confirm'   => __( 'Your old recovery codes will stop working. Make new ones?', 'sugarcommerce' ),
			'codes_shown'     => __( 'Save these somewhere safe, such as your password manager. They will not be shown again.', 'sugarcommerce' ),
			'codes_made'      => __( 'Recovery codes made.', 'sugarcommerce' ),
			'copy'            => __( 'Copy', 'sugarcommerce' ),
			'copied'          => __( 'Copied', 'sugarcommerce' ),
			'download'        => __( 'Download', 'sugarcommerce' ),
			'details'     => __( 'Show more details', 'sugarcommerce' ),
			'reauth'      => __( 'Confirm it is you', 'sugarcommerce' ),
			'framed'      => __( 'Open this page on its own, not inside another site, to manage your passkeys.', 'sugarcommerce' ),
		);
	}
}
