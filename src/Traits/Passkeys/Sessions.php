<?php
/**
 * Sessions a passkey makes and ends.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Traits\Passkeys;

use SugarCommerce\Passkeys\Models\SignIn;
use WP_Error;
use WP_Session_Tokens;

/**
 * Signing in the way core does, marking the session with the passkey that
 * made it, and asking how fresh the current session is.
 *
 * @since 1.0.0
 */
trait Sessions {

	/**
	 * Make the session: the auth cookie, the current user, and `wp_login`
	 * -- so everything that listens for a sign-in hears this one.
	 *
	 * The session is marked with the passkey's row (`passkey` in its
	 * information), so removing the passkey can end it.
	 *
	 * A verified passkey is two factors already, the device and the PIN or
	 * face that unlocked it, so the Two Factor plugin is told this account
	 * has no second step to ask for while `wp_login` runs. Without that it
	 * would end the session it just heard about and ask for a code.
	 *
	 * @since 1.0.0
	 *
	 * @param SignIn $sign_in  From authenticate().
	 * @param bool   $remember Keep the person signed in for two weeks rather than two days.
	 *
	 * @return void
	 */
	public function log_in( SignIn $sign_in, bool $remember = false ): void {
		$user = $sign_in->user;
		$mark = static fn( array $session ): array => $session + array_filter(
			array(
				'passkey'   => $sign_in->passkey->id,
				'confirmed' => $sign_in->verified ? time() : 0,
			)
		);
		$skip = static fn(): array => array();

		// Before the session is made: a new password ends every earlier one.
		$this->settle_password( $user );

		add_filter( 'attach_session_information', $mark );
		wp_set_auth_cookie( $user->ID, $remember, is_ssl() );
		remove_filter( 'attach_session_information', $mark );

		wp_set_current_user( $user->ID );

		if ( $sign_in->verified ) {
			add_filter( 'two_factor_enabled_providers_for_user', $skip );
		}

		// Said before wp_login, so whatever records the sign-in there knows how it was made.
		do_action( $this->context . '_passkey_signing_in', $sign_in->passkey, $user );
		do_action( 'wp_login', $user->user_login, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's own hook, as every sign-in fires it.

		remove_filter( 'two_factor_enabled_providers_for_user', $skip );

		do_action( $this->context . '_passkey_signed_in', $sign_in->passkey, $user );
	}

	/**
	 * Mark the next session made for an account as this passkey's: for a
	 * second step, where the session is made by whoever asked for it (Two
	 * Factor), a moment after the passkey answered. Removing the passkey
	 * then ends it, as it ends one a whole sign-in made.
	 *
	 * @since 1.0.0
	 *
	 * @param SignIn $sign_in From authenticate().
	 *
	 * @return void
	 */
	public function mark_next_session( SignIn $sign_in ): void {
		$mark = static function ( mixed $session, mixed $user_id ) use ( $sign_in, &$mark ): mixed {
			if ( (int) $user_id !== $sign_in->user->ID ) {
				return $session;
			}

			remove_filter( 'attach_session_information', $mark );

			return (array) $session + array_filter(
				array(
					'passkey'   => $sign_in->passkey->id,
					'confirmed' => $sign_in->verified ? time() : 0,
				)
			);
		};

		add_filter( 'attach_session_information', $mark, 10, 2 );
	}

	/**
	 * Whether the person signed in recently enough to add or remove a
	 * passkey, as the `recent` setting asks.
	 *
	 * Asked of whoever is signed in: an administrator looking after
	 * someone else's account is asked about their own session.
	 *
	 * @since 1.0.0
	 *
	 * @return WP_Error|null A refusal, or null.
	 */
	public function recently_signed_in(): ?WP_Error {
		$window = (int) ( $this->settings['recent'] ?? 600 );

		if ( $window <= 0 ) {
			return null;
		}

		$me      = get_current_user_id();
		$session = WP_Session_Tokens::get_instance( $me )->get( wp_get_session_token() );
		$login   = (int) ( $session['login'] ?? 0 );

		if ( 0 === $me || $login < time() - $window ) {
			return $this->error(
				'reauth',
				__( 'Passkeys can only be changed within a few minutes of signing in. Sign in once more to confirm it is you.', 'sugarcommerce' ),
				401
			);
		}

		return null;
	}

	/**
	 * End an account's sessions that a passkey made, other than the
	 * current one.
	 *
	 * Reads core's session store directly, as there is no other way to
	 * find a session by what it holds. A site that swapped in another
	 * store (`session_token_manager`) keeps its sessions until they expire.
	 *
	 * @param int $user_id The account.
	 * @param int $id      The passkey's row.
	 *
	 * @return int How many.
	 */
	private function end_sessions( int $user_id, int $id ): int {
		if ( 'WP_User_Meta_Session_Tokens' !== apply_filters( 'session_token_manager', 'WP_User_Meta_Session_Tokens' ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's own hook, asked the same way core asks it.
			return 0;
		}

		$sessions = get_user_meta( $user_id, 'session_tokens', true );
		$current  = get_current_user_id() === $user_id ? hash( 'sha256', wp_get_session_token() ) : '';
		$ended    = 0;

		if ( ! is_array( $sessions ) ) {
			return 0;
		}

		foreach ( $sessions as $verifier => $session ) {
			if ( $verifier !== $current && $id === ( $session['passkey'] ?? null ) ) {
				unset( $sessions[ $verifier ] );
				++$ended;
			}
		}

		if ( $ended > 0 ) {
			update_user_meta( $user_id, 'session_tokens', $sessions );
		}

		return $ended;
	}
}
