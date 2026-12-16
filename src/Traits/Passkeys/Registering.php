<?php
/**
 * Adding a passkey to an account.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Traits\Passkeys;

use SugarCommerce\Passkeys\Ceremony\Expected;
use SugarCommerce\Passkeys\Ceremony\Registration;
use SugarCommerce\Passkeys\Challenges;
use SugarCommerce\Passkeys\Failure;
use SugarCommerce\Passkeys\Models\Passkey;
use SugarCommerce\Passkeys\Options\CreationOptions;
use SugarCommerce\Passkeys\Protocol\ClientData;
use SugarCommerce\Passkeys\Protocol\Credential;
use SugarCommerce\Passkeys\Providers;
use SugarCommerce\Passkeys\Reason;
use WP_Error;
use WP_User;

/**
 * Creation options, and verifying and keeping what the browser sends back.
 *
 * Only the account's owner adds a passkey to it, and only soon after
 * signing in (the `recent` setting): a session cookie left on a shared
 * computer, or stolen, is not enough to plant a passkey of the attacker's
 * own.
 *
 * @since 1.0.0
 */
trait Registering {

	/**
	 * What the browser needs to make a passkey for this account.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user The account: the person signed in.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function creation_options( WP_User $user ): array|WP_Error {
		$refused = $this->may_add( $user );

		if ( null !== $refused ) {
			return $refused;
		}

		$existing = array_map(
			static fn( Passkey $passkey ): array => array(
				'id'         => $passkey->credential_id,
				'transports' => $passkey->transports,
			),
			$this->store->for_user( $user->ID )
		);

		return CreationOptions::build(
			$this->site(),
			$this->challenges->issue( Challenges::CREATE, $user->ID ),
			$this->handles->for_user( $user->ID ),
			$user->user_login,
			'' !== $user->display_name ? $user->display_name : $user->user_login,
			$existing
		);
	}

	/**
	 * Verify a new passkey and keep it.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User                     $user   The account: the person signed in.
	 * @param array<string, mixed>|string $posted The credential, as the browser's toJSON() gave it.
	 * @param string                      $name   What the owner calls it; the device's name when empty.
	 *
	 * @return Passkey|WP_Error
	 */
	public function register( WP_User $user, array|string $posted, string $name = '' ): Passkey|WP_Error {
		$refused = $this->may_add( $user );

		if ( null !== $refused ) {
			return $this->refused( $refused );
		}

		try {
			$credential = is_array( $posted ) ? Credential::from_array( $posted ) : Credential::from_json( $posted );
			$challenge  = ClientData::parse( $credential->binary( 'clientDataJSON' ) )->challenge;

			if ( ! $this->challenges->spend( $challenge, Challenges::CREATE, $user->ID ) ) {
				return $this->refused( $this->expired() );
			}

			$new = Registration::verify( $credential, new Expected( $this->site(), $challenge ) );
		} catch ( Failure $failure ) {
			return $this->refuse( $failure );
		}

		$passkey = new Passkey(
			id: 0,
			owner_id: $user->ID,
			credential_id: $new->credential_id,
			public_key: $new->public_key,
			algorithm: $new->algorithm->value,
			sign_count: $new->sign_count,
			transports: $new->transports,
			aaguid: $new->aaguid,
			backup_eligible: $new->backup_eligible,
			backed_up: $new->backed_up,
			name: $this->name( $name, Providers::describe( $new->aaguid, $new->transports, $new->backup_eligible ) ),
			created_at: self::now(),
		);

		// Steps 26-27: a credential ID already on any account is refused,
		// by the store's unique index.
		$id = $this->store->add( $passkey );

		if ( 0 === $id ) {
			return $this->refused( $this->error( 'exists', __( 'That passkey is already registered.', 'sugarcommerce' ), 409 ) );
		}

		$passkey = $this->store->get( $id ) ?? $passkey;

		do_action( $this->context . '_passkey_registered', $passkey, $user );

		return $passkey;
	}

	/**
	 * Whether a passkey may be added to an account now: by its owner --
	 * a passkey is made on the device in front of whoever asks -- recently
	 * signed in.
	 *
	 * @param WP_User $user The account.
	 *
	 * @return WP_Error|null A refusal, or null.
	 */
	private function may_add( WP_User $user ): ?WP_Error {
		$unavailable = $this->unavailable();

		if ( null !== $unavailable ) {
			return $unavailable;
		}

		// No more than a list shows whole: a passkey nobody can see is one
		// nobody can remove.
		$most = (int) ( $this->settings['per_account'] ?? 20 );

		if ( $most > 0 && count( $this->store->for_user( $user->ID ) ) >= $most ) {
			return $this->error( 'too_many', __( 'This account has as many passkeys as it can hold. Remove one that is no longer used first.', 'sugarcommerce' ), 409 );
		}

		// Accepting an invite: the link is the proof, as a reset link is.
		if ( 0 !== $user->ID && $this->inviting === $user->ID ) {
			return null;
		}

		if ( 0 === $user->ID || get_current_user_id() !== $user->ID ) {
			return $this->error( 'not_owner', __( 'Only the account holder can add a passkey, from their own device.', 'sugarcommerce' ), 403 );
		}

		return $this->may_change( $user );
	}

	/**
	 * A name to keep: the owner's, cleaned and cut, or the device's.
	 *
	 * @param string $name   As typed.
	 * @param string $maker What made it (Providers::describe()), used when no name is given.
	 *
	 * @return string
	 */
	private function name( string $name, string $maker ): string {
		$name = trim( sanitize_text_field( $name ) );

		if ( '' === $name ) {
			$name = $maker;
		}

		if ( '' === $name ) {
			$name = __( 'Passkey', 'sugarcommerce' );
		}

		return mb_substr( $name, 0, self::MAX_NAME );
	}

	/**
	 * The refusal for a challenge that was never issued, was spent, or ran out.
	 *
	 * @return WP_Error
	 */
	private function expired(): WP_Error {
		return $this->error( Reason::WrongChallenge->value, __( 'That took too long. Please try again.', 'sugarcommerce' ), 403 );
	}
}
