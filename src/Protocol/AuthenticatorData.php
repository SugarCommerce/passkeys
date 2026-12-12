<?php
/**
 * What the authenticator says about itself.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Protocol;

use SugarCommerce\Passkeys\Encoding\Cbor;
use SugarCommerce\Passkeys\Failure;
use SugarCommerce\Passkeys\Reason;

/**
 * Authenticator data (WebAuthn section 6.1), read strictly.
 *
 *     rpIdHash (32) | flags (1) | signCount (4, big-endian)
 *     [ aaguid (16) | credentialIdLength (2) | credentialId | publicKey (CBOR) ]   when AT
 *     [ extensions (CBOR map) ]                                                    when ED
 *
 * The flags must match what follows: AT with no credential, or a
 * credential with no AT, is refused, and so is any byte left over.
 *
 * @since 1.0.0
 */
final readonly class AuthenticatorData {

	/**
	 * Flag bits.
	 *
	 * @since 1.0.0
	 */
	public const int USER_PRESENT    = 0x01;
	public const int USER_VERIFIED   = 0x04;
	public const int BACKUP_ELIGIBLE = 0x08;
	public const int BACKED_UP       = 0x10;
	public const int ATTESTED_DATA   = 0x40;
	public const int EXTENSIONS      = 0x80;

	/**
	 * The longest credential ID WebAuthn allows (section 7.1, step 25 of
	 * registration).
	 *
	 * @since 1.0.0
	 */
	public const int MAX_CREDENTIAL_ID = 1023;

	/**
	 * Make one. Use parse().
	 *
	 * @param string      $raw            The bytes, as signed.
	 * @param string      $rp_id_hash     SHA-256 of the site the passkey is scoped to.
	 * @param int         $flags          The flag byte.
	 * @param int         $sign_count     The signature counter; 0 when it has none.
	 * @param string|null $aaguid         The authenticator model, 16 bytes, when AT.
	 * @param string|null $credential_id The new credential's ID, when AT.
	 * @param string|null $public_key     Its COSE key, when AT.
	 */
	private function __construct(
		public string $raw,
		public string $rp_id_hash,
		public int $flags,
		public int $sign_count,
		public ?string $aaguid,
		public ?string $credential_id,
		public ?string $public_key,
	) {}

	/**
	 * Read authenticator data.
	 *
	 * @since 1.0.0
	 *
	 * @param string $raw The bytes.
	 *
	 * @return self
	 *
	 * @throws Failure When they are not valid authenticator data.
	 */
	public static function parse( string $raw ): self {
		Failure::unless( strlen( $raw ) >= 37, Reason::Malformed, 'authenticator data is under 37 bytes' );

		$flags  = ord( $raw[32] );
		$count  = unpack( 'N', substr( $raw, 33, 4 ) )[1];
		$offset = 37;

		$aaguid     = null;
		$credential = null;
		$key        = null;

		if ( $flags & self::ATTESTED_DATA ) {
			Failure::unless( strlen( $raw ) >= $offset + 18, Reason::Malformed, 'attested credential data cut short' );

			$aaguid = substr( $raw, $offset, 16 );
			$length = unpack( 'n', substr( $raw, $offset + 16, 2 ) )[1];
			$offset += 18;

			Failure::unless( $length > 0 && $length <= self::MAX_CREDENTIAL_ID, Reason::Malformed, 'credential ID length ' . $length );
			Failure::unless( strlen( $raw ) >= $offset + $length, Reason::Malformed, 'credential ID cut short' );

			$credential = substr( $raw, $offset, $length );
			$offset    += $length;

			[ , $end ] = Cbor::decode_first( $raw, $offset );
			$key       = substr( $raw, $offset, $end - $offset );
			$offset    = $end;
		}

		if ( $flags & self::EXTENSIONS ) {
			[ $extensions, $offset ] = Cbor::decode_first( $raw, $offset );
			Failure::unless( is_array( $extensions ), Reason::Malformed, 'extensions are not a map' );
		}

		Failure::unless( strlen( $raw ) === $offset, Reason::Malformed, 'bytes after the authenticator data' );

		return new self( $raw, substr( $raw, 0, 32 ), $flags, $count, $aaguid, $credential, $key );
	}

	/**
	 * Whether a flag is set.
	 *
	 * @since 1.0.0
	 *
	 * @param int $flag One of the constants.
	 *
	 * @return bool
	 */
	public function has( int $flag ): bool {
		return ( $this->flags & $flag ) === $flag;
	}

	/**
	 * The AAGUID as a UUID string, or '' when the authenticator keeps its
	 * model to itself (all zeros) or none was sent.
	 *
	 * @since 1.0.0
	 *
	 * @return string e.g. `fbfc3007-154e-4ecc-8c0b-6e020557d7bd`.
	 */
	public function aaguid(): string {
		if ( null === $this->aaguid || str_repeat( "\x00", 16 ) === $this->aaguid ) {
			return '';
		}

		$hex = bin2hex( $this->aaguid );

		return implode( '-', array( substr( $hex, 0, 8 ), substr( $hex, 8, 4 ), substr( $hex, 12, 4 ), substr( $hex, 16, 4 ), substr( $hex, 20 ) ) );
	}
}
