<?php
/**
 * A CBOR byte string.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Encoding;

/**
 * Bytes, as opposed to text.
 *
 * CBOR tells the two apart and WebAuthn relies on it -- a key's `x` is
 * bytes, an attestation's `fmt` is text -- but a PHP string is either, so
 * the decoder wraps bytes in this to keep the difference.
 *
 * @since 1.0.0
 */
final readonly class ByteString {

	/**
	 * Wrap some bytes.
	 *
	 * @since 1.0.0
	 *
	 * @param string $bytes Raw binary.
	 */
	public function __construct( public string $bytes ) {}
}
