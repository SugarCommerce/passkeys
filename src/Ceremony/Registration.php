<?php
/**
 * Registering a new passkey.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Ceremony;

use SugarCommerce\Passkeys\Cose\PublicKey;
use SugarCommerce\Passkeys\Encoding\ByteString;
use SugarCommerce\Passkeys\Encoding\Cbor;
use SugarCommerce\Passkeys\Failure;
use SugarCommerce\Passkeys\Models\NewPasskey;
use SugarCommerce\Passkeys\Protocol\AuthenticatorData;
use SugarCommerce\Passkeys\Protocol\ClientData;
use SugarCommerce\Passkeys\Protocol\Credential;
use SugarCommerce\Passkeys\Reason;

/**
 * Verifies a registration (WebAuthn Level 3, section 7.1, "Registering a
 * New Credential") and returns the passkey to store.
 *
 * **Attestation is not verified.** This server asks for none, as a site
 * that lets anyone add any passkey should: attestation says which make of
 * authenticator made the key, which matters to a bank that only accepts
 * certified hardware and to nobody else. A browser asked for none sends
 * `none` or strips the statement; when one is sent anyway it is read for
 * its authenticator data and the statement ignored -- the specification's
 * "None" attestation type, accepted by policy (step 24). The AAGUID is then
 * the authenticator's own claim, good for a label like "iCloud Keychain"
 * and never for a decision.
 *
 * What the caller still owes (steps 26-29): refuse a credential ID already
 * registered to anyone, and store the result.
 *
 *     $passkey = Registration::verify( Credential::from_json( $posted ), $expected );
 *
 * @since 1.0.0
 */
final class Registration {

	/**
	 * Verify a registration.
	 *
	 * @since 1.0.0
	 *
	 * @param Credential $credential The browser's response.
	 * @param Expected   $expected   The site and the challenge issued.
	 *
	 * @return NewPasskey
	 *
	 * @throws Failure At the first check that does not hold.
	 */
	public static function verify( Credential $credential, Expected $expected ): NewPasskey {
		// Steps 5-11: the client data.
		$client = ClientData::parse( $credential->binary( 'clientDataJSON' ) );
		Checks::client( $client, 'webauthn.create', $expected );

		// Step 13: the attestation object, for its authenticator data.
		$data = AuthenticatorData::parse( self::authenticator_data( $credential->binary( 'attestationObject' ) ) );

		// Steps 14-17: the site, presence, verification, backup flags.
		Checks::authenticator( $data, $expected );

		Failure::unless( null !== $data->credential_id && null !== $data->public_key, Reason::Malformed, 'no attested credential data' );

		// Step 20: a key type this site offered, and a valid key of it.
		$key = PublicKey::from_cose( $data->public_key );

		// The ID the browser reports must be the one the authenticator made.
		Failure::unless( hash_equals( $data->credential_id, $credential->id ), Reason::WrongCredential, 'id does not match the attested credential' );

		return new NewPasskey(
			credential_id: $data->credential_id,
			public_key: $key->cose,
			algorithm: $key->algorithm,
			sign_count: $data->sign_count,
			aaguid: $data->aaguid(),
			transports: $credential->transports(),
			backup_eligible: $data->has( AuthenticatorData::BACKUP_ELIGIBLE ),
			backed_up: $data->has( AuthenticatorData::BACKED_UP ),
			attachment: $credential->attachment,
		);
	}

	/**
	 * The authenticator data inside an attestation object.
	 *
	 * @param string $object The attestation object, CBOR.
	 *
	 * @return string The authenticator data, raw.
	 *
	 * @throws Failure When it is not an attestation object.
	 */
	private static function authenticator_data( string $object ): string {
		$map = Cbor::decode( $object );

		Failure::unless( is_array( $map ), Reason::Malformed, 'attestation object is not a map' );
		Failure::unless( is_string( $map['fmt'] ?? null ), Reason::Malformed, 'attestation has no fmt' );
		Failure::unless( is_array( $map['attStmt'] ?? null ), Reason::Malformed, 'attestation has no attStmt' );
		Failure::unless( ( $map['authData'] ?? null ) instanceof ByteString, Reason::Malformed, 'attestation has no authData' );

		return $map['authData']->bytes;
	}
}
