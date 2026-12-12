<?php
/**
 * CBOR encoding, for building test messages.
 *
 * @package SugarCommerce\Passkeys
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Tests\Support;

use InvalidArgumentException;
use SugarCommerce\Passkeys\Encoding\ByteString;

/**
 * Encodes what an authenticator sends: integers, ByteString as bytes, PHP
 * strings as text, lists as arrays, other arrays (and the empty array) as
 * maps, and true/false/null. Tests only.
 */
final class CborWriter {

	/**
	 * Encode a value.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	public static function encode( mixed $value ): string {
		return match ( true ) {
			is_int( $value )                   => $value >= 0 ? self::head( 0, $value ) : self::head( 1, -1 - $value ),
			$value instanceof ByteString       => self::head( 2, strlen( $value->bytes ) ) . $value->bytes,
			is_string( $value )                => self::head( 3, strlen( $value ) ) . $value,
			false === $value                   => "\xf4",
			true === $value                    => "\xf5",
			null === $value                    => "\xf6",
			is_array( $value ) && array() !== $value && array_is_list( $value ) => self::head( 4, count( $value ) ) . implode( '', array_map( self::encode( ... ), $value ) ),
			is_array( $value )                 => self::map( $value ),
			default                            => throw new InvalidArgumentException( 'Cannot encode ' . get_debug_type( $value ) ),
		};
	}

	/**
	 * A head: major type and argument, in the shortest form.
	 *
	 * @param int $major 0-7.
	 * @param int $n     The argument.
	 *
	 * @return string
	 */
	public static function head( int $major, int $n ): string {
		$type = $major << 5;

		return match ( true ) {
			$n < 24          => chr( $type | $n ),
			$n < 0x100       => chr( $type | 24 ) . chr( $n ),
			$n < 0x10000     => chr( $type | 25 ) . pack( 'n', $n ),
			$n < 0x100000000 => chr( $type | 26 ) . pack( 'N', $n ),
			default          => chr( $type | 27 ) . pack( 'J', $n ),
		};
	}

	/**
	 * A map.
	 *
	 * @param array<int|string, mixed> $map The map.
	 *
	 * @return string
	 */
	private static function map( array $map ): string {
		$out = self::head( 5, count( $map ) );

		foreach ( $map as $key => $value ) {
			$out .= self::encode( $key ) . self::encode( $value );
		}

		return $out;
	}
}
