<?php
/**
 * Lost-password requests for accounts that sign in with passkeys only.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Traits\Passkeys;

use WP_Error;
use WP_User;

/**
 * No reset link for an account a password no longer opens. Its owner is
 * emailed how to get in instead, and the form finishes as it does when it
 * sends a link, so the screen says nothing about the account; a link sent
 * before the password was turned off is refused.
 *
 * Part of the engine: needs passwords_allowed() (PasskeysOnly).
 *
 * @since 1.0.0
 */
trait Resets {

	/**
	 * No reset email for an account a password no longer opens: it would
	 * only set a new one.
	 *
	 * @since 1.0.0
	 *
	 * @param bool|WP_Error $allow   Core's answer so far.
	 * @param int           $user_id The account.
	 *
	 * @return bool|WP_Error
	 */
	public function allow_password_reset( mixed $allow, mixed $user_id ): mixed {
		$user = true === $allow ? get_userdata( (int) $user_id ) : false;

		if ( ! $user instanceof WP_User || $this->passwords_allowed( $user ) ) {
			return $allow;
		}

		return $this->error( 'required', __( 'This account signs in with a passkey, so it has no password to reset. Use your passkey, or one of your recovery codes in the password box.', 'sugarcommerce' ), 403 );
	}

	/**
	 * A lost-password request for an account a password no longer opens:
	 * tell its owner how to get in, by email, and finish as the form does
	 * when a link is sent -- so the screen says nothing about the account to
	 * whoever typed its name.
	 *
	 * Where the form is not one this knows (wp-login.php, WooCommerce's), and
	 * `{context}_reset_sent_url` names no page, the request is refused instead
	 * (allow_password_reset()).
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_Error     $errors    Core's errors so far.
	 * @param WP_User|false $user_data The account named, or false.
	 *
	 * @return void
	 */
	public function lost_password( mixed $errors, mixed $user_data ): void {
		if ( ! $user_data instanceof WP_User || ( $errors instanceof WP_Error && $errors->has_errors() ) || $this->passwords_allowed( $user_data ) ) {
			return;
		}

		/**
		 * Filter where a lost-password request goes once the owner is emailed:
		 * the page the form shows when it has sent a link. '' refuses the
		 * request on screen instead.
		 *
		 * @param string  $url  The form's own "sent" page, or ''.
		 * @param WP_User $user The account.
		 *
		 * @since 1.0.0
		 */
		$sent = (string) apply_filters( $this->context . '_reset_sent_url', self::reset_sent_url(), $user_data );

		if ( '' === $sent ) {
			return;
		}

		$this->email_no_reset( $user_data );

		wp_safe_redirect( $sent );
		exit;
	}

	/**
	 * Refuse a reset link made before the password was turned off.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Error      $errors The form's errors.
	 * @param WP_User|mixed $user   The account the link is for.
	 *
	 * @return void
	 */
	public function refuse_reset_link( mixed $errors, mixed $user ): void {
		if ( $errors instanceof WP_Error && $user instanceof WP_User && ! $this->passwords_allowed( $user ) ) {
			$errors->add( $this->context . '_passkey_required', __( 'This account signs in with a passkey, so its password cannot be reset.', 'sugarcommerce' ) );
		}
	}

	/**
	 * What someone who lost every passkey and code can do: ask an
	 * administrator -- or, for the only one who manages users, with nobody
	 * to ask, what the `admin_lockout` setting says (the plugin's own way
	 * back in, a wp-config.php line, say).
	 *
	 * @param WP_User $user The account.
	 *
	 * @return string
	 */
	private function lockout_help( WP_User $user ): string {
		$admin = $this->settings['admin_lockout'] ?? null;
		$words = is_callable( $admin ) && self::only_admin( $user ) ? (string) $admin( $user ) : '';

		return '' !== $words ? $words : __( 'Lost your passkeys and your recovery codes? Ask a site administrator for help.', 'sugarcommerce' );
	}

	/**
	 * Whether the account manages users and nobody else does: no other
	 * account here can edit users, nor another network super admin.
	 *
	 * @param WP_User $user The account.
	 *
	 * @return bool
	 */
	private static function only_admin( WP_User $user ): bool {
		if ( ! user_can( $user, 'edit_users' ) ) {
			return false;
		}

		if ( is_multisite() && array() !== array_diff( get_super_admins(), array( $user->user_login ) ) ) {
			return false;
		}

		$others = get_users(
			array(
				'capability' => 'edit_users',
				'exclude'    => array( $user->ID ),
				'number'     => 1,
				'fields'     => 'ID',
			)
		);

		return array() === $others;
	}

	/**
	 * Email the owner of an account a password no longer opens, who asked
	 * (or someone did) for a reset link.
	 *
	 * @param WP_User $user The account.
	 *
	 * @return void
	 */
	private function email_no_reset( WP_User $user ): void {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		/* translators: %s: the site's name. */
		$subject = sprintf( __( '[%s] Password reset request', 'sugarcommerce' ), $site );

		$message = implode(
			"\n\n",
			array(
				/* translators: 1: the site's name, 2: the account's username. */
				sprintf( __( 'Someone asked to reset the password for your account on %1$s (%2$s).', 'sugarcommerce' ), $site, $user->user_login ),
				__( 'Your account signs in with a passkey, so it has no password to reset. Sign in with your passkey, or type one of your recovery codes in the password box.', 'sugarcommerce' ),
				$this->lockout_help( $user ),
				__( 'If you did not ask for this, you can ignore this email: nothing has changed.', 'sugarcommerce' ),
				wp_login_url(),
			)
		);

		/**
		 * Filter the email sent in place of a reset link.
		 *
		 * @param array{to: string, subject: string, message: string, headers: string|string[]} $email The email.
		 * @param WP_User                                                                     $user  The account.
		 *
		 * @since 1.0.0
		 */
		$email = (array) apply_filters(
			$this->context . '_no_reset_email',
			array(
				'to'      => $user->user_email,
				'subject' => $subject,
				'message' => $message,
				'headers' => '',
			),
			$user
		);

		wp_mail( (string) $email['to'], (string) $email['subject'], (string) $email['message'], $email['headers'] ?? '' );
	}

	/**
	 * The page the lost-password form in use shows once a link is sent:
	 * wp-login.php's, or WooCommerce's; '' for any other.
	 *
	 * @return string
	 */
	private static function reset_sent_url(): string {
		// phpcs:disable WordPress.Security.NonceVerification -- reading which form posted; the form checked its own nonce.
		if ( isset( $_POST['wc_reset_password'] ) && function_exists( 'wc_get_account_endpoint_url' ) ) {
			return add_query_arg( 'reset-link-sent', 'true', wc_get_account_endpoint_url( 'lost-password' ) );
		}

		if ( did_action( 'login_init' ) ) {
			$redirect = isset( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( (string) $_REQUEST['redirect_to'] ) ) : '';

			return '' !== $redirect ? $redirect : 'wp-login.php?checkemail=confirm';
		}
		// phpcs:enable

		return '';
	}
}
