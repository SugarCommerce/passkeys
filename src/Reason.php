<?php
/**
 * Why a passkey was refused.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys;

/**
 * One case per check in the WebAuthn verification procedures, so a log
 * says which step failed and a test can assert the right one did.
 *
 * The value is stable and safe to store; message() is for a person.
 *
 * @since 1.0.0
 */
enum Reason: string {

	/** The response is not shaped like a WebAuthn credential. */
	case Malformed = 'malformed';

	/** clientDataJSON's type is not the one this ceremony expects. */
	case WrongType = 'wrong_type';

	/** The challenge signed is not the one this server issued. */
	case WrongChallenge = 'wrong_challenge';

	/** The page that asked is not one of this site's origins. */
	case WrongOrigin = 'wrong_origin';

	/** Asked from inside another site's frame. */
	case CrossOrigin = 'cross_origin';

	/** The authenticator scoped the passkey to another site. */
	case WrongSite = 'wrong_site';

	/** The user was not present: no touch, no prompt. */
	case NotPresent = 'not_present';

	/** The user was not verified: no PIN, face or fingerprint. */
	case NotVerified = 'not_verified';

	/** The backup flags contradict each other or the stored passkey. */
	case BackupFlags = 'backup_flags';

	/** A key type this server does not accept. */
	case UnsupportedAlgorithm = 'unsupported_algorithm';

	/** The public key is not a valid key of its type. */
	case BadKey = 'bad_key';

	/** The signature does not verify. */
	case BadSignature = 'bad_signature';

	/** The credential is not the one asked for, or not the one stored. */
	case WrongCredential = 'wrong_credential';

	/** The passkey belongs to a different account. */
	case WrongUser = 'wrong_user';

	/** The counter went backwards: a sign the key was copied. */
	case Cloned = 'cloned';

	/**
	 * Something to tell the person, or a log.
	 *
	 * Deliberately vague for anything an attacker could learn from: a
	 * wrong signature and a wrong user read the same.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function message(): string {
		return match ( $this ) {
			self::NotVerified          => __( 'Your device did not confirm it was you. Try again and use your PIN, face or fingerprint when asked.', 'sugarcommerce' ),
			self::UnsupportedAlgorithm => __( 'This device uses a kind of passkey this site does not support.', 'sugarcommerce' ),
			self::Cloned               => __( 'This passkey looks like a copy of another and was refused. Sign in another way and remove it.', 'sugarcommerce' ),
			self::WrongCredential      => __( 'This site does not recognise that passkey. It may have been removed: sign in another way, then add it again from your profile.', 'sugarcommerce' ),
			self::WrongOrigin,
			self::CrossOrigin,
			self::WrongSite            => __( 'This passkey is for a different website.', 'sugarcommerce' ),
			default                    => __( 'That passkey could not be verified. Please try again.', 'sugarcommerce' ),
		};
	}
}
