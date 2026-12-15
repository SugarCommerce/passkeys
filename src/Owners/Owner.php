<?php
/**
 * Something other than a WordPress account that holds passkeys.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.1.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Owners;

/**
 * An owner type: a shop's customers, say, who are not WordPress accounts
 * and sign in some other way. A WordPress account is the type `user`, and
 * the Passkeys engine is its; Engine is for every other type.
 *
 * What a passkey says of its owner is the user handle -- random, never the
 * owner's ID (WebAuthn section 14.6.1) -- and the names a password
 * manager shows beside it. The type keeps the handle where it keeps the
 * owner (its meta, say), as text.
 *
 * @since 1.1.0
 */
interface Owner {

	/**
	 * The type a WordPress account is.
	 *
	 * @since 1.1.0
	 */
	public const string USER = 'user';

	/**
	 * The type's name: lower case letters, digits and `_`, never `user`.
	 * Part of the hook names, challenges and error-free lookups, so it is
	 * fixed once passkeys exist.
	 *
	 * @since 1.1.0
	 *
	 * @return string e.g. `customer`.
	 */
	public function type(): string;

	/**
	 * Whether this owner is there and may use passkeys now: false for one
	 * deleted, blocked or suspended. Asked before a passkey is added and
	 * after one answers a sign-in.
	 *
	 * @since 1.1.0
	 *
	 * @param int $id The owner.
	 *
	 * @return bool
	 */
	public function exists( int $id ): bool;

	/**
	 * What identifies the owner to themselves in a password manager, such
	 * as their email address.
	 *
	 * @since 1.1.0
	 *
	 * @param int $id The owner.
	 *
	 * @return string
	 */
	public function name( int $id ): string;

	/**
	 * A friendlier name, or ''.
	 *
	 * @since 1.1.0
	 *
	 * @param int $id The owner.
	 *
	 * @return string
	 */
	public function display_name( int $id ): string;

	/**
	 * The owner's user handle, as kept (base64url text), or '' for none yet.
	 *
	 * @since 1.1.0
	 *
	 * @param int $id The owner.
	 *
	 * @return string
	 */
	public function handle( int $id ): string;

	/**
	 * Keep a handle for an owner that has none. When one is there already,
	 * keep it and change nothing: of two requests making the first at once,
	 * the engine goes on with whichever was kept.
	 *
	 * @since 1.1.0
	 *
	 * @param int    $id     The owner.
	 * @param string $handle Base64url text.
	 *
	 * @return void
	 */
	public function keep_handle( int $id, string $handle ): void;

	/**
	 * Forget an owner's handle, when the owner goes.
	 *
	 * @since 1.1.0
	 *
	 * @param int $id The owner.
	 *
	 * @return void
	 */
	public function forget_handle( int $id ): void;
}
