<?php
/**
 * A credential as the browser posts it.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Protocol;

use SugarCommerce\Passkeys\Failure;
use SugarCommerce\Passkeys\Reason;
use SugarCommerce\Security\Base64Url;

/**
 * A PublicKeyCredential's JSON form (WebAuthn section 5.1, toJSON()):
 * RegistrationResponseJSON or AuthenticationResponseJSON, every binary
 * field base64url.
 *
 * Checks only the shape -- `type` is `public-key`, `id` and `rawId` are
 * the same credential, the fields a ceremony reads are there and decode.
 * Whether they are right is the ceremony's to say.
 *
 *     $credential = Credential::from_json( $posted );
 *     $credential->id;                          // raw bytes
 *     $credential->binary( 'clientDataJSON' );  // from `response`
 *
 * @since 1.0.0
 */
final readonly class Credential {

	/**
	 * The most a posted credential may be, in bytes of JSON -- or of text
	 * across its fields, when it arrives decoded. A real one is a few
	 * kilobytes; an RSA key and attestation certificates stay well under
	 * this. The CBOR inside a field costs many times its size in memory to
	 * read, so this is checked before any of it is.
	 *
	 * @since 1.0.0
	 */
	public const int MAX_JSON = 65536;

	/**
	 * Make one. Use from_json() or from_array().
	 *
	 * @param string                   $id         The credential ID, raw.
	 * @param array<string, mixed>     $response   The `response` member.
	 * @param string                   $attachment `platform`, `cross-platform` or ''.
	 */
	private function __construct(
		public string $id,
		private array $response,
		public string $attachment,
	) {}

	/**
	 * Read a credential from the JSON the browser posted.
	 *
	 * @since 1.0.0
	 *
	 * @param string $json The JSON.
	 *
	 * @return self
	 *
	 * @throws Failure When it is not a credential.
	 */
	public static function from_json( string $json ): self {
		Failure::unless( strlen( $json ) <= self::MAX_JSON, Reason::Malformed, 'credential JSON too large' );

		$data = json_decode( $json, true, 16 );

		Failure::unless( is_array( $data ), Reason::Malformed, 'credential is not a JSON object' );

		return self::from_array( $data );
	}

	/**
	 * Read a credential already decoded, as a REST request hands it over.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $data The decoded JSON.
	 *
	 * @return self
	 *
	 * @throws Failure When it is not a credential.
	 */
	public static function from_array( array $data ): self {
		$size = 0;

		array_walk_recursive(
			$data,
			static function ( mixed $value ) use ( &$size ): void {
				$size += is_string( $value ) ? strlen( $value ) : 0;
			}
		);

		Failure::unless( $size <= self::MAX_JSON, Reason::Malformed, 'credential too large' );
		Failure::unless( 'public-key' === ( $data['type'] ?? null ), Reason::Malformed, 'type is not public-key' );
		Failure::unless( is_string( $data['id'] ?? null ) && is_string( $data['rawId'] ?? null ), Reason::Malformed, 'no id' );
		Failure::unless( $data['id'] === $data['rawId'], Reason::WrongCredential, 'id and rawId differ' );
		Failure::unless( is_array( $data['response'] ?? null ), Reason::Malformed, 'no response' );

		$id = self::decode( $data['id'] );
		Failure::unless( false !== $id, Reason::Malformed, 'id is not base64url' );

		$attachment = $data['authenticatorAttachment'] ?? '';

		return new self( $id, $data['response'], in_array( $attachment, array( 'platform', 'cross-platform' ), true ) ? $attachment : '' );
	}

	/**
	 * A required binary field of `response`.
	 *
	 * @since 1.0.0
	 *
	 * @param string $field e.g. `clientDataJSON`.
	 *
	 * @return string Raw bytes.
	 *
	 * @throws Failure When it is missing or not base64url.
	 */
	public function binary( string $field ): string {
		$value = $this->optional( $field );

		Failure::unless( null !== $value, Reason::Malformed, $field . ' is missing' );

		return $value;
	}

	/**
	 * An optional binary field of `response`: absent, null and '' are all
	 * none.
	 *
	 * @since 1.0.0
	 *
	 * @param string $field e.g. `userHandle`.
	 *
	 * @return string|null Raw bytes, or null.
	 *
	 * @throws Failure When it is there but not base64url.
	 */
	public function optional( string $field ): ?string {
		$value = $this->response[ $field ] ?? null;

		if ( null === $value || '' === $value ) {
			return null;
		}

		Failure::unless( is_string( $value ), Reason::Malformed, $field . ' is not text' );

		$bytes = self::decode( $value );
		Failure::unless( false !== $bytes, Reason::Malformed, $field . ' is not base64url' );

		return $bytes;
	}

	/**
	 * Base64url, tolerating the padding WebAuthn leaves off but some
	 * libraries put back. Padding carries nothing, so dropping it changes
	 * no byte.
	 *
	 * @param string $value Encoded.
	 *
	 * @return string|false Raw bytes, or false.
	 */
	private static function decode( string $value ): string|false {
		return Base64Url::decode( rtrim( $value, '=' ) );
	}

	/**
	 * The transports the browser reports the authenticator using, the
	 * known ones only, so a later sign-in can hint at them.
	 *
	 * @since 1.0.0
	 *
	 * @return string[] e.g. `[ 'internal', 'hybrid' ]`.
	 */
	public function transports(): array {
		$known = array( 'ble', 'hybrid', 'internal', 'nfc', 'smart-card', 'usb' );
		$given = $this->response['transports'] ?? array();

		if ( ! is_array( $given ) ) {
			return array();
		}

		return array_values( array_unique( array_intersect( array_filter( $given, 'is_string' ), $known ) ) );
	}
}
