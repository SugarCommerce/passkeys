<?php
/**
 * Accounts that sign in with passkeys only.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Traits\Passkeys;

use SugarCommerce\Passkeys\RecoveryCodes;
use WP_Error;
use WP_User;

/**
 * When a password stops working, and the way back in when every passkey is
 * gone.
 *
 * The site says whether passwords may be turned off (`passwords` setting):
 * `allowed` -- never, the default; `personal` -- each account may choose;
 * `roles` -- required for the roles named, and a choice for everybody else.
 *
 * Passwords stop working for an account only while it has a passkey: one
 * with none -- never set up, or every one removed by an administrator after
 * a loss -- signs in with its password, so nobody is locked out by a rule.
 * To turn it on, an account needs a way back first: two passkeys, or one and
 * recovery codes. `allow_passwords` (a constant in wp-config.php, say)
 * switches all of it off, for an owner locked out of everything.
 *
 * What stops working is every way a password gets in: the login form and
 * anything that signs in the WordPress way (WooCommerce, EDD, XML-RPC), and
 * the reset email, which would otherwise set a new one. Application
 * passwords are left alone: they are for software, which cannot use a
 * passkey, and they never open the dashboard. A recovery code goes in the
 * password box, and is checked only for an account a password no longer
 * opens.
 *
 * @since 1.0.0
 */
trait PasskeysOnly {

	/**
	 * The account an application password has just opened, until the next
	 * password check takes it.
	 */
	private int $application_password = 0;

	/**
	 * Hook the guards.
	 *
	 * @return void
	 */
	private function guard_passwords(): void {
		// After core's own checks (20), so their answer is in hand.
		add_filter( 'authenticate', array( $this, 'authenticate_password' ), 30, 3 );
		add_filter( 'allow_password_reset', array( $this, 'allow_password_reset' ), 10, 2 );
		add_action( 'application_password_did_authenticate', array( $this, 'application_password_used' ) );
		add_action( 'lostpassword_post', array( $this, 'lost_password' ), 10, 2 );
		add_action( 'validate_password_reset', array( $this, 'refuse_reset_link' ), 10, 2 );
		add_action( $this->context . '_passkey_registered', array( $this, 'registered' ), 10, 2 );
	}

	/**
	 * A passkey added: where the account's role must use passkeys, this is
	 * the moment its password stops working.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed   $passkey The passkey.
	 * @param WP_User $user    The account.
	 *
	 * @return void
	 */
	public function registered( mixed $passkey, mixed $user ): void {
		if ( $user instanceof WP_User ) {
			// Their first passkey is made: an invite still in an inbox has done its job.
			delete_user_meta( $user->ID, $this->invite_key() );
		}

		if ( $user instanceof WP_User && ! $this->passwords_allowed( $user ) ) {
			$this->passwords_stopped( $user->ID );
		}
	}

	/**
	 * Note the account an application password opened, for the check that
	 * follows in the same `authenticate` run.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user The account.
	 *
	 * @return void
	 */
	public function application_password_used( mixed $user ): void {
		$this->application_password = $user instanceof WP_User ? $user->ID : 0;
	}

	/**
	 * Whether a password still opens an account.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user The account.
	 *
	 * @return bool
	 */
	public function passwords_allowed( WP_User $user ): bool {
		if ( $this->override() || ! ( $this->required( $user ) || $this->chosen( $user ) ) ) {
			return true;
		}

		return array() === $this->store->for_user( $user->ID );
	}

	/**
	 * Whether a password stops working for this account once it has a
	 * passkey: the site's rule, or its own choice. For a list of accounts,
	 * with the passkeys counted once for the page (Store::counts()).
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user The account.
	 *
	 * @return bool
	 */
	public function passkeys_only_once_added( WP_User $user ): bool {
		return ! $this->override() && ( $this->required( $user ) || $this->chosen( $user ) );
	}

	/**
	 * How many passkeys each account has (Store::counts()).
	 *
	 * @since 1.0.0
	 *
	 * @param int[] $user_ids The accounts.
	 *
	 * @return array<int, int>
	 */
	public function counts( array $user_ids ): array {
		return $this->store->counts( $user_ids );
	}

	/**
	 * Whether the account has chosen passkeys only, where it may.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user The account.
	 *
	 * @return bool
	 */
	public function chosen( WP_User $user ): bool {
		return $this->may_choose() && '1' === get_user_meta( $user->ID, $this->only_key(), true );
	}

