<?php
/**
 * Confirming it is the account's owner before an account a password no
 * longer opens is changed.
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
use WP_User;

/**
 * A recent sign-in is enough to change passkeys while a password still
 * opens the account: whoever has the session could have used the password
 * anyway. Once it does not, a stolen session must not be enough to add a
 * passkey of its own, remove the owner's, make recovery codes or turn the
 * password back on -- so those ask that the session be confirmed within
 * the same few minutes (`recent`): by signing in with a passkey or a
 * recovery code, or by answering a passkey prompt (confirm()).
 *
 * Recovery codes ask for it always (PasskeysOnly::recovery_codes()): a
 * code works once the password does not, so it must not be something a
 * password alone could have made beforehand.
 *
 * An administrator changing somebody else's account cannot answer for
 * their passkeys, and is asked only for a recent sign-in, as before.
 *
 * @since 1.0.0
 */
trait Confirming {

	/**
	 * What the browser needs to confirm: the signed-in account's own
	 * passkeys, with user verification.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function confirm_options(): array|WP_Error {
		$user = wp_get_current_user();

		if ( 0 === $user->ID ) {
			return $this->error( 'not_owner', __( 'Sign in first.', 'sugarcommerce' ), 401 );
		}

		return $this->request_options( $user, true );
	}

	/**
	 * Confirm the signed-in account's session with one of its passkeys.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed>|string $posted The credential, as the browser's toJSON() gave it.
	 *
	 * @return true|WP_Error
	 */
	public function confirm( array|string $posted ): true|WP_Error {
		$user = wp_get_current_user();

		if ( 0 === $user->ID ) {
			return $this->error( 'not_owner', __( 'Sign in first.', 'sugarcommerce' ), 401 );
		}

		$sign_in = $this->authenticate( $posted, $user, true );

		if ( ! $sign_in instanceof SignIn ) {
			return $sign_in;
		}

		$this->mark_confirmed();

		return true;
	}

	/**
	 * Whether the current session was confirmed within `recent` seconds.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function confirmed(): bool {
		$window  = (int) ( $this->settings['recent'] ?? 600 );
		$session = WP_Session_Tokens::get_instance( get_current_user_id() )->get( wp_get_session_token() );

		return $window <= 0 || (int) ( $session['confirmed'] ?? 0 ) >= time() - $window;
	}

	/**
	 * May the signed-in person change this account's passkeys, recovery
	 * codes or password rule now?
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $account The account being changed.
	 *
	 * @return WP_Error|null A refusal, or null.
	 */
	public function may_change( WP_User $account ): ?WP_Error {
		$refused = $this->recently_signed_in();

		if ( null !== $refused ) {
			return $refused;
		}

		if ( get_current_user_id() === $account->ID && ! $this->passwords_allowed( $account ) ) {
			return $this->unconfirmed();
		}

		return null;
	}

	/**
	 * The refusal for a session not confirmed with a passkey, or null.
	 *
	 * @return WP_Error|null
	 */
	private function unconfirmed(): ?WP_Error {
		return $this->confirmed() ? null : $this->error( 'confirm', __( 'Confirm it is you with one of your passkeys first.', 'sugarcommerce' ), 401 );
	}

	/**
	 * Mark the current session confirmed, now.
	 *
	 * @return void
	 */
	private function mark_confirmed(): void {
		$sessions = WP_Session_Tokens::get_instance( get_current_user_id() );
		$token    = wp_get_session_token();
		$session  = $sessions->get( $token );

		if ( is_array( $session ) ) {
			$session['confirmed'] = time();
			$sessions->update( $token, $session );
		}
	}
}
