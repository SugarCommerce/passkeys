<?php
/**
 * Challenges, issued once and used once.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys;

/**
 * The random value a passkey signs, kept server-side until it is used.
 *
 * Each is kept in a transient named for its hash, with what it was issued
 * for (making a passkey or signing in) and, when making one, for whom.
 * The browser posts nothing but the credential: the challenge is read back
 * out of the client data, looked up, and deleted before anything is
 * verified -- so it is spent even when verification fails, and a response
 * replayed a second later finds nothing.
 *
 * Deleting is how a use is claimed: a transient in the database is one
 * DELETE, and only one of two requests racing on it is told it deleted
 * the row.
 *
 * @since 1.0.0
 */
final class Challenges {

	/**
	 * What a challenge is for.
	 *
	 * @since 1.0.0
	 */
	public const string CREATE = 'create';
	public const string GET    = 'get';

	/**
	 * How long a challenge lasts, in seconds: long enough to find a phone
	 * or a security key, and for a login form left open with passkeys in
	 * its autofill.
	 *
	 * @since 1.0.0
	 */
	public const int TTL = 600;

	/**
	 * Bytes of randomness.
	 *
	 * @since 1.0.0
	 */
	private const int BYTES = 32;

	/**
	 * Make the issuer.
	 *
	 * @since 1.0.0
	 *
	 * @param string $context The plugin's prefix, so two plugins' challenges never meet.
	 */
	public function __construct( private readonly string $context ) {}

	/**
	 * Issue a challenge.
	 *
	 * @since 1.0.0
	 *
	 * @param string $purpose CREATE or GET.
	 * @param int    $user_id Whose passkey it is for, when making one; 0 otherwise.
	 *
	 * @return string The challenge, raw.
	 */
	public function issue( string $purpose, int $user_id = 0 ): string {
		$challenge = random_bytes( self::BYTES );

		set_transient(
			$this->key( $challenge ),
			array(
				'purpose' => $purpose,
				'user'    => $user_id,
			),
			self::TTL
		);

		return $challenge;
	}

	/**
	 * Spend a challenge: true only the first time, only for what it was
	 * issued for, and only before it expires.
	 *
	 * @since 1.0.0
	 *
	 * @param string $challenge The challenge, raw, as the client data carries it.
	 * @param string $purpose   CREATE or GET.
	 * @param int    $user_id   Whose it must be, when making a passkey.
	 *
	 * @return bool
	 */
	public function spend( string $challenge, string $purpose, int $user_id = 0 ): bool {
		$key    = $this->key( $challenge );
		$issued = get_transient( $key );

		if ( ! is_array( $issued ) || ! delete_transient( $key ) ) {
			return false;
		}

		return $purpose === ( $issued['purpose'] ?? null ) && $user_id === ( $issued['user'] ?? null );
	}

	/**
	 * The transient a challenge is kept in. Its hash, so the name never
	 * holds the challenge itself.
	 *
	 * @param string $challenge Raw.
	 *
	 * @return string
	 */
	private function key( string $challenge ): string {
		return $this->context . '_pk_' . substr( hash( 'sha256', $challenge ), 0, 40 );
	}
}
