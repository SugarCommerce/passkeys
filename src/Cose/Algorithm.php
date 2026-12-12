<?php
/**
 * The signature algorithms a passkey may use here.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Cose;

/**
 * COSE algorithm identifiers (IANA "COSE Algorithms"), in the order a site
 * asks for them.
 *
 * These three cover every passkey in use: Apple, Google and password
 * managers make ES256; YubiKeys and other security keys make EdDSA or
 * ES256; Windows Hello on some machines makes RS256. Nothing else is
 * offered, so nothing else is accepted.
 *
 * @since 1.0.0
 */
enum Algorithm: int {

	/** Ed25519. */
	case EdDSA = -8;

	/** ECDSA on P-256 with SHA-256. */
	case ES256 = -7;

	/** RSASSA-PKCS1-v1_5 with SHA-256. */
	case RS256 = -257;

	/**
	 * What a site offers, as WebAuthn's pubKeyCredParams.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, array{type: string, alg: int}>
	 */
	public static function parameters(): array {
		return array_map(
			static fn( self $algorithm ): array => array(
				'type' => 'public-key',
				'alg'  => $algorithm->value,
			),
			self::cases()
		);
	}
}
