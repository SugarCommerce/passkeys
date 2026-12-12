<?php
/**
 * Recovery codes: the way in when every passkey is lost.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys;

/**
 * Ten single-use codes an account can sign in with in place of a passkey.
 *
 * Each is ten characters from an alphabet with nothing that reads as
 * something else (no 0/o, 1/l/i), about 49 bits: far past guessing through
 * a login form, which WordPress and its lockout plugins also count. Shown
 * once, kept only as password hashes, one user-meta row each -- so using
 * one is deleting its row, and of two requests racing with the same code
 * only the one whose delete took it signs in.
 *
 * @since 1.0.0
 */
final class RecoveryCodes {

	/**
	 * How many are made at a time.
	 *
	 * @since 1.0.0
	 */
	public const COUNT = 10;

	/**
	 * Characters in a code, not counting the dash shown in the middle.
	 *
	 * @since 1.0.0
	 */
	public const LENGTH = 10;

	/**
	 * What a code is made of.
	 */
	private const ALPHABET = '23456789abcdefghjkmnpqrstuvwxyz';

	/**
	 * @param string $context The plugin's prefix, for the meta key.
	 */
	public function __construct( private readonly string $context ) {}

	/**
	 * New codes for an account, replacing any it had. The only time they are
	 * seen: the caller shows them and forgets them.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id The account.
	 *
	 * @return string[] As shown, `abcde-fghjk`.
	 */
	public function generate( int $user_id ): array {
		$this->clear( $user_id );

		$codes = array();

		for ( $i = 0; $i < self::COUNT; $i++ ) {
			$code = '';

			for ( $c = 0; $c < self::LENGTH; $c++ ) {
				$code .= self::ALPHABET[ random_int( 0, strlen( self::ALPHABET ) - 1 ) ];
			}

			add_user_meta( $user_id, $this->meta_key(), wp_hash_password( $code ) );
			$codes[] = substr( $code, 0, 5 ) . '-' . substr( $code, 5 );
		}

		return $codes;
	}

	/**
	 * How many are left.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id The account.
	 *
	 * @return int
	 */
	public function remaining( int $user_id ): int {
		return count( $this->hashes( $user_id ) );
	}

	/**
	 * Use a code: true, and it is gone, when it is one of the account's.
	 *
	 * Anything not shaped like a code is refused before any hash is
	 * checked, so a password typed into the same box costs nothing.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id The account.
	 * @param string $typed   As typed: any case, with or without the dash or spaces.
	 *
	 * @return bool
	 */
	public function use( int $user_id, #[\SensitiveParameter] string $typed ): bool {
		$code = self::normalize( $typed );

		if ( '' === $code ) {
			return false;
		}

		foreach ( $this->hashes( $user_id ) as $hash ) {
			if ( wp_check_password( $code, $hash, $user_id ) ) {
				// Taken by whoever deletes it: a code used twice at once signs in once.
				return delete_user_meta( $user_id, $this->meta_key(), $hash );
			}
		}

		return false;
	}

	/**
	 * Forget them all.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id The account.
	 *
	 * @return void
	 */
	public function clear( int $user_id ): void {
		delete_user_meta( $user_id, $this->meta_key() );
	}

	/**
	 * The user-meta key each hash is kept under.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function meta_key(): string {
		return $this->context . '_recovery_code';
	}

	/**
	 * A typed code in its stored form, or '' when it cannot be one.
	 *
	 * @since 1.0.0
	 *
	 * @param string $typed As typed.
	 *
	 * @return string
	 */
	public static function normalize( #[\SensitiveParameter] string $typed ): string {
		$code = strtolower( (string) preg_replace( '/[\s-]+/', '', $typed ) );

		return strlen( $code ) === self::LENGTH && strspn( $code, self::ALPHABET ) === self::LENGTH ? $code : '';
	}

	/**
	 * The hashes kept.
	 *
	 * @param int $user_id The account.
	 *
	 * @return string[]
	 */
	private function hashes( int $user_id ): array {
		return array_values( array_filter( (array) get_user_meta( $user_id, $this->meta_key() ), 'is_string' ) );
	}
}
