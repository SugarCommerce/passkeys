<?php
/**
 * What a ceremony must match.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Ceremony;

use InvalidArgumentException;
use SugarCommerce\Passkeys\RelyingParty;

/**
 * The site, the challenge this server issued for this ceremony, and
 * whether the user must have been verified.
 *
 * Verification is required unless a caller says otherwise: a passkey is
 * only a whole sign-in on its own when the device checked a PIN, a face or
 * a fingerprint. Turn it off only where the passkey is a second factor
 * after a password.
 *
 * @since 1.0.0
 */
final readonly class Expected {

	/**
	 * The fewest random bytes a challenge may have (WebAuthn section 13.4.3
	 * asks for at least 16).
	 *
	 * @since 1.0.0
	 */
	public const int MIN_CHALLENGE = 16;

	/**
	 * Make one.
	 *
	 * @since 1.0.0
	 *
	 * @param RelyingParty $site            The site.
	 * @param string       $challenge       The challenge issued, raw bytes.
	 * @param bool         $verify_user     Whether user verification is required.
	 * @param bool         $allow_frames    Whether a page of the site framed by another site may ask.
	 *
	 * @throws InvalidArgumentException When the challenge is too short to be one.
	 */
	public function __construct(
		public RelyingParty $site,
		public string $challenge,
		public bool $verify_user = true,
		public bool $allow_frames = false,
	) {
		if ( strlen( $challenge ) < self::MIN_CHALLENGE ) {
			throw new InvalidArgumentException( esc_html( 'A challenge needs at least ' . self::MIN_CHALLENGE . ' random bytes.' ) );
		}
	}
}
