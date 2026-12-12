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

namespace SugarCommerce\Passkeys\Traits\Passkeys;

use SugarCommerce\Passkeys\Ceremony\Authentication;
use SugarCommerce\Passkeys\Ceremony\Expected;
use SugarCommerce\Passkeys\Challenges;
use SugarCommerce\Passkeys\Failure;
use SugarCommerce\Passkeys\Models\Passkey;
use SugarCommerce\Passkeys\Models\SignIn;
use SugarCommerce\Passkeys\Options\RequestOptions;
use SugarCommerce\Passkeys\Protocol\ClientData;
use SugarCommerce\Passkeys\Protocol\Credential;
use SugarCommerce\Passkeys\Reason;
use WP_Error;
use WP_User;

/**
 * Request options, and verifying the passkey the browser answers with.
 *
 * With no account given, any passkey for the site may answer and its user
 * handle says whose it is: a whole sign-in, so the user must have been
 * verified. With an account given -- a second step after its password --
 * only its passkeys may answer, and verification is not required.
 *
 * Every refusal reads the same to the person whatever went wrong, so the
 * answer never says whether a passkey, or an account, exists.
 *
 * @since 1.0.0
 */
trait SigningIn {

	/**
	 * What the browser needs to sign in.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User|null $user        For a second step, the account whose passkeys may answer.
	 * @param bool|null    $verify_user Require user verification (a face, a fingerprint, a PIN);
	 *                                  by default only for a whole sign-in, not a second step.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function request_options( ?WP_User $user = null, ?bool $verify_user = null ): array|WP_Error {
		$limited = $this->limited( 'options' );

		if ( null !== $limited ) {
			return $limited;
		}

		$allowed = array();

		if ( null !== $user ) {
			$allowed = array_map(
				static fn( Passkey $passkey ): array => array(
					'id'         => $passkey->credential_id,
					'transports' => $passkey->transports,
				),
				$this->store->for_user( $user->ID )
			);
		}

		return RequestOptions::build( $this->site(), $this->challenges->issue( Challenges::GET, $user?->ID ?? 0 ), $allowed, $verify_user ?? null === $user );
	}

	/**
	 * Verify a sign-in. Makes no session: hand the result to log_in().
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed>|string $posted The credential, as the browser's toJSON() gave it.
	 * @param WP_User|null                $user        For a second step, the account it must be.
	 * @param bool|null                   $verify_user Require user verification; by default only
	 *                                                 for a whole sign-in.
	 *
	 * @return SignIn|WP_Error
	 */
	public function authenticate( array|string $posted, ?WP_User $user = null, ?bool $verify_user = null ): SignIn|WP_Error {
		$limited = $this->limited( 'sign_in' );

		if ( null !== $limited ) {
			return $this->refused( $limited );
		}

		try {
			$credential = is_array( $posted ) ? Credential::from_array( $posted ) : Credential::from_json( $posted );
			$challenge  = ClientData::parse( $credential->binary( 'clientDataJSON' ) )->challenge;

			if ( ! $this->challenges->spend( $challenge, Challenges::GET, $user?->ID ?? 0 ) ) {
				return $this->refused( $this->expired() );
			}

			$passkey = $this->store->find( $credential->id );
			$owner   = null !== $passkey ? get_userdata( $passkey->user_id ) : false;

			if ( null === $passkey || ! $owner instanceof WP_User || ( null !== $user && $owner->ID !== $user->ID ) ) {
				throw new Failure( Reason::WrongCredential, 'no passkey with that ID for this sign-in' );
			}

			$allowed = null !== $user ? array_map( static fn( Passkey $mine ): string => $mine->credential_id, $this->store->for_user( $user->ID ) ) : array();

			$assertion = Authentication::verify(
				$credential,
				new Expected( $this->site(), $challenge, $verify_user ?? null === $user ),
				$passkey->stored( $this->handles->existing( $owner->ID ) ),
				$allowed
			);
		} catch ( Failure $failure ) {
			return $this->refuse( $failure );
		}

		$now = self::now();
		$this->store->touch( $passkey->id, $assertion->sign_count, $assertion->backed_up, $now );

		return new SignIn( $owner, $this->store->get( $passkey->id ) ?? $passkey, $assertion->verified );
	}
}
