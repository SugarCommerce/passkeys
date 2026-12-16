<?php
/**
 * Passkeys for a WordPress plugin.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys;

use InvalidArgumentException;
use SugarCommerce\Passkeys\Traits\Passkeys\Confirming;
use SugarCommerce\Passkeys\Traits\Passkeys\Inviting;
use SugarCommerce\Passkeys\Traits\Passkeys\Managing;
use SugarCommerce\Passkeys\Traits\Passkeys\Notifying;
use SugarCommerce\Passkeys\Traits\Passkeys\Nudging;
use SugarCommerce\Passkeys\Traits\Passkeys\PasskeysOnly;
use SugarCommerce\Passkeys\Traits\Passkeys\PasswordRule;
use SugarCommerce\Passkeys\Traits\Passkeys\Privacy;
use SugarCommerce\Passkeys\Traits\Passkeys\Recovering;
use SugarCommerce\Passkeys\Traits\Passkeys\Registering;
use SugarCommerce\Passkeys\Traits\Passkeys\Resets;
use SugarCommerce\Passkeys\Traits\Passkeys\Sessions;
use SugarCommerce\Passkeys\Traits\Passkeys\SigningIn;
use SugarCommerce\Passkeys\Traits\Passkeys\StoppingPasswords;
use WP_Error;

/**
 * The engine: adding a passkey to an account, signing in with one, and
 * looking after the ones an account has -- with the table left to the
 * plugin.
 *
 *     $passkeys = new Passkeys( 'myplugin', new MyStore() );
 *     $passkeys->hooks();
 *
 *     $options = $passkeys->creation_options( wp_get_current_user() );  // to the browser
 *     $passkey = $passkeys->register( wp_get_current_user(), $posted, 'MacBook' );
 *
 *     $options = $passkeys->request_options();                          // to the login form
 *     $sign_in = $passkeys->authenticate( $posted );                    // a SignIn, or a WP_Error
 *     $passkeys->log_in( $sign_in );
 *
 * Every refusal is a WP_Error coded `{context}_passkey_{reason}` with an
 * HTTP status in its data, worded for the person (Reason::message()); the
 * detail a developer needs goes to `{context}_passkey_failed`.
 *
 * Settings:
 *
 *  - `site`   a RelyingParty, or a callable returning one; the site's home URL and name by default;
 *  - `recent` how recently, in seconds, someone must have signed in to add or remove a passkey (600; 0 for no check);
 *  - `limit`  `( string $action ): ?WP_Error` -- refuse an attempt (`sign_in`, `options`, `recovery` -- a recovery code typed) before any work is done;
 *  - `passwords` `[ 'mode' => 'allowed'|'personal'|'roles', 'roles' => string[] ]`, or a callable returning it --
 *    whether passwords may be turned off, and for which roles they must be (PasskeysOnly);
 *  - `allow_passwords` bool, or a callable -- every password rule off, for an owner locked out.
 *  - `admin_lockout` a callable given ( WP_User ) answering what the only administrator, who lost every passkey and code, can do -- in the email sent in place of a reset link; everyone else is told to ask an administrator.
 *  - `per_account` the most passkeys an account may have, 20 by default (0 for no limit: the store must then list them all).
 *  - `invite_days` how long a passkey invite works (Inviting), 3 by default.
 *  - `invite_new_users` `required` (default: passkey-only roles), `all` or `none` -- new-user emails sent as invites.
 *  - `notify_admin` true, or a callable given ( WP_User, string $change ), to email the site admin when anyone adds or removes a passkey (Notifying).
 *  - `nudge` false, or a callable given the WP_User answering false, not to suggest a passkey to people with none (Nudging).
 *  - `notify` false, or a callable given ( WP_User, string $change ) answering false, not to email owners when their passkeys, password rule or recovery codes change (Notifying).
 *
 * Hooks, each prefixed with the context:
 *
 *  - `_passkey_registered`  ( Passkey, WP_User )
 *  - `_passkey_signing_in`  ( Passkey, WP_User ) -- just before wp_login, to say how
 *  - `_passkey_signed_in`   ( Passkey, WP_User ) -- after the session is made
 *  - `_passkey_failed`      ( WP_Error, Failure|null ) -- any refused registration or sign-in
 *  - `_passkey_barred`      filter ( WP_Error|null, WP_User ) -- keep an account out of a passkey sign-in, or let it in (SigningIn::barred())
 *  - `_passkey_account_checks` filter ( string[], WP_User ) -- the `authenticate` handlers asked about an account's standing (AccountBlocks)
 *  - `_passkey_invitable`   filter ( bool, WP_User ) -- whether an account may be sent an invite (Inviting::invitable())
 *  - `_passkey_renamed`     ( Passkey, string $was )
 *  - `_passkey_removed`     ( Passkey )
 *  - `_passkeys_only_changed` ( WP_User, bool $on )
 *  - `_recovery_codes_made`   ( WP_User )
 *  - `_recovery_code_used`    ( WP_User, int $left ) -- signed in with one
 *  - `_account_reset`         ( int $user_id )
 *
 * @since 1.0.0
 */
