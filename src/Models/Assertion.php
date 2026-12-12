<?php
/**
 * A verified sign-in.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Models;

/**
 * What a store updates after a passkey signs someone in.
 *
 * @since 1.0.0
 */
final readonly class Assertion {

	/**
	 * Make one.
	 *
	 * @since 1.0.0
	 *
	 * @param string $credential_id The passkey used, raw bytes.
	 * @param int    $sign_count    The new counter, to store.
	 * @param bool   $backed_up     Whether it has synced by now.
	 * @param bool   $verified      Whether the user was verified (PIN, face, fingerprint).
	 */
	public function __construct(
		public string $credential_id,
		public int $sign_count,
		public bool $backed_up,
		public bool $verified,
	) {}
}
