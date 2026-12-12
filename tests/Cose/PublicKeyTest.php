<?php
/**
 * COSE public keys.
 *
 * @package SugarCommerce\Passkeys
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Tests\Cose;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SugarCommerce\Passkeys\Cose\Algorithm;
use SugarCommerce\Passkeys\Cose\PublicKey;
use SugarCommerce\Passkeys\Encoding\ByteString;
use SugarCommerce\Passkeys\Failure;
use SugarCommerce\Passkeys\Reason;
use SugarCommerce\Passkeys\Tests\Support\Authenticator;
use SugarCommerce\Passkeys\Tests\Support\CborWriter;

/**
 * Every key type verifies its own signatures and nobody else's; keys that
 * are not what they claim are refused.
 */
final class PublicKeyTest extends TestCase {

	/**
	 * Every algorithm.
	 *
	 * @return array<string, array{Algorithm}>
	 */
	public static function algorithms(): array {
		$all = array();

		foreach ( Algorithm::cases() as $algorithm ) {
			$all[ $algorithm->name ] = array( $algorithm );
		}

		return $all;
	}

	/**
	 * It verifies its own signatures only.
	 *
	 * @return void
	 */
	#[DataProvider( 'algorithms' )]
	public function test_it_verifies_its_own_signatures_only( Algorithm $algorithm ): void {
		$device = new Authenticator( $algorithm );
		$key    = PublicKey::from_cose( CborWriter::encode( $device->cose() ) );

		$this->assertSame( $algorithm, $key->algorithm );
		$this->assertTrue( $key->verify( 'signed', $device->sign( 'signed' ) ) );
		$this->assertFalse( $key->verify( 'signed!', $device->sign( 'signed' ) ) );
		$this->assertFalse( $key->verify( 'signed', ( new Authenticator( $algorithm ) )->sign( 'signed' ) ) );
		$this->assertFalse( $key->verify( 'signed', '' ) );
		$this->assertFalse( $key->verify( 'signed', random_bytes( 64 ) ) );
	}

	/**
	 * Type and algorithm must agree.
	 *
	 * @return void
	 */
	public function test_type_and_algorithm_must_agree(): void {
		$cose    = ( new Authenticator( Algorithm::ES256 ) )->cose();
		$cose[3] = -257;

		$this->assertRefused( Reason::BadKey, $cose );
	}

	/**
	 * ES256 needs p256.
	 *
	 * @return void
	 */
	public function test_es256_needs_p256(): void {
		$cose     = ( new Authenticator( Algorithm::ES256 ) )->cose();
		$cose[-1] = 2;

		$this->assertRefused( Reason::BadKey, $cose );
	}

	/**
	 * A point off the curve is refused.
	 *
	 * @return void
	 */
	public function test_a_point_off_the_curve_is_refused(): void {
		$cose     = ( new Authenticator( Algorithm::ES256 ) )->cose();
		$y        = $cose[-3]->bytes;
		$y[31]    = chr( ord( $y[31] ) ^ 1 );
		$cose[-3] = new ByteString( $y );

		$this->assertRefused( Reason::BadKey, $cose );
	}

	/**
	 * Coordinates are 32 bytes.
	 *
	 * @return void
	 */
	public function test_coordinates_are_32_bytes(): void {
		$cose     = ( new Authenticator( Algorithm::ES256 ) )->cose();
		$cose[-2] = new ByteString( substr( $cose[-2]->bytes, 1 ) );

		$this->assertRefused( Reason::BadKey, $cose );
	}

	/**
	 * Coordinates are bytes not text.
	 *
	 * @return void
	 */
	public function test_coordinates_are_bytes_not_text(): void {
		$cose     = ( new Authenticator( Algorithm::ES256 ) )->cose();
		$cose[-2] = str_repeat( 'a', 32 );

		$this->assertRefused( Reason::BadKey, $cose );
	}

	/**
	 * A private key is refused.
	 *
	 * @return void
	 */
	#[DataProvider( 'algorithms' )]
	public function test_a_private_key_is_refused( Algorithm $algorithm ): void {
		$cose = ( new Authenticator( $algorithm ) )->cose();
		$cose[ Algorithm::RS256 === $algorithm ? -3 : -4 ] = new ByteString( random_bytes( 32 ) );

		$this->assertRefused( Reason::BadKey, $cose );
	}

