<?php
/**
 * Telling an account's owner when its way in changes.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Traits\Passkeys;

use SugarCommerce\Passkeys\Models\Passkey;
use WP_User;

/**
 * One short email to the owner for each change to how their account is
 * opened: a passkey added or removed, the password turned off or on,
 * recovery codes made or one used, the account started over. Somebody
 * with a stolen session can make these changes; the owner hearing of them
 * at once is what lets them undo it.
 *
 * Off with the `notify` setting false, or a callable answering false --
 * asked as each email is about to go, so a filter or constant can decide. Each email can be changed,
 * or stopped by answering an empty array, through `{context}_security_email`.
 *
 * The site's admin email can be told too, in the same shape, when a passkey
 * is added or removed on any account: `notify_admin` true, or a callable
 * answering it (off by default); `{context}_admin_security_email` changes
 * or stops each.
 *
 * @since 1.0.0
 */
trait Notifying {

	/**
	 * Listen for the changes.
	 *
	 * @return void
	 */
	private function notify_owners(): void {
		$c = $this->context;

		add_action( "{$c}_passkey_registered", fn( $passkey, $user ) => $this->tell( $user, 'added', $passkey ), 20, 2 );
		add_action( "{$c}_passkey_removed", fn( $passkey ) => $this->tell( get_userdata( $passkey->owner_id ), 'removed', $passkey ), 20 );
		add_action( "{$c}_passkey_registered", fn( $passkey, $user ) => $this->tell_admin( $user, 'added', $passkey ), 20, 2 );
		add_action( "{$c}_passkey_removed", fn( $passkey ) => $this->tell_admin( get_userdata( $passkey->owner_id ), 'removed', $passkey ), 20 );
		add_action( "{$c}_passkeys_only_changed", fn( $user, $on ) => $this->tell( $user, $on ? 'passwords_off' : 'passwords_on' ), 20, 2 );
		add_action( "{$c}_recovery_codes_made", fn( $user ) => $this->tell( $user, 'codes_made' ), 20 );
		add_action( "{$c}_recovery_code_used", fn( $user, $left ) => $this->tell( $user, 'code_used', null, (int) $left ), 20, 2 );
		add_action( "{$c}_account_reset", fn( $user_id ) => $this->tell( get_userdata( (int) $user_id ), 'reset' ), 20 );
	}

