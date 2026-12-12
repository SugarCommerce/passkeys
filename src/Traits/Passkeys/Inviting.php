<?php
/**
 * Passkey invites: a one-time link that lets someone make their first
 * passkey without ever having a password.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Traits\Passkeys;

use SugarCommerce\Passkeys\Models\Passkey;
use SugarCommerce\Passkeys\Models\SignIn;
use WP_Error;
use WP_User;

/**
 * An invite works like core's password reset link, but makes a passkey:
 * a random key, kept only as a hash with when it was made, good once and
 * for `invite_days` days (3 by default). Opening it on a device that can
 * make passkeys and answering the prompt adds the passkey and signs the
 * person in -- as a reset link already lets whoever holds it into the
 * account, an invite gives nothing more.
 *
 * A new invite replaces the last one, and adding any passkey or
 * forget_user() ends it.
 *
 * @since 1.0.0
 */
trait Inviting {

	/**
	 * The account an invite is being accepted for, this request: lets
	 * may_add() pass someone who is not signed in.
	 *
	 * @var int
	 */
	private int $inviting = 0;

	/**
	 * Make a new invite for an account, ending any earlier one.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user The account.
	 *
	 * @return string The link to send them.
	 */
	public function invite_url( WP_User $user ): string {
		$key = wp_generate_password( 32, false );

		update_user_meta( $user->ID, $this->invite_key(), time() . ':' . wp_hash_password( $key ) );

		return add_query_arg(
			array(
				'action' => $this->context . '_invite',
				'login'  => rawurlencode( $user->user_login ),
				// Not `key`: wp-login.php takes any link with one for a password reset.
				'token'  => $key,
			),
			wp_login_url()
		);
	}

	/**
	 * The account an invite is for, when it is still good.
	 *
	 * @since 1.0.0
	 *
	 * @param string $login The account's login, from the link.
	 * @param string $key   The key, from the link.
	 *
	 * @return WP_User|WP_Error
	 */
	public function invited( string $login, #[\SensitiveParameter] string $key ): WP_User|WP_Error {
		$user = get_user_by( 'login', $login );

		if ( ! $user instanceof WP_User || ! $this->invite_matches( $user, $key ) ) {
			return $this->error( 'invite_invalid', __( 'This invite link has expired or was already used. Ask for a new one.', 'sugarcommerce' ), 403 );
		}

		return $user;
	}

	/**
	 * Whether the key is the account's invite, and it has not run out:
	 * stored as `{made}:{hash}`, good for `invite_days` (3 by default).
	 *
	 * @param WP_User $user The account.
	 * @param string  $key  The key, from the link.
	 *
	 * @return bool
	 */
	private function invite_matches( WP_User $user, #[\SensitiveParameter] string $key ): bool {
		$stored = (string) get_user_meta( $user->ID, $this->invite_key(), true );
		$days   = (int) ( $this->settings['invite_days'] ?? 3 );

		[ $made, $hash ] = array_pad( explode( ':', $stored, 2 ), 2, '' );

		if ( '' === $hash || '' === $key || (int) $made < time() - $days * DAY_IN_SECONDS ) {
			return false;
		}

		return wp_check_password( $key, $hash, $user->ID );
	}

