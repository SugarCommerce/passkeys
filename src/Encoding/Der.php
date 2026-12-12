<?php
/**
 * Public keys in the form OpenSSL reads.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Encoding;

/**
 * Builds a SubjectPublicKeyInfo (RFC 5280) from a key's raw parts, and
 * wraps it as PEM for openssl_pkey_get_public().
 *
 * Only builds -- it never parses DER, so there is no parser to attack.
 * The ECDSA signatures a passkey sends are already DER, and OpenSSL
 * reads those itself.
 *
 * @since 1.0.0
 */
final class Der {

	/**
	 * SEQUENCE { id-ecPublicKey, prime256v1 } then a BIT STRING header for
	 * 65 bytes: everything before the uncompressed P-256 point.
	 *
	 * @since 1.0.0
	 */
	private const string P256_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

	/**
	 * SEQUENCE { rsaEncryption, NULL }.
	 *
	 * @since 1.0.0
	 */
	private const string RSA_ALGORITHM = '300d06092a864886f70d0101010500';

	/**
	 * A P-256 public key.
	 *
	 * @since 1.0.0
	 *
	 * @param string $x 32 bytes.
	 * @param string $y 32 bytes.
	 *
	 * @return string PEM.
	 */
	public static function p256( string $x, string $y ): string {
		return self::pem( hex2bin( self::P256_PREFIX ) . "\x04" . $x . $y );
	}

	/**
	 * An RSA public key.
	 *
	 * @since 1.0.0
	 *
	 * @param string $n Modulus, big-endian.
	 * @param string $e Exponent, big-endian.
	 *
	 * @return string PEM.
	 */
	public static function rsa( string $n, string $e ): string {
		$key = self::tlv( 0x30, self::integer( $n ) . self::integer( $e ) );

		// A BIT STRING starts with how many bits of its last byte are unused.
		return self::pem( self::tlv( 0x30, hex2bin( self::RSA_ALGORITHM ) . self::tlv( 0x03, "\x00" . $key ) ) );
	}

	/**
	 * A non-negative INTEGER: leading zeros dropped, and one put back when
	 * the top bit would otherwise read as a sign.
	 *
	 * @since 1.0.0
	 *
	 * @param string $bytes Big-endian.
	 *
	 * @return string
	 */
	public static function integer( string $bytes ): string {
		$bytes = ltrim( $bytes, "\x00" );

		if ( '' === $bytes || ord( $bytes[0] ) & 0x80 ) {
			$bytes = "\x00" . $bytes;
		}

		return self::tlv( 0x02, $bytes );
	}

	/**
	 * Tag, length, value.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $tag   The tag byte.
	 * @param string $value The contents.
	 *
	 * @return string
	 */
	public static function tlv( int $tag, string $value ): string {
		$length = strlen( $value );

		if ( $length < 0x80 ) {
			return chr( $tag ) . chr( $length ) . $value;
		}

		$octets = ltrim( pack( 'N', $length ), "\x00" );

		return chr( $tag ) . chr( 0x80 | strlen( $octets ) ) . $octets . $value;
	}

	/**
	 * DER as PEM.
	 *
	 * @param string $der A SubjectPublicKeyInfo.
	 *
	 * @return string
	 */
	private static function pem( string $der ): string {
		return "-----BEGIN PUBLIC KEY-----\n" . chunk_split( sodium_bin2base64( $der, SODIUM_BASE64_VARIANT_ORIGINAL ), 64, "\n" ) . "-----END PUBLIC KEY-----\n";
	}
}
