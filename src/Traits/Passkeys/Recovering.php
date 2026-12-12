<?php
/**
 * The ways back into an account that lost its passkeys.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Traits\Passkeys;

use WP_Error;
use WP_User;

/**
 * Recovery codes its owner makes ahead of time (RecoveryCodes keeps them;
 * PasskeysOnly takes one in the password box), and starting the account
 * over, for whoever helps someone who lost everything.
 *
 * @since 1.0.0
 */
trait Recovering {

	/**
	 * New recovery codes for the signed-in account, replacing its old ones.
	 *
	 * Only for an account with a passkey, in a session one of them has
	 * confirmed -- whether or not its password still works. A code signs in
	 * once the password is turned off, so anybody able to make them with
	 * the password alone would keep a way in that outlives it, and that the
	 * owner cannot see.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user The account: only its owner may.
	 *
	 * @return string[]|WP_Error The codes, to show once.
	 */
	public function recovery_codes( WP_User $user ): array|WP_Error {
		if ( 0 === $user->ID || get_current_user_id() !== $user->ID ) {
			return $this->error( 'not_owner', __( 'Only the account holder can make their recovery codes.', 'sugarcommerce' ), 403 );
		}

		if ( array() === $this->store->for_user( $user->ID ) ) {
			return $this->error( 'no_passkey', __( 'Add a passkey first: a recovery code is for the day you cannot use it.', 'sugarcommerce' ), 409 );
		}

		$refused = $this->may_change( $user ) ?? $this->unconfirmed();

		if ( null !== $refused ) {
			return $refused;
		}

		$codes = $this->recovery->generate( $user->ID );

		do_action( $this->context . '_recovery_codes_made', $user );

		return $codes;
	}

	/**
	 * Start an account over: its passkeys, recovery codes and choice gone,
	 * and its password working again. For an administrator helping somebody
	 * who lost everything (the plugin's CLI), not for a screen: nothing here
	 * asks who is doing it.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id The account.
	 *
	 * @return void
	 */
	public function reset_account( int $user_id ): void {
		foreach ( $this->store->for_user( $user_id ) as $passkey ) {
			$this->store->remove( $passkey->id );
			$this->end_sessions( $user_id, $passkey->id );
		}

		$this->recovery->clear( $user_id );
		delete_user_meta( $user_id, $this->only_key() );

		do_action( $this->context . '_account_reset', $user_id );
	}
}
