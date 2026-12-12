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
			'generic'     => __( 'Something went wrong. Please try again.', 'sugarcommerce' ),
			'working'     => __( 'Waiting for your passkey…', 'sugarcommerce' ),
			'signed_in'   => __( 'Signed in. Taking you there…', 'sugarcommerce' ),
			'adding'      => __( 'Follow the prompt on your device…', 'sugarcommerce' ),
			'added'       => __( 'Passkey added.', 'sugarcommerce' ),
			'removed'     => __( 'Passkey removed.', 'sugarcommerce' ),
			'renamed'     => __( 'Passkey renamed.', 'sugarcommerce' ),
			'confirm'     => __( 'Remove this passkey? You will no longer be able to sign in with it, and anywhere it is signed in will be signed out.', 'sugarcommerce' ),
			'rename'      => __( 'Rename', 'sugarcommerce' ),
			'remove'      => __( 'Remove', 'sugarcommerce' ),
			'save'        => __( 'Save', 'sugarcommerce' ),
			'cancel'      => __( 'Cancel', 'sugarcommerce' ),
			'never'       => __( 'Never', 'sugarcommerce' ),
			'synced'      => __( 'Synced passkey', 'sugarcommerce' ),
			'device'      => __( 'On one device', 'sugarcommerce' ),
			'none'        => __( 'No passkeys yet.', 'sugarcommerce' ),
			'details'     => __( 'Show more details', 'sugarcommerce' ),
			'reauth'      => __( 'Confirm it is you', 'sugarcommerce' ),
		);
	}
}