	/**
	 * Email the owner about one change.
	 *
	 * @param mixed        $user    The account.
	 * @param string       $change  What changed.
	 * @param Passkey|null $passkey The passkey, where one did.
	 * @param int          $left    Recovery codes left, after one was used.
	 *
	 * @return void
	 */
	private function tell( mixed $user, string $change, ?Passkey $passkey = null, int $left = 0 ): void {
		if ( ! $user instanceof WP_User || '' === $user->user_email || ! $this->setting_on( 'notify', true, $user, $change ) ) {
			return;
		}

		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$name = null !== $passkey ? $passkey->name : '';

		$what = match ( $change ) {
			/* translators: %s: the passkey's name. */
			'added'         => array( __( 'A passkey was added to your account', 'sugarcommerce' ), sprintf( __( 'A passkey called "%s" was added to your account.', 'sugarcommerce' ), $name ) ),
			/* translators: %s: the passkey's name. */
			'removed'       => array( __( 'A passkey was removed from your account', 'sugarcommerce' ), sprintf( __( 'The passkey called "%s" was removed from your account. It can no longer sign in.', 'sugarcommerce' ), $name ) ),
			'passwords_off' => array( __( 'Your password was turned off', 'sugarcommerce' ), __( 'Your account now signs in with passkeys only. Your password no longer works anywhere.', 'sugarcommerce' ) ),
			'passwords_on'  => array( __( 'Your password was turned back on', 'sugarcommerce' ), __( 'Your account can be signed in to with a password again. To set one, use "Lost your password?" on the login page.', 'sugarcommerce' ) ),
			'codes_made'    => array( __( 'New recovery codes were made', 'sugarcommerce' ), __( 'New recovery codes were made for your account. Any you had before no longer work.', 'sugarcommerce' ) ),
			/* translators: %d: how many recovery codes are left. */
			'code_used'     => array( __( 'A recovery code was used', 'sugarcommerce' ), sprintf( _n( 'Someone signed in to your account with a recovery code. %d code is left.', 'Someone signed in to your account with a recovery code. %d codes are left.', $left, 'sugarcommerce' ), $left ) ),
			'reset'         => array( __( 'Your passkeys were removed', 'sugarcommerce' ), __( 'An administrator removed every passkey and recovery code from your account. You can sign in with a password again; to set one, use "Lost your password?" on the login page.', 'sugarcommerce' ) ),
			default         => null,
		};

		if ( null === $what ) {
			return;
		}

		$message = implode(
			"\n\n",
			array(
				$what[1],
				/* translators: %s: the date and time. */
				sprintf( __( 'When: %s', 'sugarcommerce' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ),
				__( 'If this was you, there is nothing to do. If it was not, sign in now, check the passkeys on your profile, and tell a site administrator.', 'sugarcommerce' ),
				admin_url( 'profile.php#passkeys' ),
			)
		);

		/**
		 * Filter an email to an account's owner about a change to how it is
		 * opened, or answer an empty array not to send it.
		 *
		 * @param array{to: string, subject: string, message: string, headers: string|string[]} $email  The email.
		 * @param string                                                                      $change added, removed, passwords_off, passwords_on, codes_made, code_used or reset.
		 * @param WP_User                                                                     $user   The account.
		 *
		 * @since 1.0.0
		 */
		$email = (array) apply_filters(
			$this->context . '_security_email',
			array(
				'to'      => $user->user_email,
				/* translators: 1: the site's name, 2: what changed. */
				'subject' => sprintf( __( '[%1$s] %2$s', 'sugarcommerce' ), $site, $what[0] ),
				'message' => $message,
				'headers' => '',
			),
			$change,
			$user
		);

		if ( array() !== $email ) {
			wp_mail( (string) $email['to'], (string) $email['subject'], (string) $email['message'], $email['headers'] ?? '' );
		}
	}

	/**
	 * Whether the site's admin is emailed about this change: the site asks
	 * for it, there is an address, and the account is not the admin's own
	 * (they hear as its owner already).
	 *
	 * @param WP_User $user   The account.
	 * @param string  $change `added` or `removed`.
	 * @param string  $admin  The admin's address.
	 *
	 * @return bool
	 */
	private function admin_hears( WP_User $user, string $change, string $admin ): bool {
		return '' !== $admin
			&& strtolower( $admin ) !== strtolower( $user->user_email )
			&& $this->setting_on( 'notify_admin', false, $user, $change );
	}

	/**
	 * Email the site's admin about a passkey added to or removed from any
	 * account, where the site asks for it.
	 *
	 * @param mixed        $user    The account.
	 * @param string       $change  `added` or `removed`.
	 * @param Passkey|null $passkey The passkey.
	 *
	 * @return void
	 */
	private function tell_admin( mixed $user, string $change, ?Passkey $passkey ): void {
		$admin = (string) get_option( 'admin_email' );

		if ( ! $user instanceof WP_User || null === $passkey || ! $this->admin_hears( $user, $change, $admin ) ) {
			return;
		}

		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$who  = sprintf( '%1$s (%2$s)', $user->display_name, $user->user_login );

		$what = 'added' === $change
			/* translators: 1: the person, 2: the passkey's name. */
			? array( __( 'A passkey was added', 'sugarcommerce' ), sprintf( __( '%1$s added a passkey called "%2$s" to their account.', 'sugarcommerce' ), $who, $passkey->name ) )
			/* translators: 1: the passkey's name, 2: the person. */
			: array( __( 'A passkey was removed', 'sugarcommerce' ), sprintf( __( 'The passkey called "%1$s" was removed from the account of %2$s. It can no longer sign in.', 'sugarcommerce' ), $passkey->name, $who ) );

		$message = implode(
			"\n\n",
			array(
				$what[1],
				/* translators: %s: the date and time. */
				sprintf( __( 'When: %s', 'sugarcommerce' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ),
				__( 'Their passkeys:', 'sugarcommerce' ) . ' ' . admin_url( 'user-edit.php?user_id=' . $user->ID . '#passkeys' ),
			)
		);

		/**
		 * Filter an email to the site's admin about a passkey added or
		 * removed, or answer an empty array not to send it.
		 *
		 * @param array{to: string, subject: string, message: string, headers: string|string[]} $email  The email.
		 * @param string                                                                      $change added or removed.
		 * @param WP_User                                                                     $user   The account.
		 *
		 * @since 1.0.0
		 */
		$email = (array) apply_filters(
			$this->context . '_admin_security_email',
			array(
				'to'      => $admin,
				/* translators: 1: the site's name, 2: what changed. */
				'subject' => sprintf( __( '[%1$s] %2$s', 'sugarcommerce' ), $site, $what[0] ),
				'message' => $message,
				'headers' => '',
			),
			$change,
			$user
		);

		if ( array() !== $email ) {
			wp_mail( (string) $email['to'], (string) $email['subject'], (string) $email['message'], $email['headers'] ?? '' );
		}
	}

	/**
	 * A yes-or-no setting: a bool, or a callable answering one, asked now
	 * with the account and the change (`added`, `removed`, `passwords_off`,
	 * `passwords_on`, `codes_made`, `code_used`, `reset`).
	 *
	 * @param string  $key     The setting.
	 * @param bool    $default When it is not set.
	 * @param WP_User $user    Whose account changed.
	 * @param string  $change  What changed.
	 *
	 * @return bool
	 */
	private function setting_on( string $key, bool $default, WP_User $user, string $change ): bool {
		$value = $this->settings[ $key ] ?? $default;

		return (bool) ( is_callable( $value ) ? $value( $user, $change ) : $value );
	}
}
