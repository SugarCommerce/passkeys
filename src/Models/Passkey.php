<?php
/**
 * A passkey on an account.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Models;

use SugarCommerce\Passkeys\Providers;
use SugarCommerce\Security\Base64Url;

/**
 * One row of the plugin's table: whose it is, the key, and what to show
 * the owner ("MacBook", made by Apple Passwords, last used yesterday).
 *
 * Binary columns are raw bytes here; a store may keep them however it
 * likes and hands them back raw.
 *
 * @since 1.0.0
 */
final readonly class Passkey {

	/**
	 * Make one.
	 *
	 * @since 1.0.0
	 *
	 * @param int      $id              The row.
	 * @param int      $owner_id        The owner: the WordPress account, or the owner type's ID.
	 * @param string   $credential_id   The credential ID, raw.
	 * @param string   $public_key      The COSE key, raw.
	 * @param int      $algorithm       Its COSE algorithm.
	 * @param int      $sign_count      The last counter seen.
	 * @param string[] $transports      How the browser reached it.
	 * @param string   $aaguid          The authenticator model, or ''.
	 * @param bool     $backup_eligible Whether it can sync.
	 * @param bool     $backed_up       Whether it has.
	 * @param string   $name            The owner's name for it.
	 * @param string   $created_at      UTC, `Y-m-d H:i:s`.
	 * @param string   $last_used_at    UTC, or '' for never.
	 * @param string   $owner           What owns it: `user` (a WordPress account,
	 *                                  the Passkeys engine's), or another owner
	 *                                  type (Owners\Engine's), when `owner_id` is
	 *                                  that owner's ID.
	 * @param string   $user_handle     The user handle it was made with, raw, when
	 *                                  the store keeps one with the passkey (an
	 *                                  owner type's do); '' for a WordPress account's,
	 *                                  which is the account's own (Handles).
	 */
	public function __construct(
		public int $id,
		public int $owner_id,
		public string $credential_id,
		public string $public_key,
		public int $algorithm,
		public int $sign_count,
		public array $transports,
		public string $aaguid,
		public bool $backup_eligible,
		public bool $backed_up,
		public string $name,
		public string $created_at,
		public string $last_used_at = '',
		public string $owner = 'user',
		public string $user_handle = '',
	) {}

	/**
	 * What a sign-in is checked against.
	 *
	 * @since 1.0.0
	 *
	 * @param string $user_handle The owner's user handle, raw.
	 *
	 * @return StoredPasskey
	 */
	public function stored( string $user_handle ): StoredPasskey {
		return new StoredPasskey( $this->credential_id, $this->public_key, $this->sign_count, $this->backup_eligible, $user_handle );
	}

	/**
	 * The device or password manager that made it, or ''.
	 *
	 * @since 1.0.0
	 *
	 * @return string e.g. "Apple Passwords".
	 */
	public function provider(): string {
		return Providers::describe( $this->aaguid, $this->transports, $this->backup_eligible );
	}

	/**
	 * What a screen or the REST API shows: never the key.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'id'            => $this->id,
			'owner_id'      => $this->owner_id,
			'credential_id' => Base64Url::encode( $this->credential_id ),
			'name'          => $this->name,
			'provider'      => $this->provider(),
			'synced'        => $this->backed_up,
			'transports'    => $this->transports,
			'created_at'    => $this->created_at,
			'last_used_at'  => $this->last_used_at,
		);
	}
}
