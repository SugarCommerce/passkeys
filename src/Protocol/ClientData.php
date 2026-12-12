<?php
/**
 * What the browser says about the request.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Protocol;

use JsonException;
use SugarCommerce\Passkeys\Failure;
use SugarCommerce\Passkeys\Reason;
use SugarCommerce\Security\Base64Url;

/**
 * clientDataJSON (WebAuthn section 5.8.1): the ceremony type, the
 * challenge, and the page that asked, written by the browser and signed
 * over (as its hash) by the authenticator.
 *
 * Read as JSON, never by matching text. The checks against what was
 * expected are the ceremony's, not this class's.
 *
 * @since 1.0.0
 */
final readonly class ClientData {

	/**
	 * Make one. Use parse().
	 *
	 * @param string      $raw          The bytes, as hashed.
	 * @param string      $type         `webauthn.create` or `webauthn.get`.
	 * @param string      $challenge    The challenge, decoded to bytes.
	 * @param string      $origin       The page's origin.
	 * @param bool        $cross_origin Whether it was asked from a frame of another site.
	 * @param string|null $top_origin   That site, when it was.
	 */
	private function __construct(
		public string $raw,
		public string $type,
		public string $challenge,
		public string $origin,
		public bool $cross_origin,
		public ?string $top_origin,
	) {}

	/**
	 * Read clientDataJSON.
	 *
	 * @since 1.0.0
	 *
	 * @param string $raw The bytes.
	 *
	 * @return self
	 *
	 * @throws Failure When it is not valid client data.
	 */
	public static function parse( string $raw ): self {
		try {
			$data = json_decode( $raw, true, 8, JSON_THROW_ON_ERROR );
		} catch ( JsonException ) {
			throw new Failure( Reason::Malformed, 'clientDataJSON is not JSON' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a Failure is logged and answered with a fixed sentence, never printed.
		}

		Failure::unless( is_array( $data ), Reason::Malformed, 'clientDataJSON is not an object' );

		foreach ( array( 'type', 'challenge', 'origin' ) as $field ) {
			Failure::unless( is_string( $data[ $field ] ?? null ), Reason::Malformed, 'clientDataJSON has no ' . $field );
		}

		$challenge = Base64Url::decode( $data['challenge'] );
		Failure::unless( false !== $challenge, Reason::WrongChallenge, 'challenge is not base64url' );

		$cross = $data['crossOrigin'] ?? false;
		Failure::unless( is_bool( $cross ), Reason::Malformed, 'crossOrigin is not a boolean' );

		$top = $data['topOrigin'] ?? null;
		Failure::unless( null === $top || is_string( $top ), Reason::Malformed, 'topOrigin is not text' );

		return new self( $raw, $data['type'], $challenge, $data['origin'], $cross, $top );
	}

	/**
	 * SHA-256 of the bytes, as the authenticator signed it.
	 *
	 * @since 1.0.0
	 *
	 * @return string 32 bytes.
	 */
	public function hash(): string {
		return hash( 'sha256', $this->raw, true );
	}
}
