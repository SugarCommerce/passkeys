<?php
/**
 * Passkeys for an owner that is not a WordPress account.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.1.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Owners;

use InvalidArgumentException;
use SugarCommerce\Passkeys\Ceremony\Authentication;
use SugarCommerce\Passkeys\Ceremony\Expected;
use SugarCommerce\Passkeys\Ceremony\Registration;
use SugarCommerce\Passkeys\Challenges;
use SugarCommerce\Passkeys\Failure;
use SugarCommerce\Passkeys\Models\Passkey;
use SugarCommerce\Passkeys\Options\CreationOptions;
use SugarCommerce\Passkeys\Options\RequestOptions;
use SugarCommerce\Passkeys\Protocol\ClientData;
use SugarCommerce\Passkeys\Protocol\Credential;
use SugarCommerce\Passkeys\Providers;
use SugarCommerce\Passkeys\Reason;
use SugarCommerce\Passkeys\RelyingParty;
use SugarCommerce\Passkeys\Traits\Owners\Managing;
use SugarCommerce\Passkeys\Traits\Owners\Refusing;
use SugarCommerce\Security\Base64Url;
use WP_Error;

/**
 * Adding a passkey to an owner, signing in with one, and looking after an
 * owner's passkeys -- the same WebAuthn ceremonies the Passkeys engine runs
 * for WordPress accounts, for an owner type of the plugin's own (Owner),
 * kept in its own table (Store).
 *
 *     $engine = new Engine( 'myshop', new MyCustomers(), new MyCustomerPasskeys() );
 *
 *     $options = $engine->creation_options( $customer_id );   // to the browser
 *     $passkey = $engine->register( $customer_id, $posted, 'MacBook' );
 *
 *     $options = $engine->request_options();                  // to the sign-in form
 *     $sign_in = $engine->authenticate( $posted );            // a SignIn, or a WP_Error
 *     my_shop_start_session( $sign_in->owner_id );
 *
 * Every sign-in is a whole sign-in: discoverable (no owner named first, so
 * nothing says whether an address has passkeys) with the user verified --
 * a face, a fingerprint, a PIN -- always, at making and at signing in.
 *
 * Who may add, rename or remove an owner's passkeys is the caller's
 * question, asked before: the engine is given the owner the request is
 * signed in as. What it holds to on its own:
 *
 *  - a challenge is spent once, for the ceremony it was issued for, and a
 *    creation challenge for the owner it was issued to; challenges are
 *    kept apart per owner type, and from the Passkeys engine's;
 *  - a passkey signs in only its own owner type and owner: the row's type
 *    must be this engine's, the owner must still exist, and the user
 *    handle the device returns must be the one the passkey was made with;
 *  - a passkey not in the store -- never added, or removed -- is refused;
 *  - a counter that does not go up is refused, as Authentication does.
 *
 * Every refusal is a WP_Error coded `{context}_passkey_{reason}` with an
 * HTTP status in its data, worded for the person.
 *
 * Settings:
 *
 *  - `site`      a RelyingParty, or a callable returning one; by default the
 *                site's home and site addresses (RelyingParty::for_site()).
 *  - `limit`     `( string $action ): ?WP_Error` -- refuse an attempt
 *                (`options`, `sign_in`) before any work is done.
 *  - `per_owner` the most passkeys an owner may have, 20 (0 for no limit).
 *
 * Hooks, each prefixed `{context}_{type}`:
 *
 *  - `_passkey_registered` ( Passkey, int $owner_id )
 *  - `_passkey_renamed`    ( Passkey, string $was )
 *  - `_passkey_removed`    ( Passkey )
 *  - `_passkey_failed`     ( WP_Error, Failure|null )
 *
 * @since 1.1.0
 */
final class Engine {

	use Managing;
	use Refusing;

	/**
	 * The longest name a passkey may have.
	 *
	 * @since 1.1.0
	 */
	public const int MAX_NAME = 100;

	/**
	 * Bytes in a user handle: WebAuthn's maximum.
	 *
	 * @since 1.1.0
	 */
	private const int HANDLE_BYTES = 64;

	/**
	 * Challenges, kept apart per owner type.
	 */
	private Challenges $challenges;

	/**
	 * The site, once worked out.
	 */
	private ?RelyingParty $site = null;

	/**
	 * Make the engine.
	 *
	 * @since 1.1.0
	 *
	 * @param string               $context  The plugin's prefix, for hooks, transients and error codes.
	 * @param Owner                $owner    The owner type.
	 * @param Store                $store    Where its passkeys are kept.
	 * @param array<string, mixed> $settings See the class.
	 *
	 * @throws InvalidArgumentException For the type `user`, or one that is not a plain name.
	 */
	public function __construct(
		private readonly string $context,
		private readonly Owner $owner,
		private readonly Store $store,
		private readonly array $settings = array(),
	) {
		$type = $owner->type();

		if ( Owner::USER === $type || 1 !== preg_match( '/^[a-z][a-z0-9_]{0,31}$/', $type ) ) {
			throw new InvalidArgumentException( esc_html( "An owner type is a plain name and not 'user': {$type}" ) );
		}

		$this->challenges = new Challenges( $context . '_' . $type );
	}

