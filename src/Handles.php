<?php
/**
 * The user handle each account's passkeys carry.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys;

use SugarCommerce\Security\Base64Url;

/**
 * A random 64 bytes per account, made the first time it adds a passkey and
 * kept in user meta.
 *
 * The handle is stored on the person's device and in their password
 * manager, and comes back on every sign-in, so it is never the user ID or
 * anything else that says who they are (WebAuthn section 14.6.1). It is
 * only ever read for an account already known -- the passkey row names
 * the account -- so it needs no index.
 *
 * @since 1.0.0
 */
final class Handles {

	/**
	 * Bytes in a handle: WebAuthn's maximum.
	 *
	 * @since 1.0.0
	 */
	private const int BYTES = 64;

	/**
	 * Make one.
	 *
	 * @since 1.0.0
	 *
	 * @param string $context The plugin's prefix, for the meta key.
	 */
	public function __construct( private readonly string $context ) {}

	/**
	 * An account's handle, made if it has none.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id The account.
	 *
	 * @return string Raw.
	 */
	public function for_user( int $user_id ): string {
		$handle = $this->existing( $user_id );

		if ( '' !== $handle ) {
			return $handle;
		}

		// Added only if there is none, then read back: of two requests making
		// an account's first at once -- two tabs opened together -- both go on
		// with the one that was kept. A passkey made with the other would
		// never sign in.
		if ( ! add_user_meta( $user_id, $this->meta_key(), Base64Url::encode( random_bytes( self::BYTES ) ), true ) ) {
			wp_cache_delete( $user_id, 'user_meta' );
		}

		return $this->existing( $user_id );
	}

	/**
	 * An account's handle, or '' when it has never had a passkey.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id The account.
	 *
	 * @return string Raw.
	 */
	public function existing( int $user_id ): string {
		$stored = get_user_meta( $user_id, $this->meta_key(), true );

		return is_string( $stored ) && '' !== $stored ? (string) Base64Url::decode( $stored ) : '';
	}

	/**
	 * The meta key.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function meta_key(): string {
		return $this->context . '_passkey_handle';
	}
}
