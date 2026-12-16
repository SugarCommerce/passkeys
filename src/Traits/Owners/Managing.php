<?php
/**
 * Looking after an owner's passkeys.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.1.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Traits\Owners;

use SugarCommerce\Passkeys\Models\Passkey;
use SugarCommerce\Security\Base64Url;
use WP_Error;

/**
 * Listing, renaming, removing, forgetting and moving an owner's
 * passkeys (Owners\Engine). Each takes the owner the passkey must be on, so
 * a row ID from one owner never reaches another's.
 *
 * @since 1.1.0
 */
trait Managing {

	/**
	 * An owner's passkeys, newest first.
	 *
	 * @since 1.1.0
	 *
	 * @param int $owner_id The owner.
	 *
	 * @return Passkey[]
	 */
	public function for_owner( int $owner_id ): array {
		return $owner_id > 0 ? $this->store->for_owner( $owner_id ) : array();
	}

	/**
	 * What the owner's password manager should show for their passkeys,
	 * for the WebAuthn signals that keep it up to date: the site, the
	 * handle and the names. Empty for an owner with no handle yet.
	 *
	 * @since 1.1.0
	 *
	 * @param int $owner_id The owner.
	 *
	 * @return array{rpId: string, userId: string, name: string, displayName: string}|array{}
	 */
	public function signals( int $owner_id ): array {
		$handle = $owner_id > 0 ? $this->existing_handle( $owner_id ) : '';

		if ( '' === $handle || ! $this->available() ) {
			return array();
		}

		$name    = $this->owner->name( $owner_id );
		$display = $this->owner->display_name( $owner_id );

		return array(
			'rpId'        => $this->site()->id,
			'userId'      => Base64Url::encode( $handle ),
			'name'        => $name,
			'displayName' => '' !== $display ? $display : $name,
		);
	}

	/**
	 * One of an owner's passkeys. One not on the owner reads as not there.
	 *
	 * @since 1.1.0
	 *
	 * @param int $owner_id The owner.
	 * @param int $id       The passkey.
	 *
	 * @return Passkey|WP_Error
	 */
	public function get( int $owner_id, int $id ): Passkey|WP_Error {
		$passkey = $owner_id > 0 ? $this->store->get( $id ) : null;

		if ( null === $passkey || $passkey->owner_id !== $owner_id || $passkey->owner !== $this->owner->type() ) {
			return $this->error( 'not_found', __( 'That passkey is not on this account.', 'sugarcommerce' ), 404 );
		}

		return $passkey;
	}

	/**
	 * Rename one.
	 *
	 * @since 1.1.0
	 *
	 * @param int    $owner_id The owner.
	 * @param int    $id       The passkey.
	 * @param string $name     The new name.
	 *
	 * @return Passkey|WP_Error
	 */
	public function rename( int $owner_id, int $id, string $name ): Passkey|WP_Error {
		$passkey = $this->get( $owner_id, $id );

		if ( is_wp_error( $passkey ) ) {
			return $passkey;
		}

		$this->store->rename( $id, $this->name( $name, $passkey->provider() ) );

		$renamed = $this->store->get( $id ) ?? $passkey;

		do_action( $this->hook( 'renamed' ), $renamed, $passkey->name );

		return $renamed;
	}

	/**
	 * Remove one: it never signs in again.
	 *
	 * @since 1.1.0
	 *
	 * @param int $owner_id The owner.
	 * @param int $id       The passkey.
	 *
	 * @return Passkey|WP_Error The passkey removed.
	 */
	public function remove( int $owner_id, int $id ): Passkey|WP_Error {
		$passkey = $this->get( $owner_id, $id );

		if ( is_wp_error( $passkey ) ) {
			return $passkey;
		}

		if ( ! $this->store->remove( $id ) ) {
			return $this->error( 'not_removed', __( 'That passkey could not be removed. Please try again.', 'sugarcommerce' ), 500 );
		}

		do_action( $this->hook( 'removed' ), $passkey );

		return $passkey;
	}

	/**
	 * Forget an owner's passkeys and handle, when the owner goes.
	 *
	 * @since 1.1.0
	 *
	 * @param int $owner_id The owner.
	 *
	 * @return int How many passkeys.
	 */
	public function forget( int $owner_id ): int {
		if ( $owner_id < 1 ) {
			return 0;
		}

		$removed = $this->store->remove_for_owner( $owner_id );

		$this->owner->forget_handle( $owner_id );

		return $removed;
	}

	/**
	 * Give one owner's passkeys to another -- two records of one person
	 * made one. Each keeps the handle it was made with, so it still signs
	 * in; the owner they leave has its handle forgotten.
	 *
	 * @since 1.1.0
	 *
	 * @param int $from The owner they were.
	 * @param int $to   The owner they are now.
	 *
	 * @return int How many.
	 */
	public function move( int $from, int $to ): int {
		if ( $from < 1 || $to < 1 || $from === $to ) {
			return 0;
		}

		$moved = $this->store->move( $from, $to );

		$this->owner->forget_handle( $from );

		return $moved;
	}
}
