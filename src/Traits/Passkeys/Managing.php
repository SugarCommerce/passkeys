<?php
/**
 * Looking after an account's passkeys.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Traits\Passkeys;

use SugarCommerce\Passkeys\Models\Passkey;
use SugarCommerce\Security\Base64Url;
use WP_Error;
use WP_User;

/**
 * Listing, renaming and removing.
 *
 * Each takes the account the passkey must be on, so a row ID from one
 * account never reaches another's: a passkey not on the account reads as
 * not there at all. Who may act on an account is the caller's question
 * (`edit_user`), asked before this.
 *
 * @since 1.0.0
 */
trait Managing {

	/**
	 * An account's passkeys, newest first.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id The account.
	 *
	 * @return Passkey[]
	 */
	public function for_user( int $user_id ): array {
		return $this->store->for_user( $user_id );
	}

	/**
	 * What the browser's password manager should show for this account's
	 * passkeys -- for the WebAuthn signals that keep it up to date
	 * (signalCurrentUserDetails, and signalUnknownCredential for a passkey
	 * just removed). Empty for an account that never had one.
	 *
	 * Never the list of passkeys the site accepts: a browser told that list
	 * hides every other passkey it holds for the account, and a copy of the
	 * site at the same address -- a staging copy, an old backup restored --
	 * would hide the ones made since on the real one.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user The account.
	 *
	 * @return array{rpId: string, userId: string, name: string, displayName: string}|array{}
	 */
	public function signals( WP_User $user ): array {
		$handle = $this->handles->existing( $user->ID );

		if ( '' === $handle || ! $this->available() ) {
			return array();
		}

		return array(
			'rpId'        => $this->site()->id,
			'userId'      => Base64Url::encode( $handle ),
			'name'        => $user->user_login,
			'displayName' => '' !== $user->display_name ? $user->display_name : $user->user_login,
		);
	}

	/**
	 * One of an account's passkeys.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id The account.
	 * @param int $id      The passkey.
	 *
	 * @return Passkey|WP_Error
	 */
	public function get( int $user_id, int $id ): Passkey|WP_Error {
		$passkey = $this->store->get( $id );

		if ( null === $passkey || $passkey->owner_id !== $user_id ) {
			return $this->error( 'not_found', __( 'That passkey is not on this account.', 'sugarcommerce' ), 404 );
		}

		return $passkey;
	}

	/**
	 * Rename one.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id The account.
	 * @param int    $id      The passkey.
	 * @param string $name    The new name.
	 *
	 * @return Passkey|WP_Error
	 */
	public function rename( int $user_id, int $id, string $name ): Passkey|WP_Error {
		$passkey = $this->get( $user_id, $id );

		if ( is_wp_error( $passkey ) ) {
			return $passkey;
		}

		$this->store->rename( $id, $this->name( $name, $passkey->provider() ) );

		$renamed = $this->store->get( $id ) ?? $passkey;

		do_action( $this->context . '_passkey_renamed', $renamed, $passkey->name );

		return $renamed;
	}

	/**
	 * Remove one, and end every session it signed in -- except the one
	 * removing it.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user The account, as its owner or an administrator sees it.
	 * @param int     $id   The passkey.
	 *
	 * @return Passkey|WP_Error The passkey removed.
	 */
	public function remove( WP_User $user, int $id ): Passkey|WP_Error {
		$passkey = $this->get( $user->ID, $id );

		if ( is_wp_error( $passkey ) ) {
			return $passkey;
		}

		$refused = $this->may_change( $user );

		if ( null !== $refused ) {
			return $refused;
		}

		if ( ! $this->store->remove( $id ) ) {
			return $this->error( 'not_removed', __( 'That passkey could not be removed. Please try again.', 'sugarcommerce' ), 500 );
		}

		$this->end_sessions( $user->ID, $id );

		do_action( $this->context . '_passkey_removed', $passkey );

		return $passkey;
	}
}
