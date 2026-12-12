<?php
/**
 * The checks both ceremonies make.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Ceremony;

use SugarCommerce\Passkeys\Failure;
use SugarCommerce\Passkeys\Protocol\AuthenticatorData;
use SugarCommerce\Passkeys\Protocol\ClientData;
use SugarCommerce\Passkeys\Reason;

/**
 * The steps registration (WebAuthn section 7.1) and authentication
 * (section 7.2) share, in the order the specification gives them.
 *
 * @since 1.0.0
 */
final class Checks {

	/**
	 * Client data: the ceremony type, the challenge this server issued,
	 * one of the site's origins, and not framed by another site.
	 *
	 * @since 1.0.0
	 *
	 * @param ClientData $client   The client data.
	 * @param string     $type     `webauthn.create` or `webauthn.get`.
	 * @param Expected   $expected What it must match.
	 *
	 * @return void
	 *
	 * @throws Failure At the first that does not hold.
	 */
	public static function client( ClientData $client, string $type, Expected $expected ): void {
		Failure::unless( $type === $client->type, Reason::WrongType, $client->type );
		Failure::unless( hash_equals( $expected->challenge, $client->challenge ), Reason::WrongChallenge );
		Failure::unless( $expected->site->allows( $client->origin ), Reason::WrongOrigin, $client->origin );

		if ( $client->cross_origin || null !== $client->top_origin ) {
			Failure::unless( $expected->allow_frames, Reason::CrossOrigin, (string) $client->top_origin );
		}
	}

	/**
	 * Authenticator data: scoped to this site, the user present, verified
	 * when that is required, and backup flags that make sense together.
	 *
	 * @since 1.0.0
	 *
	 * @param AuthenticatorData $data     The authenticator data.
	 * @param Expected          $expected What it must match.
	 *
	 * @return void
	 *
	 * @throws Failure At the first that does not hold.
	 */
	public static function authenticator( AuthenticatorData $data, Expected $expected ): void {
		Failure::unless( hash_equals( $expected->site->id_hash(), $data->rp_id_hash ), Reason::WrongSite );
		Failure::unless( $data->has( AuthenticatorData::USER_PRESENT ), Reason::NotPresent );

		if ( $expected->verify_user ) {
			Failure::unless( $data->has( AuthenticatorData::USER_VERIFIED ), Reason::NotVerified );
		}

		// Backed up without being able to be is a contradiction.
		if ( ! $data->has( AuthenticatorData::BACKUP_ELIGIBLE ) ) {
			Failure::unless( ! $data->has( AuthenticatorData::BACKED_UP ), Reason::BackupFlags, 'BS without BE' );
		}
	}
}
