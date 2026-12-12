<?php
/**
 * What the browser needs to sign in with a passkey.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Options;

use SugarCommerce\Passkeys\RelyingParty;
use SugarCommerce\Security\Base64Url;

/**
 * PublicKeyCredentialRequestOptionsJSON (WebAuthn section 5.5), ready for
 * `PublicKeyCredential.parseRequestOptionsFromJSON()` in the browser.
 *
 * With no passkeys given it is a discoverable sign-in: the device offers
 * whichever passkeys it holds for the site, and the login form can show
 * them in autofill. With an account's passkeys given -- a second factor
 * after a password -- only those are asked for.
 *
 *     $options = RequestOptions::build( $site, $challenge );
 *
 * @since 1.0.0
 */
final class RequestOptions {

	/**
	 * Build the options.
	 *
	 * @since 1.0.0
	 *
	 * @param RelyingParty                                         $site        The site.
	 * @param string                                               $challenge   The challenge issued, raw.
	 * @param array<int, array{id: string, transports?: string[]}> $allowed     The account's passkeys, IDs raw; empty for any.
	 * @param bool                                                 $verify_user Whether to require user verification.
	 *
	 * @return array<string, mixed>
	 */
	public static function build( RelyingParty $site, string $challenge, array $allowed = array(), bool $verify_user = true ): array {
		return array(
			'challenge'        => Base64Url::encode( $challenge ),
			'timeout'          => CreationOptions::TIMEOUT,
			'rpId'             => $site->id,
			'allowCredentials' => Descriptors::from( $allowed ),
			'userVerification' => $verify_user ? 'required' : 'preferred',
		);
	}
}