	/**
	 * The owner type.
	 *
	 * @since 1.1.0
	 *
	 * @return string
	 */
	public function type(): string {
		return $this->owner->type();
	}

	/**
	 * The store.
	 *
	 * @since 1.1.0
	 *
	 * @return Store
	 */
	public function store(): Store {
		return $this->store;
	}

	/**
	 * The site passkeys are made for.
	 *
	 * @since 1.1.0
	 *
	 * @return RelyingParty
	 *
	 * @throws InvalidArgumentException When the site cannot have passkeys (not HTTPS).
	 */
	public function site(): RelyingParty {
		if ( null === $this->site ) {
			$site = $this->settings['site'] ?? null;

			$this->site = match ( true ) {
				$site instanceof RelyingParty => $site,
				is_callable( $site )          => $site(),
				default                       => RelyingParty::for_site(
					array( home_url(), site_url() ),
					wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
				),
			};
		}

		return $this->site;
	}

	/**
	 * Whether passkeys can work here at all: the site is on HTTPS (or is
	 * localhost). When not, every ceremony refuses with
	 * `{context}_passkey_insecure`.
	 *
	 * @since 1.1.0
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
	 * What the browser needs to make a passkey for an owner.
	 *
	 * @since 1.1.0
	 *
	 * @param int $owner_id The owner the request is signed in as.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function creation_options( int $owner_id ): array|WP_Error {
		$refused = $this->may_add( $owner_id );

		if ( null !== $refused ) {
			return $refused;
		}

		$existing = array_map(
			static fn( Passkey $passkey ): array => array(
				'id'         => $passkey->credential_id,
				'transports' => $passkey->transports,
			),
			$this->store->for_owner( $owner_id )
		);

		$name    = $this->owner->name( $owner_id );
		$display = $this->owner->display_name( $owner_id );

		return CreationOptions::build(
			$this->site(),
			$this->challenges->issue( Challenges::CREATE, $owner_id ),
			$this->handle( $owner_id ),
			$name,
			'' !== $display ? $display : $name,
			$existing
		);
	}

	/**
	 * Verify a new passkey and keep it.
	 *
	 * @since 1.1.0
	 *
	 * @param int                         $owner_id The owner the request is signed in as.
	 * @param array<string, mixed>|string $posted   The credential, as the browser's toJSON() gave it.
	 * @param string                      $name     What the owner calls it; the device's name when empty.
	 *
	 * @return Passkey|WP_Error
	 */
	public function register( int $owner_id, array|string $posted, string $name = '' ): Passkey|WP_Error {
		$refused = $this->may_add( $owner_id );

		if ( null !== $refused ) {
			return $this->refused( $refused );
		}

		$handle = $this->existing_handle( $owner_id );

		try {
			$credential = is_array( $posted ) ? Credential::from_array( $posted ) : Credential::from_json( $posted );
			$challenge  = ClientData::parse( $credential->binary( 'clientDataJSON' ) )->challenge;

			if ( ! $this->challenges->spend( $challenge, Challenges::CREATE, $owner_id ) || '' === $handle ) {
				return $this->refused( $this->expired() );
			}

			$new = Registration::verify( $credential, new Expected( $this->site(), $challenge ) );
		} catch ( Failure $failure ) {
			return $this->refuse( $failure );
		}

		$passkey = new Passkey(
			id: 0,
			user_id: $owner_id,
			credential_id: $new->credential_id,
			public_key: $new->public_key,
			algorithm: $new->algorithm->value,
			sign_count: $new->sign_count,
			transports: $new->transports,
			aaguid: $new->aaguid,
			backup_eligible: $new->backup_eligible,
			backed_up: $new->backed_up,
			name: $this->name( $name, Providers::describe( $new->aaguid, $new->transports, $new->backup_eligible ) ),
			created_at: self::now(),
			owner: $this->owner->type(),
			user_handle: $handle,
		);

		// A credential ID already on anyone is refused, by the store's unique index.
		$id = $this->store->add( $passkey );

		if ( 0 === $id ) {
			return $this->refused( $this->error( 'exists', __( 'That passkey is already registered.', 'sugarcommerce' ), 409 ) );
		}

		$passkey = $this->store->get( $id ) ?? $passkey;

		do_action( $this->hook( 'registered' ), $passkey, $owner_id );

		return $passkey;
	}