	/**
	 * Whether accounts may choose passkeys only.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function may_choose(): bool {
		return 'allowed' !== $this->password_rule()['mode'];
	}

	/**
	 * Whether an account has a way back in should it lose a passkey: two,
	 * or one and recovery codes.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id The account.
	 *
	 * @return bool
	 */
	public function ready( int $user_id ): bool {
		$count = count( $this->store->for_user( $user_id ) );

		return $count >= 2 || ( 1 === $count && $this->recovery->remaining( $user_id ) > 0 );
	}

	/**
	 * Everything the profile shows about it.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user The account.
	 *
	 * @return array{may_choose: bool, chosen: bool, required: bool, ready: bool, passwords: bool, recovery_codes: int}
	 */
	public function account( WP_User $user ): array {
		return array(
			'may_choose'     => $this->may_choose(),
			'chosen'         => $this->chosen( $user ),
			'required'       => $this->required( $user ),
			'ready'          => $this->ready( $user->ID ),
			'passwords'      => $this->passwords_allowed( $user ),
			'recovery_codes' => $this->recovery->remaining( $user->ID ),
		);
	}

	/**
	 * Turn passkeys only on or off for an account.
	 *
	 * On: its owner, recently signed in, with a way back in. Off: its owner,
	 * or an administrator who may edit it, recently signed in.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user The account.
	 * @param bool    $on   On or off.
	 *
	 * @return array|WP_Error The account, as account() says.
	 */
	public function passkeys_only( WP_User $user, bool $on ): array|WP_Error {
		$me = get_current_user_id();

		if ( $on && $me !== $user->ID ) {
			return $this->error( 'not_owner', __( 'Only the account holder can turn off their password.', 'sugarcommerce' ), 403 );
		}

		if ( ! $on && $me !== $user->ID && ! current_user_can( 'edit_user', $user->ID ) ) {
			return $this->error( 'not_owner', __( 'You cannot change this account.', 'sugarcommerce' ), 403 );
		}

		$refused = $this->may_change( $user );

		if ( null !== $refused ) {
			return $refused;
		}

		if ( $on && ! $this->may_choose() ) {
			return $this->error( 'not_allowed', __( 'This site does not let passwords be turned off.', 'sugarcommerce' ), 403 );
		}

		if ( $on && ! $this->ready( $user->ID ) ) {
			return $this->error( 'not_ready', __( 'Add a second passkey, or make recovery codes, first: without one, losing this passkey would lock you out.', 'sugarcommerce' ), 409 );
		}

		if ( ! $on ) {
			$this->allow_password( $user );

			return $this->account( $user );
		}

		update_user_meta( $user->ID, $this->only_key(), '1' );
		$this->passwords_stopped( $user->ID );

		do_action( $this->context . '_passkeys_only_changed', $user, true );

		return $this->account( $user );
	}

	/**
	 * Let an account's password work again: its own choice of passkeys
	 * only, undone. Asks nobody -- for a caller that has already decided,
	 * the command line say; passkeys_only() is the checked way.
	 *
	 * Nothing happens for an account that never chose it. A role that
	 * requires passkeys still does, so the owner is told only when the
	 * password really works again.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user The account.
	 *
	 * @return void
	 */
	public function allow_password( WP_User $user ): void {
		if ( ! delete_user_meta( $user->ID, $this->only_key() ) || ! $this->passwords_allowed( $user ) ) {
			return;
		}

		do_action( $this->context . '_passkeys_only_changed', $user, false );
	}

	/**
	 * New recovery codes for the signed-in account, replacing its old ones.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user The account: only its owner may.
	 *
	 * @return string[]|WP_Error The codes, to show once.
	 */
	public function recovery_codes( WP_User $user ): array|WP_Error {
		if ( 0 === $user->ID || get_current_user_id() !== $user->ID ) {
			return $this->error( 'not_owner', __( 'Only the account holder can make their recovery codes.', 'sugarcommerce' ), 403 );
		}

		$refused = $this->may_change( $user );

		if ( null !== $refused ) {
			return $refused;
		}

		$codes = $this->recovery->generate( $user->ID );

		do_action( $this->context . '_recovery_codes_made', $user );

		return $codes;
	}