final class Passkeys {

	use Registering;
	use SigningIn;
	use Managing;
	use Sessions;
	use PasskeysOnly;
	use StoppingPasswords;
	use PasswordRule;
	use Recovering;
	use Resets;
	use Confirming;
	use Notifying;
	use Inviting;
	use Nudging;
	use Privacy;

	/**
	 * The longest name a passkey may have.
	 *
	 * @since 1.0.0
	 */
	public const int MAX_NAME = 100;

	/**
	 * Challenges.
	 */
	private Challenges $challenges;

	/**
	 * User handles.
	 */
	private Handles $handles;

	/**
	 * Recovery codes.
	 */
	private RecoveryCodes $recovery;

	/**
	 * The site, once worked out.
	 */
	private ?RelyingParty $site = null;

	/**
	 * Make the engine.
	 *
	 * @since 1.0.0
	 *
	 * @param string               $context  The plugin's prefix, for hooks, meta, transients and error codes.
	 * @param Store                $store    Where passkeys are kept.
	 * @param array<string, mixed> $settings See the class.
	 */
	public function __construct(
		private readonly string $context,
		private readonly Store $store,
		private readonly array $settings = array(),
	) {
		$this->challenges = new Challenges( $context );
		$this->handles    = new Handles( $context );
		$this->recovery   = new RecoveryCodes( $context );
	}

	/**
	 * Listen for the account changes passkeys must follow: a deleted
	 * account's passkeys go with it, and WordPress's personal data tools
	 * are answered ({@see Privacy}).
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'deleted_user', array( $this, 'user_deleted' ) );
		$this->guard_passwords();
		$this->notify_owners();
		add_filter( 'wp_new_user_notification_email', array( $this, 'new_user_email' ), 10, 2 );
		add_action( 'profile_update', array( $this, 'account_updated' ), 10, 2 );
		add_action( 'wp_set_password', array( $this, 'password_set' ), 10, 2 );
		$this->answer_for_personal_data();
	}

	/**
	 * Forget a deleted account: the `deleted_user` action.
	 *
	 * On a network core fires it for an account only taken off one site,
	 * too (wp_delete_user(), as WP-CLI's `user delete` calls it). That
	 * account is still there and still signs in, so it keeps everything;
	 * one deleted from the network has gone by the time this is told.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id The account.
	 *
	 * @return void
	 */
	public function user_deleted( int $user_id ): void {
		if ( is_multisite() && false !== get_userdata( $user_id ) ) {
			return;
		}

		$this->forget_user( $user_id );
	}

	/**
	 * Forget an account's passkeys, handle, recovery codes and choice.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id The account.
	 *
	 * @return void
	 */
	public function forget_user( int $user_id ): void {
		$this->store->remove_for_user( $user_id );
		delete_user_meta( $user_id, $this->handles->meta_key() );
		delete_user_meta( $user_id, $this->only_key() );
		delete_user_meta( $user_id, $this->invite_key() );
		delete_user_meta( $user_id, $this->nudge_key() );
		$this->recovery->clear( $user_id );
	}

