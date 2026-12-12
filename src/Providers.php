<?php
/**
 * Which device or password manager made a passkey.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys;

/**
 * Names an authenticator from its AAGUID: "Apple Passwords", "1Password",
 * "YubiKey 5 Series with NFC".
 *
 * For a label only. The AAGUID is the authenticator's own unverified claim
 * (no attestation is checked), and many report all zeros to keep their
 * make private -- those have no name.
 *
 * The list is data/providers.php, refreshed with bin/data/providers.sh.
 *
 *     Providers::name( $passkey->aaguid ); // "Apple Passwords", or ''
 *
 * @since 1.0.0
 */
final class Providers {

	/**
	 * The list, once read.
	 *
	 * @var array<string, string>|null
	 */
	private static ?array $names = null;

	/**
	 * The name for an AAGUID.
	 *
	 * @since 1.0.0
	 *
	 * @param string $aaguid A UUID, any case.
	 *
	 * @return string The name, or '' when unknown.
	 */
	public static function name( string $aaguid ): string {
		self::$names ??= require dirname( __DIR__ ) . '/data/providers.php';

		return self::$names[ strtolower( $aaguid ) ] ?? '';
	}
}
