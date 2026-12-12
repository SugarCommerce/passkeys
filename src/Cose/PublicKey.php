<?php
/**
 * A passkey's public key.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Cose;

use OpenSSLAsymmetricKey;
use SodiumException;
use SugarCommerce\Passkeys\Encoding\ByteString;
use SugarCommerce\Passkeys\Encoding\Cbor;
use SugarCommerce\Passkeys\Encoding\Der;
use SugarCommerce\Passkeys\Failure;
use SugarCommerce\Passkeys\Reason;

/**
 * A COSE_Key (RFC 9052 section 7, RFC 9053) checked for what it claims to
 * be, and able to verify a signature.
 *
 * Stored as the COSE bytes the authenticator sent, and read back with
 * from_cose() each time it is used, so the same checks run on every
 * sign-in as on registration.
 *
 * The key type, curve and algorithm must agree -- an EC2 key claiming
 * RS256 is refused -- and a key that carries a private part is refused
 * outright: no authenticator sends one, so it is an attack or a bug.
 *
 *     $key = PublicKey::from_cose( $stored );
 *     $key->verify( $authenticator_data . $client_data_hash, $signature ); // bool
 *
 * @since 1.0.0
 */
final readonly class PublicKey {

	/**
	 * COSE key types.
	 *
	 * @since 1.0.0
	 */
	private const int KTY_OKP = 1;
	private const int KTY_EC2 = 2;
	private const int KTY_RSA = 3;

	/**
	 * COSE curves.
	 *
	 * @since 1.0.0
	 */
	private const int CRV_P256    = 1;
	private const int CRV_ED25519 = 6;

	/**
	 * The smallest RSA key taken, in bits.
	 *
	 * @since 1.0.0
	 */
	private const int RSA_MIN_BITS = 2048;

	/**
	 * The largest RSA key taken, in bits: past any real authenticator's,
	 * and a bound on what checking a signature can cost.
	 */
	private const int RSA_MAX_BITS = 8192;

	/**
	 * Make one. Use from_cose().
	 *
	 * @param Algorithm $algorithm What it signs with.
	 * @param string    $material  PEM for ES256 and RS256, the raw 32 bytes for EdDSA.
	 * @param string    $cose      The COSE bytes it was read from.
	 */
	private function __construct(
		public Algorithm $algorithm,
		private string $material,
		public string $cose,
	) {}

	/**
	 * Read and check a COSE key.
	 *
	 * @since 1.0.0
	 *
	 * @param string $cose The CBOR-encoded COSE_Key.
	 *
	 * @return self
	 *
	 * @throws Failure When it is not a valid key of a supported type.
	 */
	public static function from_cose( string $cose ): self {
		$map = Cbor::decode( $cose );

		// A CBOR array decodes to a PHP list too, but every key type needs
		// negative labels, which a list never has, so one fails below.
		Failure::unless( is_array( $map ), Reason::BadKey, 'not a map' );
		Failure::unless( is_int( $map[3] ?? null ), Reason::BadKey, 'no algorithm' );

		$algorithm = Algorithm::tryFrom( $map[3] );
		Failure::unless( null !== $algorithm, Reason::UnsupportedAlgorithm, 'COSE algorithm ' . $map[3] );

		$material = match ( $algorithm ) {
			Algorithm::ES256 => self::p256( $map ),
			Algorithm::EdDSA => self::ed25519( $map ),
			Algorithm::RS256 => self::rsa( $map ),
		};

		return new self( $algorithm, $material, $cose );
	}

	/**
	 * Whether a signature over some data is this key's.
	 *
	 * @since 1.0.0
	 *
	 * @param string $data      What was signed.
	 * @param string $signature The signature: DER for ES256, raw for the others.
	 *
	 * @return bool
	 */
	public function verify( string $data, string $signature ): bool {
		if ( Algorithm::EdDSA === $this->algorithm ) {
			try {
				return SODIUM_CRYPTO_SIGN_BYTES === strlen( $signature )
					&& sodium_crypto_sign_verify_detached( $signature, $data, $this->material );
			} catch ( SodiumException ) {
				// Where PHP has no sodium, WordPress's own stands in, and throws
				// at a malformed signature or key where the extension answers no.
				return false;
			}
		}

		$key = openssl_pkey_get_public( $this->material );

		return $key instanceof OpenSSLAsymmetricKey && 1 === openssl_verify( $data, $signature, $key, OPENSSL_ALGO_SHA256 );
	}

	/**
	 * An ES256 key: EC2 on P-256, both coordinates, and a point OpenSSL
	 * agrees is on the curve.
	 *
	 * @param array<int|string, mixed> $map The COSE_Key.
	 *
	 * @return string PEM.
	 *
	 * @throws Failure When it is not.
	 */
	private static function p256( array $map ): string {
		Failure::unless( self::KTY_EC2 === ( $map[1] ?? null ), Reason::BadKey, 'ES256 needs an EC2 key' );
		Failure::unless( self::CRV_P256 === ( $map[-1] ?? null ), Reason::BadKey, 'ES256 needs P-256' );
		Failure::unless( ! isset( $map[-4] ), Reason::BadKey, 'carries a private key' );

		$x = self::bytes( $map, -2, 32 );
		$y = self::bytes( $map, -3, 32 );

		$pem = Der::p256( $x, $y );

		// OpenSSL refuses a point that is not on the curve.
		Failure::unless( false !== openssl_pkey_get_public( $pem ), Reason::BadKey, 'not a point on P-256' );

		return $pem;
	}

	/**
	 * An EdDSA key: OKP on Ed25519.
	 *
	 * @param array<int|string, mixed> $map The COSE_Key.
	 *
	 * @return string The raw public key.
	 *
	 * @throws Failure When it is not.
	 */
	private static function ed25519( array $map ): string {
		Failure::unless( self::KTY_OKP === ( $map[1] ?? null ), Reason::BadKey, 'EdDSA needs an OKP key' );
		Failure::unless( self::CRV_ED25519 === ( $map[-1] ?? null ), Reason::UnsupportedAlgorithm, 'EdDSA needs Ed25519' );
		Failure::unless( ! isset( $map[-4] ), Reason::BadKey, 'carries a private key' );

		return self::bytes( $map, -2, SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES );
	}

	/**
	 * An RS256 key: RSA, at least 2048 bits, an odd exponent.
	 *
	 * @param array<int|string, mixed> $map The COSE_Key.
	 *
	 * @return string PEM.
	 *
	 * @throws Failure When it is not.
	 */
	private static function rsa( array $map ): string {
		Failure::unless( self::KTY_RSA === ( $map[1] ?? null ), Reason::BadKey, 'RS256 needs an RSA key' );

		// -3 to -12 are the private exponent and CRT parts.
		foreach ( range( -12, -3 ) as $private ) {
			Failure::unless( ! isset( $map[ $private ] ), Reason::BadKey, 'carries a private key' );
		}

		$n = ltrim( self::bytes( $map, -1 ), "\x00" );
		$e = ltrim( self::bytes( $map, -2 ), "\x00" );

		// Its length in bits: whole bytes after the first, and the first's own.
		$bits = '' === $n ? 0 : ( strlen( $n ) - 1 ) * 8 + strlen( decbin( ord( $n[0] ) ) );

		Failure::unless( $bits >= self::RSA_MIN_BITS, Reason::BadKey, 'RSA modulus under 2048 bits' );
		Failure::unless( $bits <= self::RSA_MAX_BITS, Reason::BadKey, 'RSA modulus over 8192 bits' );
		Failure::unless( '' !== $e && strlen( $e ) <= 4 && ( ord( $e[ strlen( $e ) - 1 ] ) & 1 ) && "\x01" !== $e, Reason::BadKey, 'RSA exponent' );

		$pem = Der::rsa( $n, $e );

		Failure::unless( false !== openssl_pkey_get_public( $pem ), Reason::BadKey, 'OpenSSL refused the RSA key' );

		return $pem;
	}

	/**
	 * A byte-string parameter.
	 *
	 * @param array<int|string, mixed> $map    The COSE_Key.
	 * @param int                      $label  Its label.
	 * @param int|null                 $length The exact length, when fixed.
	 *
	 * @return string
	 *
	 * @throws Failure When it is missing, not bytes, or the wrong length.
	 */
	private static function bytes( array $map, int $label, ?int $length = null ): string {
		$value = $map[ $label ] ?? null;

		Failure::unless( $value instanceof ByteString, Reason::BadKey, 'parameter ' . $label . ' is not bytes' );
		Failure::unless( null === $length || strlen( $value->bytes ) === $length, Reason::BadKey, 'parameter ' . $label . ' is the wrong length' );

		return $value->bytes;
	}
}