	/**
	 * EdDSA needs ed25519.
	 *
	 * @return void
	 */
	public function test_eddsa_needs_ed25519(): void {
		$cose     = ( new Authenticator( Algorithm::EdDSA ) )->cose();
		$cose[-1] = 7; // Ed448.

		$this->assertRefused( Reason::UnsupportedAlgorithm, $cose );
	}

	/**
	 * Rsa under 2048 bits is refused.
	 *
	 * @return void
	 */
	public function test_rsa_under_2048_bits_is_refused(): void {
		$key  = openssl_pkey_new(
			array(
				'private_key_type' => OPENSSL_KEYTYPE_RSA,
				'private_key_bits' => 1024,
			)
		);
		$rsa  = openssl_pkey_get_details( $key )['rsa'];
		$cose = array(
			1  => 3,
			3  => -257,
			-1 => new ByteString( $rsa['n'] ),
			-2 => new ByteString( $rsa['e'] ),
		);

		$this->assertRefused( Reason::BadKey, $cose );
	}

	/**
	 * A key a few bits short of 2048 is refused, though it fills as many
	 * bytes: its length is counted in bits.
	 *
	 * @return void
	 */
	public function test_rsa_a_few_bits_short_is_refused(): void {
		$cose     = ( new Authenticator( Algorithm::RS256 ) )->cose();
		$n        = ltrim( $cose[-1]->bytes, "\x00" );
		$n[0]     = "\x01";
		$cose[-1] = new ByteString( $n );

		$this->assertSame( 256, strlen( $n ) );
		$this->assertRefused( Reason::BadKey, $cose );
	}

	/**
	 * A key past 8192 bits is refused: no authenticator makes one, and
	 * checking a signature against it is work somebody else pays for.
	 *
	 * @return void
	 */
	public function test_rsa_over_8192_bits_is_refused(): void {
		$cose     = ( new Authenticator( Algorithm::RS256 ) )->cose();
		$cose[-1] = new ByteString( "\x80" . random_bytes( 1023 ) . "\x01" );

		$this->assertRefused( Reason::BadKey, $cose );
	}

	/**
	 * A signature of the right length that is not one is no signature:
	 * answered, never thrown, whichever sodium PHP has.
	 *
	 * @return void
	 */
	public function test_a_malformed_eddsa_signature_is_only_wrong(): void {
		$key = PublicKey::from_cose( CborWriter::encode( ( new Authenticator( Algorithm::EdDSA ) )->cose() ) );

		foreach ( array( str_repeat( "\x00", 64 ), str_repeat( "\xff", 64 ), 'short' ) as $signature ) {
			$this->assertFalse( $key->verify( 'data', $signature ) );
		}
	}

	/**
	 * Rsa exponent must be odd and not one.
	 *
	 * @return void
	 */
	public function test_rsa_exponent_must_be_odd_and_not_one(): void {
		foreach ( array( "\x01", "\x01\x00\x00", '' ) as $e ) {
			$cose     = ( new Authenticator( Algorithm::RS256 ) )->cose();
			$cose[-2] = new ByteString( $e );

			$this->assertRefused( Reason::BadKey, $cose );
		}
	}

	/**
	 * An unknown algorithm is unsupported.
	 *
	 * @return void
	 */
	public function test_an_unknown_algorithm_is_unsupported(): void {
		$this->assertRefused( Reason::UnsupportedAlgorithm, array(
			1 => 2,
			3 => -35,
		) );
	}

	/**
	 * No algorithm is refused.
	 *
	 * @return void
	 */
	public function test_no_algorithm_is_refused(): void {
		$cose = ( new Authenticator() )->cose();
		unset( $cose[3] );

		$this->assertRefused( Reason::BadKey, $cose );
	}

	/**
	 * Assert a COSE map is refused for a reason.
	 *
	 * @param Reason              $reason The reason.
	 * @param array<int, mixed>   $cose   The map.
	 *
	 * @return void
	 */
	private function assertRefused( Reason $reason, array $cose ): void {
		try {
			PublicKey::from_cose( CborWriter::encode( $cose ) );
		} catch ( Failure $failure ) {
			$this->assertSame( $reason, $failure->reason, $failure->getMessage() );

			return;
		}

		$this->fail( 'Accepted the key.' );
	}
}
