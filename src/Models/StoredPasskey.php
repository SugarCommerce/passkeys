<?php
/**
 * A passkey as the site keeps it.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Models;

/**
 * What a sign-in is checked against: the key, the counter, whether it can
 * sync, and the user handle of the account it belongs to.
 *
 * @since 1.0.0
 */
final readonly class StoredPasskey {

	/**
	 * Make one.
	 *
	 * @since 1.0.0
	 *
	 * @param string $credential_id   The credential ID, raw bytes.
	 * @param string $public_key      The COSE key, raw bytes.
	 * @param int    $sign_count      The last counter seen.
	 * @param bool   $backup_eligible Whether it could sync when registered.
	 * @param string $user_handle     The owner's user handle, raw bytes.
	 */
	public function __construct(
		public string $credential_id,
		public string $public_key,
		public int $sign_count,
		public bool $backup_eligible,
		public string $user_handle,
	) {}
}
