<?php
/**
 * What the browser needs to make a passkey.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Options;

use SugarCommerce\Passkeys\Cose\Algorithm;
use SugarCommerce\Passkeys\RelyingParty;
use SugarCommerce\Security\Base64Url;

/**
 * PublicKeyCredentialCreationOptionsJSON (WebAuthn section 5.4), ready for
 * `PublicKeyCredential.parseCreationOptionsFromJSON()` in the browser.
 *
 * Always a discoverable passkey with the user verified -- one that can sign
 * in on its own, without a username -- and no attestation. The passkeys an
 * account already has are excluded, so the same device is not added twice.
 *
 *     $options = CreationOptions::build( $site, $challenge, $handle, 'jo', 'Jo Bloggs', $existing );
 *
 * @since 1.0.0
 */
final class CreationOptions {

	/**
	 * How long the browser waits for the person, in milliseconds.
	 *
	 * @since 1.0.0
	 */
	public const int TIMEOUT = 300000;

	/**
	 * Build the options.
	 *
	 * @since 1.0.0
	 *
	 * @param RelyingParty                                         $site         The site.
	 * @param string                                               $challenge    The challenge issued, raw.
	 * @param string                                               $user_handle  The account's user handle, raw: random, never the user ID.
	 * @param string                                               $name         What identifies the account to its owner, e.g. a username or email.
	 * @param string                                               $display_name A friendlier name.
	 * @param array<int, array{id: string, transports?: string[]}> $existing     The account's passkeys, IDs raw.
	 *
	 * @return array<string, mixed>
	 */
	public static function build( RelyingParty $site, string $challenge, string $user_handle, string $name, string $display_name, array $existing = array() ): array {
		return array(
			'rp'                     => array(
				'id'   => $site->id,
				'name' => $site->name,
			),
			'user'                   => array(
				'id'          => Base64Url::encode( $user_handle ),
				'name'        => $name,
				'displayName' => $display_name,
			),
			'challenge'              => Base64Url::encode( $challenge ),
			'pubKeyCredParams'       => Algorithm::parameters(),
			'timeout'                => self::TIMEOUT,
			'excludeCredentials'     => Descriptors::from( $existing ),
			'authenticatorSelection' => array(
				'residentKey'        => 'required',
				'requireResidentKey' => true,
				'userVerification'   => 'required',
			),
			'attestation'            => 'none',
			'extensions'             => array( 'credProps' => true ),
		);
	}
}
