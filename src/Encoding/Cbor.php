<?php
/**
 * The CBOR a passkey sends.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Encoding;

use SugarCommerce\Passkeys\Failure;
use SugarCommerce\Passkeys\Reason;

/**
 * Decodes CBOR (RFC 8949) as far as WebAuthn uses it, and refuses the rest.
 *
 * A passkey's attestation object and public key are CBOR: integers, byte
 * strings, text, arrays, maps, and true/false/null in an extension. That
 * is all this reads. Tags, floats, indefinite lengths and duplicate map
 * keys are refused, not skipped, because every one is a way to make two
 * readers see different things in the same bytes, and nothing an
 * authenticator sends needs them (CTAP2 requires its canonical form).
 * That form's shortest lengths and key order are not asked for: a longer
 * spelling of a value reads as the same value, and a key met twice is
 * refused however it is spelled, so nothing is left to disagree about.
 *
 * Every length is checked against the bytes left before anything is read,
 * and nesting is capped, so hostile input fails fast instead of eating
 * memory or the stack.
 *
 *     [ $value, $end ] = Cbor::decode_first( $bytes );   // and where it ended
 *     $value           = Cbor::decode( $bytes );         // all of it, or a Failure
 *
 * Byte strings come back as ByteString, text as a PHP string, maps as
 * arrays keyed by int or string.
 *
 * @since 1.0.0
 */
final class Cbor {

	/**
	 * How deep arrays and maps may nest. A COSE key is one level; an
	 * attestation object is three.
	 *
	 * @since 1.0.0
	 */
	private const int MAX_DEPTH = 16;

	/**
	 * Decode one value that must be the whole input.
	 *
	 * @since 1.0.0
	 *
	 * @param string $bytes The CBOR.
	 *
	 * @return mixed
	 *
	 * @throws Failure When it is not valid CBOR, or has bytes left over.
	 */
	public static function decode( string $bytes ): mixed {
		[ $value, $end ] = self::decode_first( $bytes );

		Failure::unless( strlen( $bytes ) === $end, Reason::Malformed, 'CBOR: bytes after the value' );

		return $value;
	}

	/**
	 * Decode the first value, and say where it ended.
	 *
	 * For authenticator data, where a public key is followed by more data.
	 *
	 * @since 1.0.0
	 *
	 * @param string $bytes  The CBOR.
	 * @param int    $offset Where the value starts.
	 *
	 * @return array{0: mixed, 1: int} The value, and the offset after it.
	 *
	 * @throws Failure When it is not valid CBOR.
	 */
	public static function decode_first( string $bytes, int $offset = 0 ): array {
		Failure::unless( $offset >= 0 && $offset < strlen( $bytes ), Reason::Malformed, 'CBOR: nothing to read' );

		return self::item( $bytes, $offset, 0 );
	}