	/**
	 * Whether anyone has a passkey here yet.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function in_use(): bool {
		return $this->store->any();
	}

	/**
	 * The site passkeys are made for.
	 *
	 * @since 1.0.0
	 *
	 * @return RelyingParty
	 */
	public function site(): RelyingParty {
		if ( null === $this->site ) {
			$site = $this->settings['site'] ?? null;

			$this->site = match ( true ) {
				$site instanceof RelyingParty => $site,
				is_callable( $site )          => $site(),
				default                       => RelyingParty::for_site(
					array( site_url(), home_url() ),
					wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
					is_multisite() ? (string) get_network()?->domain : ''
				),
			};
		}

		return $this->site;
	}

	/**
	 * Whether passkeys can work here at all: the site is on HTTPS (or is
	 * localhost), and its settings name a site its own address is on. When
	 * not, every ceremony refuses with `{context}_passkey_insecure` rather
	 * than failing in the browser, and the Two Factor step stands down.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function available(): bool {
		try {
			$this->site();

			return true;
		} catch ( InvalidArgumentException ) {
			return false;
		}
	}

	/**
	 * The plugin's prefix, for a screen naming its scripts.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function context(): string {
		return $this->context;
	}

	/**
	 * The store.
	 *
	 * @since 1.0.0
	 *
	 * @return Store
	 */
	public function store(): Store {
		return $this->store;
	}

	/**
	 * The user-meta key an account's recovery codes are kept under.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function recovery_key(): string {
		return $this->recovery->meta_key();
	}

	/**
	 * A refusal.
	 *
	 * @param string $reason  The code's last part.
	 * @param string $message For the person.
	 * @param int    $status  HTTP status.
	 *
	 * @return WP_Error
	 */
	private function error( string $reason, string $message, int $status = 400 ): WP_Error {
		return new WP_Error( $this->context . '_passkey_' . $reason, $message, array( 'status' => $status ) );
	}

	/**
	 * A failed verification as a refusal, told to `_passkey_failed`.
	 *
	 * @param Failure $failure The failure.
	 *
	 * @return WP_Error
	 */
	private function refuse( Failure $failure ): WP_Error {
		$status = in_array( $failure->reason, array( Reason::Malformed, Reason::UnsupportedAlgorithm ), true ) ? 400 : 403;
		$error  = $this->error( $failure->reason->value, $failure->reason->message(), $status );

		do_action( $this->context . '_passkey_failed', $error, $failure );

		return $error;
	}

	/**
	 * A refusal of our own, told to `_passkey_failed` too.
	 *
	 * @param WP_Error $error The refusal.
	 *
	 * @return WP_Error
	 */
	private function refused( WP_Error $error ): WP_Error {
		do_action( $this->context . '_passkey_failed', $error, null );

		return $error;
	}

	/**
	 * The refusal when passkeys cannot work here, or null.
	 *
	 * @return WP_Error|null
	 */
	private function unavailable(): ?WP_Error {
		return $this->available() ? null : $this->error( 'insecure', __( 'Passkeys need this site to use HTTPS.', 'sugarcommerce' ), 503 );
	}

	/**
	 * Ask the plugin's limit whether to go on, once passkeys can work here.
	 *
	 * @param string $action `sign_in` or `options`.
	 *
	 * @return WP_Error|null A refusal, or null to go on.
	 */
	private function limited( string $action ): ?WP_Error {
		$unavailable = $this->unavailable();

		if ( null !== $unavailable ) {
			return $unavailable;
		}

		$limit = $this->settings['limit'] ?? null;

		return is_callable( $limit ) ? $limit( $action ) : null;
	}

	/**
	 * Now, as a table keeps it.
	 *
	 * @return string UTC.
	 */
	private static function now(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}
}
