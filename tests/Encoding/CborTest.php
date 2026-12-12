<?php
/**
 * The CBOR decoder.
 *
 * @package SugarCommerce\Passkeys
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Tests\Encoding;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SugarCommerce\Passkeys\Encoding\ByteString;
use SugarCommerce\Passkeys\Encoding\Cbor;
use SugarCommerce\Passkeys\Failure;
use SugarCommerce\Passkeys\Reason;
use SugarCommerce\Passkeys\Tests\Support\CborWriter;

/**
 * Reads what WebAuthn sends (RFC 8949 appendix A examples among them) and
 * refuses everything else.
 */
final class CborTest extends TestCase {

	/**
	 * Encodings from RFC 8949 appendix A, and what they decode to.
	 *
	 * @return array<string, array{string, mixed}>
	 */
	public static function rfc_examples(): array {
		return array(
			'0'                    => array( '00', 0 ),
			'23'                   => array( '17', 23 ),
			'24'                   => array( '1818', 24 ),
			'1000'                 => array( '1903e8', 1000 ),
			'1000000'              => array( '1a000f4240', 1000000 ),
			'1000000000000'        => array( '1b000000e8d4a51000', 1000000000000 ),
			'-1'                   => array( '20', -1 ),
			'-1000'                => array( '3903e7', -1000 ),
			'false'                => array( 'f4', false ),
			'true'                 => array( 'f5', true ),
			'null'                 => array( 'f6', null ),
			'""'                   => array( '60', '' ),
			'"IETF"'               => array( '6449455446', 'IETF' ),
			'"ü"'             => array( '62c3bc', "\u{00fc}" ),
			'[1, [2, 3], [4, 5]]'  => array( '8301820203820405', array( 1, array( 2, 3 ), array( 4, 5 ) ) ),
			'{1: 2, 3: 4}'         => array(
				'a201020304',
				array(
					1 => 2,
					3 => 4,
				),
			),
			'{"a": 1, "b": [2,3]}' => array(
				'a26161016162820203',
				array(
					'a' => 1,
					'b' => array( 2, 3 ),
				),
			),
		);
	}

	/**
	 * It reads the RFC examples.
	 *
	 * @return void
	 */
	#[DataProvider( 'rfc_examples' )]
	public function test_it_reads_the_rfc_examples( string $hex, mixed $expected ): void {
		$this->assertSame( $expected, Cbor::decode( hex2bin( $hex ) ) );
	}

	/**
	 * Bytes and text stay apart.
	 *
	 * @return void
	 */
	public function test_bytes_and_text_stay_apart(): void {
		$value = Cbor::decode( hex2bin( '4401020304' ) );

		$this->assertInstanceOf( ByteString::class, $value );
		$this->assertSame( "\x01\x02\x03\x04", $value->bytes );
	}

	/**
	 * Decode first says where the value ended.
	 *
	 * @return void
	 */
	public function test_decode_first_says_where_the_value_ended(): void {
		[ $value, $end ] = Cbor::decode_first( hex2bin( '0102' ) );

		$this->assertSame( array( 1, 1 ), array( $value, $end ) );
	}

	/**
	 * What must be refused.
	 *
	 * @return array<string, array{string}>
	 */
	public static function refused(): array {
		return array(
			'nothing'                 => array( '' ),
			'trailing bytes'          => array( '0000' ),
			'cut-short integer'       => array( '19' . '03' ),
			'cut-short bytes'         => array( '44010203' ),
			'cut-short array'         => array( '830102' ),
			'tag'                     => array( 'c11a514b67b0' ),
			'half float'              => array( 'f93c00' ),
			'double'                  => array( 'fb3ff199999999999a' ),
			'undefined'               => array( 'f7' ),
			'indefinite bytes'        => array( '5f42010243030405ff' ),
			'indefinite array'        => array( '9f0102ff' ),
			'reserved length'         => array( '1c' ),
			'break on its own'        => array( 'ff' ),
			'text not UTF-8'          => array( '62c328' ),
			'duplicate key'           => array( 'a201020103' ),
			'array key'               => array( 'a1800102' ),
			'integer-like text key'   => array( 'a1613101' ),
			'huge length'             => array( '5b7fffffffffffffff' ),
			'integer past PHP_INT_MAX' => array( '1bffffffffffffffff' ),
			'array count past input'  => array( '9a7fffffff' ),
			'map count past input'    => array( 'ba7fffffff' ),
		);
	}

	/**
	 * It refuses.
	 *
	 * @return void
	 */
	#[DataProvider( 'refused' )]
	public function test_it_refuses( string $hex ): void {
		try {
			Cbor::decode( (string) hex2bin( $hex ) );
		} catch ( Failure $failure ) {
			$this->assertSame( Reason::Malformed, $failure->reason );

			return;
		}

		$this->fail( 'Decoded ' . $hex );
	}

	/**
	 * Nesting is capped.
	 *
	 * @return void
	 */
	public function test_nesting_is_capped(): void {
		$deep = 1;

		for ( $i = 0; $i < 20; $i++ ) {
			$deep = array( $deep );
		}

		$this->expectException( Failure::class );

		Cbor::decode( CborWriter::encode( $deep ) );
	}
}