	/**
	 * One data item.
	 *
	 * @param string $bytes  The CBOR.
	 * @param int    $offset Where it starts.
	 * @param int    $depth  How deep inside arrays and maps it is.
	 *
	 * @return array{0: mixed, 1: int}
	 *
	 * @throws Failure When it is not valid, or not allowed.
	 */
	private static function item( string $bytes, int $offset, int $depth ): array {
		Failure::unless( $depth <= self::MAX_DEPTH, Reason::Malformed, 'CBOR: nested too deep' );

		$initial = ord( self::take( $bytes, $offset, 1 ) );
		$major   = $initial >> 5;
		$info    = $initial & 0x1f;
		++$offset;

		if ( 7 === $major ) {
			return array( self::simple( $info ), $offset );
		}

		[ $argument, $offset ] = self::argument( $bytes, $offset, $info );

		switch ( $major ) {
			case 0:
				return array( $argument, $offset );

			case 1:
				// -1 - n, which fits whenever n does.
				return array( -1 - $argument, $offset );

			case 2:
				return array( new ByteString( self::take( $bytes, $offset, $argument ) ), $offset + $argument );

			case 3:
				$text = self::take( $bytes, $offset, $argument );
				// PCRE's own check, not mb_check_encoding(): a host without mbstring still decodes.
				Failure::unless( 1 === preg_match( '//u', $text ), Reason::Malformed, 'CBOR: text is not UTF-8' );

				return array( $text, $offset + $argument );

			case 4:
				return self::array( $bytes, $offset, $argument, $depth );

			case 5:
				return self::map( $bytes, $offset, $argument, $depth );

			default:
				throw new Failure( Reason::Malformed, 'CBOR: tags are not accepted' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a Failure is logged and answered with a fixed sentence, never printed.
		}
	}

	/**
	 * The count or value after an initial byte.
	 *
	 * @param string $bytes  The CBOR.
	 * @param int    $offset Where the argument starts.
	 * @param int    $info   The initial byte's low five bits.
	 *
	 * @return array{0: int, 1: int} The argument, and the offset after it.
	 *
	 * @throws Failure For an indefinite length, a reserved value or one past PHP_INT_MAX.
	 */
	private static function argument( string $bytes, int $offset, int $info ): array {
		if ( $info < 24 ) {
			return array( $info, $offset );
		}

		Failure::unless( $info <= 27, Reason::Malformed, 'CBOR: indefinite or reserved length' );

		$size  = 1 << ( $info - 24 );
		$value = 0;

		foreach ( str_split( self::take( $bytes, $offset, $size ) ) as $byte ) {
			Failure::unless( $value <= ( PHP_INT_MAX >> 8 ), Reason::Malformed, 'CBOR: integer too large' );
			$value = ( $value << 8 ) | ord( $byte );
		}

		return array( $value, $offset + $size );
	}

	/**
	 * An array of items.
	 *
	 * @param string $bytes  The CBOR.
	 * @param int    $offset Where the first item starts.
	 * @param int    $count  How many items.
	 * @param int    $depth  How deep the array is.
	 *
	 * @return array{0: array<int, mixed>, 1: int}
	 *
	 * @throws Failure When an item is not valid.
	 */
	private static function array( string $bytes, int $offset, int $count, int $depth ): array {
		// Each item is at least a byte: a count past what is left is a lie.
		Failure::unless( $count <= strlen( $bytes ) - $offset, Reason::Malformed, 'CBOR: array longer than its input' );

		$items = array();

		for ( $i = 0; $i < $count; $i++ ) {
			[ $items[], $offset ] = self::item( $bytes, $offset, $depth + 1 );
		}

		return array( $items, $offset );
	}

	/**
	 * A map of int or text keys.
	 *
	 * @param string $bytes  The CBOR.
	 * @param int    $offset Where the first key starts.
	 * @param int    $count  How many pairs.
	 * @param int    $depth  How deep the map is.
	 *
	 * @return array{0: array<int|string, mixed>, 1: int}
	 *
	 * @throws Failure For another kind of key, or a key twice.
	 */
	private static function map( string $bytes, int $offset, int $count, int $depth ): array {
		Failure::unless( $count * 2 <= strlen( $bytes ) - $offset, Reason::Malformed, 'CBOR: map longer than its input' );

		$map   = array();
		$kinds = array();

		for ( $i = 0; $i < $count; $i++ ) {
			[ $key, $offset ] = self::item( $bytes, $offset, $depth + 1 );

			Failure::unless( is_int( $key ) || is_string( $key ), Reason::Malformed, 'CBOR: a map key must be an integer or text' );

			// PHP would make the text key "1" the integer 1, so keep the
			// two apart by kind before checking for a repeat.
			$kind = ( is_int( $key ) ? 'i:' : 's:' ) . $key;
			Failure::unless( ! isset( $kinds[ $kind ] ), Reason::Malformed, 'CBOR: a map key appears twice' );
			Failure::unless( ! ( is_string( $key ) && is_numeric( $key ) && (string) (int) $key === $key ), Reason::Malformed, 'CBOR: integer-like text key' );
			$kinds[ $kind ] = true;

			[ $map[ $key ], $offset ] = self::item( $bytes, $offset, $depth + 1 );
		}

		return array( $map, $offset );
	}

	/**
	 * false, true or null. Floats and other simple values are refused.
	 *
	 * @param int $info The initial byte's low five bits.
	 *
	 * @return bool|null
	 *
	 * @throws Failure For anything else.
	 */
	private static function simple( int $info ): ?bool {
		return match ( $info ) {
			20      => false,
			21      => true,
			22      => null,
			default => throw new Failure( Reason::Malformed, 'CBOR: floats and other simple values are not accepted' ), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a Failure is logged and answered with a fixed sentence, never printed.
		};
	}

	/**
	 * Bytes that must be there.
	 *
	 * @param string $bytes  The CBOR.
	 * @param int    $offset Where they start.
	 * @param int    $length How many.
	 *
	 * @return string
	 *
	 * @throws Failure When the input ends first.
	 */
	private static function take( string $bytes, int $offset, int $length ): string {
		Failure::unless( $length >= 0 && $length <= strlen( $bytes ) - $offset, Reason::Malformed, 'CBOR: input ends early' );

		return substr( $bytes, $offset, $length );
	}
}
