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

use SugarCommerce\Passkeys\AccountBlocks;
use SugarCommerce\Passkeys\Ceremony\Authentication;
use SugarCommerce\Passkeys\Ceremony\Expected;
use SugarCommerce\Passkeys\Challenges;
use SugarCommerce\Passkeys\Failure;
use SugarCommerce\Passkeys\Models\Passkey;
use SugarCommerce\Passkeys\Models\SignIn;
use SugarCommerce\Passkeys\Options\RequestOptions;
use SugarCommerce\Passkeys\Owners\Owner;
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
 * A refusal never names an account, and nothing is said of one until a
 * passkey of its own has answered: the code says which check failed, for
 * scripts and logs, and a credential ID cannot be guessed, so no code
 * tells a stranger whether an account, or a passkey, exists.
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

			// Only a WordPress account's: another owner type's passkey
			// (Owners\Engine) never signs an account in, even from a shared store.
			$owner = null !== $passkey && Owner::USER === $passkey->owner ? get_userdata( $passkey->owner_id ) : false;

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

		// A whole sign-in, not a second step after a password that was already asked.
		$barred = null === $user ? $this->barred( $owner ) : null;

		if ( null !== $barred ) {
			return $this->refused( $barred );
		}

		return new SignIn( $owner, $this->store->get( $passkey->id ) ?? $passkey, $assertion->verified );
	}

	/**
	 * Why an account whose passkey answered may not sign in all the same,
	 * or null: what WordPress and other plugins say about the account
	 * itself, as a password sign-in would be told.
	 *
	 * A network's spam mark, as core checks it; a `user_status` other than
	 * 0, where BuddyPress and others mark a spammer or an account not yet
	 * activated; then `wp_authenticate_user`, where plugins that approve,
	 * verify, lock or suspend accounts refuse a sign-in -- asked with no
	 * password, since none was typed. Only ever asked once the passkey, or
	 * a recovery code, is verified, so the answer says nothing to anyone
	 * but its holder.
	 *
	 * Not the whole `authenticate` filter: captchas and other plugins'
	 * second steps answer there for a form that was never filled in, and
	 * would refuse every passkey. A plugin that keeps accounts out only
	 * there says so through `{context}_passkey_barred`.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user The account.
	 *
	 * @return WP_Error|null
	 */
	public function barred( WP_User $user ): ?WP_Error {
		$verdict = wp_authenticate_spam_check( $user );

		if ( ! is_wp_error( $verdict ) && 0 !== (int) ( $user->user_status ?? 0 ) ) {
			$verdict = new WP_Error( 'inactive', '' );
		}

		if ( ! is_wp_error( $verdict ) ) {
			/** This filter is documented in wp-includes/user.php */
			$verdict = apply_filters( 'wp_authenticate_user', $user, '' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's own hook, asked as core asks it.
		}

		if ( ! is_wp_error( $verdict ) ) {
			/**
			 * Filter the `authenticate` handlers asked about an account's
			 * standing: plugins that keep their block there and not on
			 * `wp_authenticate_user`. A function's name, or `Class::method`.
			 * Only one that reads the account alone belongs here: a captcha
			 * or a second step would refuse every passkey.
			 *
			 * @param string[] $handlers The handlers (AccountBlocks::HANDLERS).
			 * @param WP_User  $user     The account.
			 *
			 * @since 1.0.0
			 */
			$handlers = apply_filters( $this->context . '_passkey_account_checks', AccountBlocks::HANDLERS, $user );
			$verdict  = AccountBlocks::ask( $user, is_array( $handlers ) ? $handlers : array() );
		}

		$refusal = null;

		if ( is_wp_error( $verdict ) ) {
			$message = trim( wp_strip_all_tags( $verdict->get_error_message() ) );
			$refusal = $this->error( 'barred', '' !== $message ? $message : __( 'This account cannot sign in.', 'sugarcommerce' ), 403 );
		}

		/**
		 * Filter the refusal for an account that may not sign in with its
		 * passkey: null to let it in, a WP_Error to keep it out.
		 *
		 * @param WP_Error|null $refusal What WordPress and other plugins said.
		 * @param WP_User       $user    The account.
		 *
		 * @since 1.0.0
		 */
		$refusal = apply_filters( $this->context . '_passkey_barred', $refusal, $user );

		return $refusal instanceof WP_Error ? $refusal : null;
	}
}