	/**
	 * What the browser needs to sign in: any passkey for the site, the user
	 * verified. Names nobody, so it says nothing about who has passkeys.
	 *
	 * @since 1.1.0
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function request_options(): array|WP_Error {
		$limited = $this->limited( 'options' );

		if ( null !== $limited ) {
			return $limited;
		}

		return RequestOptions::build( $this->site(), $this->challenges->issue( Challenges::GET ), array(), true );
	}

	/**
	 * Verify a sign-in. Makes no session: the caller does, as it would for
	 * any other way its owners sign in.
	 *
	 * @since 1.1.0
	 *
	 * @param array<string, mixed>|string $posted The credential, as the browser's toJSON() gave it.
	 *
	 * @return SignIn|WP_Error
	 */
	public function authenticate( array|string $posted ): SignIn|WP_Error {
		$limited = $this->limited( 'sign_in' );

		if ( null !== $limited ) {
			return $this->refused( $limited );
		}

		try {
			$credential = is_array( $posted ) ? Credential::from_array( $posted ) : Credential::from_json( $posted );
			$challenge  = ClientData::parse( $credential->binary( 'clientDataJSON' ) )->challenge;

			if ( ! $this->challenges->spend( $challenge, Challenges::GET ) ) {
				return $this->refused( $this->expired() );
			}

			$passkey = $this->store->find( $credential->id );

			// This engine's owner type only, an owner still there, and a
			// passkey that knows the handle it was made with. One refusal
			// for all: nothing says whether a passkey, or an owner, exists.
			if ( null === $passkey || $passkey->owner !== $this->owner->type() || '' === $passkey->user_handle || ! $this->owner->exists( $passkey->user_id ) ) {
				throw new Failure( Reason::WrongCredential, 'no passkey with that ID for this owner type' );
			}

			$assertion = Authentication::verify(
				$credential,
				new Expected( $this->site(), $challenge, true ),
				$passkey->stored( $passkey->user_handle )
			);
		} catch ( Failure $failure ) {
			return $this->refuse( $failure );
		}

		$this->store->touch( $passkey->id, $assertion->sign_count, $assertion->backed_up, self::now() );

		return new SignIn( $this->owner->type(), $passkey->user_id, $this->store->get( $passkey->id ) ?? $passkey );
	}

	/**
	 * An owner's user handle, raw, made the first time.
	 *
	 * @param int $owner_id The owner.
	 *
	 * @return string
	 */
	private function handle( int $owner_id ): string {
		$handle = $this->existing_handle( $owner_id );

		if ( '' !== $handle ) {
			return $handle;
		}

		// Kept only if there is none, then read back: of two requests making
		// an owner's first at once, both go on with the one that was kept.
		$this->owner->keep_handle( $owner_id, Base64Url::encode( random_bytes( self::HANDLE_BYTES ) ) );

		return $this->existing_handle( $owner_id );
	}

	/**
	 * An owner's user handle, raw, or '' for none.
	 *
	 * @param int $owner_id The owner.
	 *
	 * @return string
	 */
	private function existing_handle( int $owner_id ): string {
		$kept = $this->owner->handle( $owner_id );

		return '' !== $kept ? (string) Base64Url::decode( $kept ) : '';
	}

	/**
	 * Whether a passkey may be added to an owner now.
	 *
	 * @param int $owner_id The owner.
	 *
	 * @return WP_Error|null A refusal, or null.
	 */
	private function may_add( int $owner_id ): ?WP_Error {
		$unavailable = $this->unavailable();

		if ( null !== $unavailable ) {
			return $unavailable;
		}

		if ( $owner_id < 1 || ! $this->owner->exists( $owner_id ) ) {
			return $this->error( 'not_owner', __( 'Only the account holder can add a passkey, from their own device.', 'sugarcommerce' ), 403 );
		}

		// No more than a list shows whole: a passkey nobody can see is one
		// nobody can remove.
		$most = (int) ( $this->settings['per_owner'] ?? 20 );

		if ( $most > 0 && count( $this->store->for_owner( $owner_id ) ) >= $most ) {
			return $this->error( 'too_many', __( 'This account has as many passkeys as it can hold. Remove one that is no longer used first.', 'sugarcommerce' ), 409 );
		}

		return null;
	}

	/**
	 * A name to keep: the owner's, cleaned and cut, or the device's.
	 *
	 * @param string $name  As typed.
	 * @param string $maker What made it, used when no name is given.
	 *
	 * @return string
	 */
	private function name( string $name, string $maker ): string {
		$name = trim( sanitize_text_field( $name ) );

		if ( '' === $name ) {
			$name = '' !== $maker ? $maker : __( 'Passkey', 'sugarcommerce' );
		}

		return mb_substr( $name, 0, self::MAX_NAME );
	}

	/**
	 * A hook's name.
	 *
	 * @param string $what e.g. `registered`.
	 *
	 * @return string
	 */
	private function hook( string $what ): string {
		return $this->context . '_' . $this->owner->type() . '_passkey_' . $what;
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
