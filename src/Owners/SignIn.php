<?php
/**
 * Which owner a passkey signed in, and with which.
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
 * A verified sign-in, not yet a session: whoever wired the engine makes it
 * one, the way it signs that owner in by any other means.
 *
 * @since 1.1.0
 */
final readonly class SignIn {

	/**
	 * Make one.
	 *
	 * @since 1.1.0
	 *
	 * @param string  $type     The owner type.
	 * @param int     $owner_id The owner.
	 * @param Passkey $passkey  The passkey, as it is stored now.
	 */
	public function __construct(
		public string $type,
		public int $owner_id,
		public Passkey $passkey,
	) {}
}
