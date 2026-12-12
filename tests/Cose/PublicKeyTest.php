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

	public function test_type_and_algorithm_must_agree(): void {
		$cose    = ( new Authenticator( Algorithm::ES256 ) )->cose();
		$cose[3] = -257;

		$this->assertRefused( Reason::BadKey, $cose );
	}

	public function test_es256_needs_p256(): void {
		$cose     = ( new Authenticator( Algorithm::ES256 ) )->cose();
		$cose[-1] = 2;

		$this->assertRefused( Reason::BadKey, $cose );
	}

	public function test_a_point_off_the_curve_is_refused(): void {
		$cose     = ( new Authenticator( Algorithm::ES256 ) )->cose();
		$y        = $cose[-3]->bytes;
		$y[31]    = chr( ord( $y[31] ) ^ 1 );
		$cose[-3] = new ByteString( $y );

		$this->assertRefused( Reason::BadKey, $cose );
	}

	public function test_coordinates_are_32_bytes(): void {
		$cose     = ( new Authenticator( Algorithm::ES256 ) )->cose();
		$cose[-2] = new ByteString( substr( $cose[-2]->bytes, 1 ) );

		$this->assertRefused( Reason::BadKey, $cose );
	}

	public function test_coordinates_are_bytes_not_text(): void {
		$cose     = ( new Authenticator( Algorithm::ES256 ) )->cose();
		$cose[-2] = str_repeat( 'a', 32 );

		$this->assertRefused( Reason::BadKey, $cose );
	}

	#[DataProvider( 'algorithms' )]
	public function test_a_private_key_is_refused( Algorithm $algorithm ): void {
		$cose = ( new Authenticator( $algorithm ) )->cose();
		$cose[ Algorithm::RS256 === $algorithm ? -3 : -4 ] = new ByteString( random_bytes( 32 ) );

		$this->assertRefused( Reason::BadKey, $cose );
	}

	public function test_eddsa_needs_ed25519(): void {
		$cose     = ( new Authenticator( Algorithm::EdDSA ) )->cose();
		$cose[-1] = 7; // Ed448.

		$this->assertRefused( Reason::UnsupportedAlgorithm, $cose );
	}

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

	public function test_rsa_exponent_must_be_odd_and_not_one(): void {
		foreach ( array( "\x01", "\x01\x00\x00", '' ) as $e ) {
			$cose     = ( new Authenticator( Algorithm::RS256 ) )->cose();
			$cose[-2] = new ByteString( $e );

			$this->assertRefused( Reason::BadKey, $cose );
		}
	}

	public function test_an_unknown_algorithm_is_unsupported(): void {
		$this->assertRefused( Reason::UnsupportedAlgorithm, array(
			1 => 2,
			3 => -35,
		) );
	}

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