	/**
	 * What the browser needs to make the invited account's passkey.
	 *
	 * @since 1.0.0
	 *
	 * @param string $login From the link.
	 * @param string $key   From the link.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function invite_options( string $login, #[\SensitiveParameter] string $key ): array|WP_Error {
		$user = $this->checked_invite( $login, $key );

		if ( ! $user instanceof WP_User ) {
			return $user;
		}

		return $this->as_invited( $user, fn(): array|WP_Error => $this->creation_options( $user ) );
	}

	/**
	 * Keep the invited account's new passkey, end the invite and sign them in.
	 *
	 * @since 1.0.0
	 *
	 * @param string                      $login  From the link.
	 * @param string                      $key    From the link.
	 * @param array<string, mixed>|string $posted The credential, as the browser's toJSON() gave it.
	 * @param string                      $name   What they call it.
	 *
	 * @return Passkey|WP_Error
	 */
	public function accept_invite( string $login, #[\SensitiveParameter] string $key, array|string $posted, string $name = '' ): Passkey|WP_Error {
		$user = $this->checked_invite( $login, $key );

		if ( ! $user instanceof WP_User ) {
			return $user;
		}

		$passkey = $this->as_invited( $user, fn(): Passkey|WP_Error => $this->register( $user, $posted, $name ) );

		if ( $passkey instanceof Passkey ) {
			delete_user_meta( $user->ID, $this->invite_key() );

			// Made with the face, fingerprint or PIN a passkey needs: a verified sign-in.
			$this->log_in( new SignIn( $user, $passkey, true ) );
		}

		return $passkey;
	}

	/**
	 * Email an account a new invite.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user The account.
	 *
	 * @return bool Whether it was sent.
	 */
	public function send_invite( WP_User $user ): bool {
		$email = $this->invite_email( $user );

		return '' !== $user->user_email && wp_mail( $user->user_email, $email['subject'], $email['message'] );
	}

	/**
	 * The new-user email core sends, as an invite instead where the
	 * account's role signs in with passkeys only (`invite_new_users`:
	 * `required` by default, `all`, or `none`): its link to set a password
	 * would make a password the role is not to have.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $email What core would send.
	 * @param WP_User              $user  The new account.
	 *
	 * @return array<string, mixed>
	 */
	public function new_user_email( mixed $email, mixed $user ): array {
		$email = (array) $email;
		$when  = (string) ( $this->settings['invite_new_users'] ?? 'required' );

		if ( ! $user instanceof WP_User || ! ( 'all' === $when || ( 'required' === $when && $this->required( $user ) ) ) ) {
			return $email;
		}

		return array_merge( $email, $this->invite_email( $user ) );
	}

	/**
	 * An invite email's subject and message, with a new link.
	 *
	 * @param WP_User $user The account.
	 *
	 * @return array{subject: string, message: string}
	 */
	private function invite_email( WP_User $user ): array {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$days = (int) ( $this->settings['invite_days'] ?? 3 );

		return array(
			/* translators: %s: the site's name. */
			'subject' => sprintf( __( '[%s] Create your passkey', 'sugarcommerce' ), $site ),
			'message' => implode(
				"\n\n",
				array(
					/* translators: 1: the account's login, 2: the site's name. */
					sprintf( __( 'Your account %1$s on %2$s signs in with a passkey: your face, fingerprint or screen lock, or your password manager. There is no password to remember.', 'sugarcommerce' ), $user->user_login, $site ),
					/* translators: %d: days the link works for. */
					sprintf( _n( 'Open this link on your phone or computer to create it. It works once, for %d day:', 'Open this link on your phone or computer to create it. It works once, for %d days:', $days, 'sugarcommerce' ), $days ),
					$this->invite_url( $user ),
				)
			),
		);
	}

	/**
	 * The user-meta key an invite is kept under.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function invite_key(): string {
		return $this->context . '_invite';
	}

	/**
	 * An invite checked, and the attempt counted.
	 *
	 * @param string $login From the link.
	 * @param string $key   From the link.
	 *
	 * @return WP_User|WP_Error
	 */
	private function checked_invite( string $login, #[\SensitiveParameter] string $key ): WP_User|WP_Error {
		$limited = $this->limited( 'invite' );

		return null !== $limited ? $limited : $this->invited( $login, $key );
	}

	/**
	 * Run a step of making a passkey as the invited account.
	 *
	 * @template T
	 *
	 * @param WP_User         $user The account.
	 * @param callable(): T   $step The step.
	 *
	 * @return T
	 */
	private function as_invited( WP_User $user, callable $step ): mixed {
		$this->inviting = $user->ID;

		try {
			return $step();
		} finally {
			$this->inviting = 0;
		}
	}
}