	/**
	 * Start an account over: its passkeys, recovery codes and choice gone,
	 * and its password working again. For an administrator helping somebody
	 * who lost everything (the plugin's CLI), not for a screen: nothing here
	 * asks who is doing it.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id The account.
	 *
	 * @return void
	 */
	public function reset_account( int $user_id ): void {
		foreach ( $this->store->for_user( $user_id ) as $passkey ) {
			$this->store->remove( $passkey->id );
			$this->end_sessions( $user_id, $passkey->id );
		}

		$this->recovery->clear( $user_id );
		delete_user_meta( $user_id, $this->only_key() );

		do_action( $this->context . '_account_reset', $user_id );
	}

	/**
	 * Refuse a password for an account that no longer signs in with one, and
	 * take a recovery code in its place.
	 *
	 * Refused the same whether the password was right or wrong, so this
	 * never says which. A refusal is a WP_Error, so core fires
	 * `wp_login_failed` and lockout plugins count it.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User|WP_Error|null $user     What the checks before decided.
	 * @param string|null           $username As typed: a login or an email.
	 * @param string|null           $password As typed.
	 *
	 * @return WP_User|WP_Error|null
	 */
	public function authenticate_password( mixed $user, mixed $username, #[\SensitiveParameter] mixed $password ): mixed {
		// No password: a cookie, a passkey, somebody else's way in.
		if ( ! is_string( $password ) || '' === $password ) {
			return $user;
		}

		// An application password: software, which cannot use a passkey.
		// Taken once, so a password tried later in the same request is checked.
		$application_password       = $this->application_password;
		$this->application_password = 0;

		if ( $user instanceof WP_User && $user->ID === $application_password ) {
			return $user;
		}

		$account = $user instanceof WP_User ? $user : self::account_named( is_string( $username ) ? $username : '' );

		if ( null === $account || $this->passwords_allowed( $account ) ) {
			return $user;
		}

		// Only something shaped like a code is counted: a password is refused below, at no cost.
		if ( '' !== RecoveryCodes::normalize( $password ) ) {
			$limit   = $this->settings['limit'] ?? null;
			$refused = is_callable( $limit ) ? $limit( 'recovery' ) : null;

			if ( $refused instanceof WP_Error ) {
				return $refused;
			}
		}

		if ( $this->recovery->use( $account->ID, $password ) ) {
			// The session it makes is a confirmed one: someone who lost every
			// passkey can still remove them, and make new codes.
			$confirm = static function ( mixed $session, mixed $user_id ) use ( $account, &$confirm ): mixed {
				if ( (int) $user_id !== $account->ID ) {
					return $session;
				}

				remove_filter( 'attach_session_information', $confirm );

				return (array) $session + array( 'confirmed' => time() );
			};

			add_filter( 'attach_session_information', $confirm, 10, 2 );

			// The code stood in for the passkey: no second step after it.
			add_filter(
				'two_factor_enabled_providers_for_user',
				static fn( mixed $providers, mixed $user_id ): mixed => (int) $user_id === $account->ID ? array() : $providers,
				10,
				2
			);

			do_action( $this->context . '_recovery_code_used', $account, $this->recovery->remaining( $account->ID ) );

			return $account;
		}

		return $this->error( 'required', __( 'This account signs in with a passkey. Choose "Sign in with a passkey", or type one of your recovery codes in the password box.', 'sugarcommerce' ), 403 );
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

		if ( is_array( $session ) ) {
			$sessions->destroy_others( $token );

			// A session kept for two weeks was a "Remember Me" one.
			$remember = (int) ( $session['expiration'] ?? 0 ) - (int) ( $session['login'] ?? 0 ) > 2 * DAY_IN_SECONDS;

			wp_set_auth_cookie( $user_id, $remember, is_ssl(), $token );
		} else {
			$sessions->destroy_all();
		}
	}

	/**
	 * The user-meta key for the choice.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function only_key(): string {
		return $this->context . '_passkeys_only';
	}

	/**
	 * The account a login form's first box names.
	 *
	 * @param string $username A login or an email.
	 *
	 * @return WP_User|null
	 */
	private static function account_named( string $username ): ?WP_User {
		$username = trim( $username );

		if ( '' === $username ) {
			return null;
		}

		$user = get_user_by( 'login', $username );

		if ( ! $user && is_email( $username ) ) {
			$user = get_user_by( 'email', $username );
		}

		return $user instanceof WP_User ? $user : null;
	}
}
