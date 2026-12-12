<?php
/**
 * A passkey that has just been registered.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Models;

use SugarCommerce\Passkeys\Cose\Algorithm;

/**
 * Everything worth keeping from a verified registration: what a store
 * saves, and what a later sign-in is checked against.
 *
 * @since 1.0.0
 */
final readonly class NewPasskey {

	/**
	 * Make one.
	 *
	 * @since 1.0.0
	 *
	 * @param string    $credential_id   The credential ID, raw bytes. Unique across the site.
	 * @param string    $public_key      The COSE key, raw bytes.
	 * @param Algorithm $algorithm       What it signs with.
	 * @param int       $sign_count      The counter it started at; 0 for most passkeys.
	 * @param string    $aaguid          The authenticator model as a UUID, or ''.
	 * @param string[]  $transports      How the browser reached it.
	 * @param bool      $backup_eligible Whether it can sync (iCloud, Google, a password manager).
	 * @param bool      $backed_up       Whether it has.
	 * @param string    $attachment      `platform`, `cross-platform` or ''.
	 */
	public function __construct(
		public string $credential_id,
		public string $public_key,
		public Algorithm $algorithm,
		public int $sign_count,
		public string $aaguid,
		public array $transports,
		public bool $backup_eligible,
		public bool $backed_up,
		public string $attachment,
	) {}
}
