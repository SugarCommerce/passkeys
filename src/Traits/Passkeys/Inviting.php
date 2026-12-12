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
 * That holds only where a password is all the account asks for. One that
 * also signs in with a second step is not invited (invitable()): a reset
 * link's new password still meets that step, and a passkey would not.
 *
 * A new invite replaces the last one; adding any passkey, a change of the
 * account's email address or password (as core ends a reset link then),
 * or forget_user() ends it.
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
	 * The account an invite is for, when it is still good. Each look is
	 * counted against the plugin's limit (`invite`), the page that opens
	 * the link included.
	 *
	 * @since 1.0.0
	 *
	 * @param string $login The account's login, from the link.
	 * @param string $key   The key, from the link.
	 *
	 * @return WP_User|WP_Error
	 */
	public function invited( string $login, #[\SensitiveParameter] string $key ): WP_User|WP_Error {
		$limited = $this->limited( 'invite' );

		if ( null !== $limited ) {
			return $limited;
		}

		$user = get_user_by( 'login', $login );
		$user = $user instanceof WP_User ? $user : null;

		// Checked even for nobody, so the answer takes as long either way.
		if ( ! $this->invite_matches( $user, $key ) || null === $user || ! $this->invitable( $user ) ) {
			return $this->invite_invalid();
		}

		return $user;
	}

	/**
	 * Whether an account may be sent, and may accept, an invite: not one
	 * that signs in with a second step. Whoever opens an invite makes the
	 * account's passkey, and a passkey is a whole sign-in from then on, so
	 * the link would carry its holder past a step the account's owner set
	 * up to stop exactly that. Such an account adds its passkey from its
	 * profile, signed in with both.
	 *
	 * The Two Factor plugin's accounts are known (Integrations\TwoFactor);
	 * another plugin's are named through the filter.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user The account.
	 *
	 * @return bool
	 */
	public function invitable( WP_User $user ): bool {
		/**
		 * Filter whether an account may be invited to make its first passkey
		 * from a link sent by email.
		 *
		 * @param bool    $invitable Yes, unless it signs in with a second step.
		 * @param WP_User $user      The account.
		 *
		 * @since 1.0.0
		 */
		return (bool) apply_filters( $this->context . '_passkey_invitable', true, $user );
	}

	/**
	 * The refusal for a link that is not, or is no longer, an invite.
	 *
	 * @return WP_Error
	 */
	private function invite_invalid(): WP_Error {
		return $this->error( 'invite_invalid', __( 'This invite link has expired or was already used. Ask for a new one.', 'sugarcommerce' ), 403 );
	}

	/**
	 * Whether the key is the account's invite, and it has not run out:
	 * stored as `{made}:{hash}`, good for `invite_days` (3 by default).
	 *
	 * Where there is nothing to check -- no account, no invite, one run
	 * out -- a hash is made all the same and thrown away: about the work of
	 * checking one, so how long the answer took does not say which logins
	 * exist or have an invite waiting.
	 *
	 * @param WP_User|null $user The account, or null for a login nobody has.
	 * @param string       $key  The key, from the link.
	 *
	 * @return bool
	 */
	private function invite_matches( ?WP_User $user, #[\SensitiveParameter] string $key ): bool {
		$stored = null !== $user ? (string) get_user_meta( $user->ID, $this->invite_key(), true ) : '';
		$days   = (int) ( $this->settings['invite_days'] ?? 3 );

		[ $made, $hash ] = array_pad( explode( ':', $stored, 2 ), 2, '' );

		if ( null === $user || '' === $hash || '' === $key || (int) $made < time() - $days * DAY_IN_SECONDS ) {
			wp_hash_password( $key );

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
		$user = $this->invited( $login, $key );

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
		$user = $this->invited( $login, $key );

		if ( ! $user instanceof WP_User ) {
			return $user;
		}

		// An account suspended since the invite was sent is not let in by it.
		$barred = $this->barred( $user );

		if ( null !== $barred ) {
			return $this->refused( $barred );
		}

		// Taken by whoever deletes it: a link opened twice at once makes one passkey.
		$invite = (string) get_user_meta( $user->ID, $this->invite_key(), true );

		if ( ! delete_user_meta( $user->ID, $this->invite_key(), $invite ) ) {
			return $this->refused( $this->invite_invalid() );
		}

		$passkey = $this->as_invited( $user, fn(): Passkey|WP_Error => $this->register( $user, $posted, $name ) );

		if ( ! $passkey instanceof Passkey ) {
			// Nothing was made: the link is still theirs to try again.
			update_user_meta( $user->ID, $this->invite_key(), $invite );

			return $passkey;
		}

		// Made with the face, fingerprint or PIN a passkey needs: a verified sign-in.
		$this->log_in( new SignIn( $user, $passkey, true ) );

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
		if ( '' === $user->user_email || ! $this->invitable( $user ) ) {
			return false;
		}

		$email = $this->invite_email( $user );

		return wp_mail( $user->user_email, $email['subject'], $email['message'] );
	}

	/**
	 * End an account's invite when its email address or password changes,
	 * as core ends a reset link then: a link sent to an address the account
	 * has since left must not open it.
	 *
	 * @since 1.0.0
	 *
	 * @param int          $user_id The account.
	 * @param WP_User|null $before  The account as it was.
	 *
	 * @return void
	 */
	public function account_updated( mixed $user_id, mixed $before = null ): void {
		$now = get_userdata( (int) $user_id );

		if ( $before instanceof WP_User && $now instanceof WP_User && ( $before->user_email !== $now->user_email || $before->user_pass !== $now->user_pass ) ) {
			delete_user_meta( $now->ID, $this->invite_key() );
		}
	}

	/**
	 * End an account's invite when its password is set (account_updated()).
	 *
	 * @since 1.0.0
	 *
	 * @param string $password The new password.
	 * @param int    $user_id  The account.
	 *
	 * @return void
	 */
	public function password_set( #[\SensitiveParameter] mixed $password, mixed $user_id = 0 ): void {
		delete_user_meta( (int) $user_id, $this->invite_key() );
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

		if ( ! $user instanceof WP_User || ! ( 'all' === $when || ( 'required' === $when && $this->required( $user ) ) ) || ! $this->invitable( $user ) ) {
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
