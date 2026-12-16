<?php
/**
 * Where an owner type's passkeys are kept.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.1.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Owners;

use SugarCommerce\Passkeys\Models\Passkey;

/**
 * An owner type's table, as the Store interface is a WordPress account's.
 * A Passkey's `owner_id` is the owner's ID here, its `owner` the type, and
 * its `user_handle` the handle it was made with: a store keeps all three
 * and hands them back, so a passkey moved to another owner (two customers
 * merged) still signs in with the handle on the device.
 *
 * `find()` by credential ID is on every sign-in, so wants a unique index;
 * `for_owner()` an index on the owner.
 *
 * @since 1.1.0
 */
interface Store {

	/**
	 * The passkey with this credential ID, whoever's it is.
	 *
	 * @since 1.1.0
	 *
	 * @param string $credential_id Raw.
	 *
	 * @return Passkey|null
	 */
	public function find( string $credential_id ): ?Passkey;

	/**
	 * One passkey by its row.
	 *
	 * @since 1.1.0
	 *
	 * @param int $id The row.
	 *
	 * @return Passkey|null
	 */
	public function get( int $id ): ?Passkey;

	/**
	 * An owner's passkeys, newest first.
	 *
	 * @since 1.1.0
	 *
	 * @param int $owner_id The owner.
	 *
	 * @return Passkey[]
	 */
	public function for_owner( int $owner_id ): array;

	/**
	 * How many passkeys each of these owners has: one query for a list.
	 *
	 * @since 1.1.0
	 *
	 * @param int[] $owner_ids The owners.
	 *
	 * @return array<int, int> Owner => how many; one with none may be left out.
	 */
	public function counts( array $owner_ids ): array;

	/**
	 * Keep a new passkey.
	 *
	 * @since 1.1.0
	 *
	 * @param Passkey $passkey With id 0.
	 *
	 * @return int The new row, or 0 when it was not written -- the credential ID is taken.
	 */
	public function add( Passkey $passkey ): int;

	/**
	 * Record a sign-in: the counter, whether it has synced, and when.
	 *
	 * @since 1.1.0
	 *
	 * @param int    $id         The row.
	 * @param int    $sign_count The new counter.
	 * @param bool   $backed_up  Whether it has synced.
	 * @param string $used_at    UTC, `Y-m-d H:i:s`.
	 *
	 * @return bool
	 */
	public function touch( int $id, int $sign_count, bool $backed_up, string $used_at ): bool;

	/**
	 * Rename one.
	 *
	 * @since 1.1.0
	 *
	 * @param int    $id   The row.
	 * @param string $name The new name.
	 *
	 * @return bool
	 */
	public function rename( int $id, string $name ): bool;

	/**
	 * Forget one.
	 *
	 * @since 1.1.0
	 *
	 * @param int $id The row.
	 *
	 * @return bool
	 */
	public function remove( int $id ): bool;

	/**
	 * Forget every passkey of an owner.
	 *
	 * @since 1.1.0
	 *
	 * @param int $owner_id The owner.
	 *
	 * @return int How many.
	 */
	public function remove_for_owner( int $owner_id ): int;

	/**
	 * Give every passkey of one owner to another.
	 *
	 * @since 1.1.0
	 *
	 * @param int $from The owner they were.
	 * @param int $to   The owner they are now.
	 *
	 * @return int How many.
	 */
	public function move( int $from, int $to ): int;
}
