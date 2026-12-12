<?php
/**
 * Signing in with a passkey.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Ceremony;

use SugarCommerce\Passkeys\Cose\PublicKey;
use SugarCommerce\Passkeys\Failure;
use SugarCommerce\Passkeys\Models\Assertion;
use SugarCommerce\Passkeys\Models\StoredPasskey;
use SugarCommerce\Passkeys\Protocol\AuthenticatorData;
use SugarCommerce\Passkeys\Protocol\ClientData;
use SugarCommerce\Passkeys\Protocol\Credential;
use SugarCommerce\Passkeys\Reason;

/**
 * Verifies a sign-in (WebAuthn Level 3, section 7.2, "Verifying an
 * Authentication Assertion") against the passkey the site stored.
 *
 * The caller looks the passkey up by `$credential->id` first -- an ID
 * nobody registered is a failed sign-in before this runs -- and passes it
 * in. Its user handle must match the one the authenticator returns, so a
 * passkey can only ever sign in the account it was made for.
 *
 * A counter that does not go up is refused (step 22): two keys answering
 * for one credential means one is a copy. Synced passkeys keep the counter
 * at zero and are never caught by this.
 *
 * What the caller still owes (step 24): store the new counter and backup
 * state from the result.
 *
 *     $passkey   = $store->find( $credential->id );
 *     $assertion = Authentication::verify( $credential, $expected, $passkey );
 *
 * @since 1.0.0
 */
final class Authentication {

	/**
	 * Verify a sign-in.
	 *
	 * @since 1.0.0
	 *
	 * @param Credential    $credential The browser's response.
	 * @param Expected      $expected   The site and the challenge issued.
	 * @param StoredPasskey $passkey    The passkey stored under the credential's ID.
	 * @param string[]      $allowed    The credential IDs offered, raw, when the account was known; empty for "any of mine".
	 *
	 * @return Assertion
	 *
	 * @throws Failure At the first check that does not hold.
	 */
	public static function verify( Credential $credential, Expected $expected, StoredPasskey $passkey, array $allowed = array() ): Assertion {
		// Step 5: one of the passkeys offered, when some were.
		if ( array() !== $allowed ) {
			Failure::unless( in_array( $credential->id, $allowed, true ), Reason::WrongCredential, 'not one of the credentials offered' );
		}

		// Steps 6-7: the passkey stored is this credential, and belongs to
		// the user the authenticator names. A discoverable sign-in has no
		// other way to say whose it is, so the handle must be there.
		Failure::unless( hash_equals( $passkey->credential_id, $credential->id ), Reason::WrongCredential, 'stored passkey is another credential' );

		$handle = $credential->optional( 'userHandle' );

		if ( array() === $allowed ) {
			Failure::unless( null !== $handle, Reason::WrongUser, 'no user handle' );
		}

		if ( null !== $handle ) {
			Failure::unless( hash_equals( $passkey->user_handle, $handle ), Reason::WrongUser );
		}

		// Steps 8-14: the client data.
		$client = ClientData::parse( $credential->binary( 'clientDataJSON' ) );
		Checks::client( $client, 'webauthn.get', $expected );

		// Steps 15-19: the site, presence, verification, backup flags --
		// and a passkey that could not sync when made cannot now.
		$data = AuthenticatorData::parse( $credential->binary( 'authenticatorData' ) );
		Checks::authenticator( $data, $expected );
		Failure::unless( $passkey->backup_eligible === $data->has( AuthenticatorData::BACKUP_ELIGIBLE ), Reason::BackupFlags, 'BE changed' );

		// Steps 20-21: the signature, over the authenticator data and the
		// hash of the client data.
		$key = PublicKey::from_cose( $passkey->public_key );
		Failure::unless( $key->verify( $data->raw . $client->hash(), $credential->binary( 'signature' ) ), Reason::BadSignature );

		// Step 22: the counter.
		if ( 0 !== $data->sign_count || 0 !== $passkey->sign_count ) {
			Failure::unless( $data->sign_count > $passkey->sign_count, Reason::Cloned, $data->sign_count . ' after ' . $passkey->sign_count );
		}

		return new Assertion(
			credential_id: $passkey->credential_id,
			sign_count: $data->sign_count,
			backed_up: $data->has( AuthenticatorData::BACKED_UP ),
			verified: $data->has( AuthenticatorData::USER_VERIFIED ),
		);
	}
}
