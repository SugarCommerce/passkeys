<?php
/**
 * Who a passkey signed in, and with which.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Models;

use WP_User;

/**
 * A verified sign-in, not yet a session: Passkeys::log_in() makes it one.
 *
 * @since 1.0.0
 */
final readonly class SignIn {

	/**
	 * Make one.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user     The account.
	 * @param Passkey $passkey  The passkey, as it is stored now.
	 * @param bool    $verified Whether the user was verified (PIN, face, fingerprint).
	 */
	public function __construct(
		public WP_User $user,
		public Passkey $passkey,
		public bool $verified,
	) {}
}
