<?php
/**
 * Where a plugin keeps its passkeys.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys;

use SugarCommerce\Passkeys\Models\Passkey;

/**
 * The plugin's half: its table. The engine never reads storage any other
 * way.
 *
 * Two lookups matter, and both want an index: `find()` by credential ID on
 * every sign-in (unique), and `for_user()` by account on every profile
 * screen. A credential ID is up to 1,023 raw bytes; a table keeps it as
 * base64url text (up to 1,364 characters) or a hash of it, and hands back
 * the raw bytes.
 *
 * @since 1.0.0
 */
interface Store {

	/**
	 * The passkey with this credential ID, whoever's it is.
	 *
	 * @since 1.0.0
	 *
	 * @param string $credential_id Raw.
	 *
	 * @return Passkey|null
	 */
	public function find( string $credential_id ): ?Passkey;

	/**
	 * Whether any account has a passkey: the login form offers one only then.
	 * Asked on every login page, so a single `LIMIT 1` look.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function any(): bool;

	/**
	 * How many passkeys each of these accounts has, for a list of
	 * accounts: one query for the page, not one an account.
	 *
	 * @since 1.0.0
	 *
	 * @param int[] $user_ids The accounts.
	 *
	 * @return array<int, int> Account => how many; an account with none may be left out.
	 */
	public function counts( array $user_ids ): array;

	/**
	 * One passkey by its row.
	 *
	 * @since 1.0.0
	 *
	 * @param int $id The row.
	 *
	 * @return Passkey|null
	 */
	public function get( int $id ): ?Passkey;

	/**
	 * An account's passkeys, newest first.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id The account.
	 *
	 * @return Passkey[]
	 */
	public function for_user( int $user_id ): array;

	/**
	 * Keep a new passkey.
	 *
	 * @since 1.0.0
	 *
	 * @param Passkey $passkey With id 0.
	 *
	 * @return int The new row, or 0 when it was not written -- the credential ID is taken.
	 */
	public function add( Passkey $passkey ): int;

	/**
	 * Record a sign-in: the counter, whether it has synced, and when.
	 *
	 * @since 1.0.0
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
	 * @since 1.0.0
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
	 * @since 1.0.0
	 *
	 * @param int $id The row.
	 *
	 * @return bool
	 */
	public function remove( int $id ): bool;

	/**
	 * Forget every passkey of an account, when the account goes.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id The account.
	 *
	 * @return int How many.
	 */
	public function remove_for_user( int $user_id ): int;
}
