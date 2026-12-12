<?php
/**
 * What happens to a password when it stops working.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Traits\Passkeys;

use WP_User;

/**
 * PasskeysOnly decides whether a password still opens an account. This is
 * what is done to one that no longer does: it is replaced with a random
 * one, the sessions made before end, and that it was done is remembered,
 * so it is done once -- then, or at the account's next sign-in where the
 * moment itself went unseen (a rule turned on for a role, a role given).
 *
 * @since 1.0.0
 */
trait StoppingPasswords {

	/**
	 * Stop a password that should have stopped already, once.
	 *
	 * The moment a password stops working is usually seen as it happens:
	 * the first passkey added, the choice made on the profile. A rule turned
	 * on for a role, or a role given to an account, is not: the password is
	 * refused from then on, but the old one is still the account's, and so
	 * are the sessions made with it. So it is settled the next time the
	 * account signs in with a passkey or a recovery code -- by its owner,
	 * never by somebody typing its name.
	 *
	 * What is remembered is which password was stopped, so one set again
	 * later (a reset, after passwords came back) is stopped again in turn.
	 *
	 * @param WP_User $user The account, known to have a passkey or to have just used a recovery code.
	 *
	 * @return void
	 */
	private function settle_password( WP_User $user ): void {
		if ( ! $this->passkeys_only_once_added( $user ) ) {
			return;
		}

		$fresh = get_userdata( $user->ID );

		if ( ! $fresh instanceof WP_User || hash_equals( self::stopped( $fresh ), (string) get_user_meta( $user->ID, $this->stopped_key(), true ) ) ) {
			return;
		}

		$this->passwords_stopped( $user->ID );
	}

	/**
	 * What is kept of a stopped password: a digest of its hash, which says
	 * whether the account still has that one and nothing about it.
	 *
	 * @param WP_User $user The account, read afresh.
	 *
	 * @return string
	 */
	private static function stopped( WP_User $user ): string {
		return hash( 'sha256', (string) $user->user_pass );
	}

	/**
	 * The user-meta key for the password that was stopped.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function stopped_key(): string {
		return $this->context . '_password_stopped';
	}

	/**
	 * Close what a password already opened, and the password itself.
	 *
	 * The password becomes a long random one nobody knows, so one that was
	 * phished or reused elsewhere is worth nothing even if passwords are
	 * turned back on: then it is set afresh through a reset link. Any reset
	 * link still in an inbox dies with it, and every other signed-in session
	 * ends (one made with a stolen password would otherwise outlive the
	 * change). The session doing it stays: its cookie, which a new password
	 * invalidates, is given again for the same session.
	 *
	 * @param int $user_id The account.
	 *
	 * @return void
	 */
	private function passwords_stopped( int $user_id ): void {
		$mine     = get_current_user_id() === $user_id;
		$token    = $mine ? wp_get_session_token() : '';
		$sessions = \WP_Session_Tokens::get_instance( $user_id );
		$session  = '' !== $token ? $sessions->get( $token ) : null;

		/**
		 * Filter whether the password is replaced with a random one when it
		 * stops working.
		 *
		 * @param bool $scramble Yes, by default.
		 * @param int  $user_id  The account.
		 *
		 * @since 1.0.0
		 */
		if ( apply_filters( $this->context . '_scramble_password', true, $user_id ) ) {
			// Clears the reset key too, and fires core's own wp_set_password action.
			wp_set_password( wp_generate_password( 64, true, true ), $user_id );
		} else {
			global $wpdb;

			$wpdb->update( $wpdb->users, array( 'user_activation_key' => '' ), array( 'ID' => $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- core keeps the reset key here and has no function to clear it.
			clean_user_cache( $user_id );
		}

		$fresh = get_userdata( $user_id );

		if ( $fresh instanceof WP_User ) {
			update_user_meta( $user_id, $this->stopped_key(), self::stopped( $fresh ) );
		}

		if ( is_array( $session ) ) {
			$sessions->destroy_others( $token );

			// A session kept for two weeks was a "Remember Me" one.
			$remember = (int) ( $session['expiration'] ?? 0 ) - (int) ( $session['login'] ?? 0 ) > 2 * DAY_IN_SECONDS;

			wp_set_auth_cookie( $user_id, $remember, is_ssl(), $token );
		} else {
			$sessions->destroy_all();
		}
	}
}
