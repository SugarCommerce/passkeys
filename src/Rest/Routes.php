<?php
/**
 * The REST routes the browser script talks to.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Rest;

use SugarCommerce\Passkeys\Models\Passkey;
use SugarCommerce\Passkeys\Passkeys;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_User;

/**
 * Under the plugin's namespace:
 *
 *     POST   sign-in/options       anyone      request options
 *     POST   sign-in               anyone      { credential, remember, redirect_to } -> a session
 *     GET    passkeys              signed in   ?user= -> the account's passkeys
 *     POST   passkeys/options      signed in   creation options for your own account
 *     POST   passkeys              signed in   { credential, name } -> the new passkey
 *     PATCH  passkeys/{id}         signed in   { name, user } -> renamed
 *     DELETE passkeys/{id}         signed in   ?user= -> removed
 *
 * The signed-in routes go through core's cookie check, so they need the
 * `wp_rest` nonce like any other; `user` is your own account unless you
 * may edit theirs (`edit_user`). The two sign-in routes are public by
 * nature: the plugin's `limit` setting is what slows a flood.
 *
 *     ( new Routes( $passkeys, 'myplugin/v1' ) )->hooks();
 *
 * @since 1.0.0
 */
final class Routes {

	use InviteRoutes;

	/**
	 * Make the routes.
	 *
	 * @since 1.0.0
	 *
	 * @param Passkeys $passkeys  The engine.
	 * @param string   $namespace e.g. `myplugin/v1`.
	 */
	public function __construct(
		private readonly Passkeys $passkeys,
		private readonly string $namespace,
	) {}

	/**
	 * Register on rest_api_init.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register' ) );
	}

	/**
	 * Register the routes.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register(): void {
		$anyone    = '__return_true';
		$signed_in = array( $this, 'may_see' );
		$user_arg  = array(
			'user' => array(
				'type'    => 'integer',
				'minimum' => 0,
				'default' => 0,
			),
		);

		$this->route( 'sign-in/options', WP_REST_Server::CREATABLE, array( $this, 'sign_in_options' ), $anyone );
		$this->route(
			'sign-in',
			WP_REST_Server::CREATABLE,
			array( $this, 'sign_in' ),
			$anyone,
			array(
				'credential'  => array(
					'type'     => 'object',
					'required' => true,
				),
				'remember'    => array(
					'type'    => 'boolean',
					'default' => false,
				),
				'redirect_to' => array(
					'type'    => 'string',
					'default' => '',
				),
			)
		);

		$this->route( 'passkeys', WP_REST_Server::READABLE, array( $this, 'list' ), $signed_in, $user_arg );
		$this->route( 'passkeys/options', WP_REST_Server::CREATABLE, array( $this, 'creation_options' ), $signed_in );
		$this->route(
			'passkeys',
			WP_REST_Server::CREATABLE,
			array( $this, 'add' ),
			$signed_in,
			array(
				'credential' => array(
					'type'     => 'object',
					'required' => true,
				),
				'name'       => array(
					'type'    => 'string',
					'default' => '',
				),
			)
		);
		$this->route(
			'passkeys/(?P<id>\d+)',
			'PATCH',
			array( $this, 'rename' ),
			$signed_in,
			$user_arg + array(
				'name' => array(
					'type'     => 'string',
					'required' => true,
				),
			)
		);
		$this->route( 'passkeys/(?P<id>\d+)', WP_REST_Server::DELETABLE, array( $this, 'remove' ), $signed_in, $user_arg );

		$this->route( 'account', WP_REST_Server::READABLE, array( $this, 'account' ), $signed_in, $user_arg );
		$this->route(
			'account',
			'PATCH',
			array( $this, 'change_account' ),
			$signed_in,
			$user_arg + array(
				'passkeys_only' => array(
					'type'     => 'boolean',
					'required' => true,
				),
			)
		);
		$this->route( 'account/recovery-codes', WP_REST_Server::CREATABLE, array( $this, 'recovery_codes' ), $signed_in );
		$this->invite_routes();
		$this->route( 'account/confirm/options', WP_REST_Server::CREATABLE, array( $this, 'confirm_options' ), $signed_in );
		$this->route(
			'account/confirm',
			WP_REST_Server::CREATABLE,
			array( $this, 'confirm' ),
			$signed_in,
			array(
				'credential' => array(
					'type'     => 'object',
					'required' => true,
				),
			)
		);
	}

	/**
	 * Whether the caller may see the account asked about: their own, or
	 * one they may edit.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return bool
	 */
	public function may_see( WP_REST_Request $request ): bool {
		$me   = get_current_user_id();
		$user = (int) $request->get_param( 'user' );

		return 0 !== $me && ( 0 === $user || $me === $user || current_user_can( 'edit_user', $user ) );
	}

	/**
	 * POST sign-in/options.
	 *
	 * @since 1.0.0
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function sign_in_options(): WP_REST_Response|WP_Error {
		return $this->answer( $this->passkeys->request_options() );
	}

	/**
	 * POST sign-in.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function sign_in( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$sign_in = $this->passkeys->authenticate( (array) $request->get_param( 'credential' ) );

		if ( is_wp_error( $sign_in ) ) {
			return $sign_in;
		}

		$this->passkeys->log_in( $sign_in, (bool) $request->get_param( 'remember' ) );

		$requested = (string) $request->get_param( 'redirect_to' );
		$default   = admin_url();
		$redirect  = '' !== $requested ? wp_validate_redirect( $requested, $default ) : $default;

		/** This filter is documented in wp-login.php */
		$redirect = apply_filters( 'login_redirect', $redirect, $requested, $sign_in->user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's own hook, as wp-login.php applies it.

		return new WP_REST_Response(
			array(
				'signed_in'   => true,
				'redirect_to' => wp_validate_redirect( (string) $redirect, $default ),
			)
		);
	}

	/**
	 * GET passkeys.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response
	 */
	public function list( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response(
			array_map(
				static fn( Passkey $passkey ): array => $passkey->to_array(),
				$this->passkeys->for_user( $this->user( $request ) )
			)
		);
	}

	/**
	 * POST passkeys/options.
	 *
	 * @since 1.0.0
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function creation_options(): WP_REST_Response|WP_Error {
		return $this->answer( $this->passkeys->creation_options( wp_get_current_user() ) );
	}

	/**
	 * POST passkeys.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function add( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$passkey = $this->passkeys->register( wp_get_current_user(), (array) $request->get_param( 'credential' ), (string) $request->get_param( 'name' ) );

		return is_wp_error( $passkey ) ? $passkey : new WP_REST_Response( $passkey->to_array(), 201 );
	}

	/**
	 * PATCH passkeys/{id}.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function rename( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$passkey = $this->passkeys->rename( $this->user( $request ), (int) $request->get_param( 'id' ), (string) $request->get_param( 'name' ) );

		return is_wp_error( $passkey ) ? $passkey : new WP_REST_Response( $passkey->to_array() );
	}

	/**
	 * DELETE passkeys/{id}.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function remove( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$user = get_userdata( $this->user( $request ) );

		if ( ! $user instanceof WP_User ) {
			return self::no_user();
		}

		$passkey = $this->passkeys->remove( $user, (int) $request->get_param( 'id' ) );

		return is_wp_error( $passkey )
			? $passkey
			: new WP_REST_Response(
				array(
					'deleted'  => true,
					'previous' => $passkey->to_array(),
				)
			);
	}

	/**
	 * GET account: whether passwords still work for it, and its recovery
	 * codes left.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function account( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$user = get_userdata( $this->user( $request ) );

		return $user instanceof WP_User ? new WP_REST_Response( $this->passkeys->account( $user ) ) : self::no_user();
	}

	/**
	 * PATCH account: passkeys only, on or off.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function change_account( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$user = get_userdata( $this->user( $request ) );

		if ( ! $user instanceof WP_User ) {
			return self::no_user();
		}

		$account = $this->passkeys->passkeys_only( $user, (bool) $request->get_param( 'passkeys_only' ) );

		return is_wp_error( $account ) ? $account : new WP_REST_Response( $account );
	}

	/**
	 * POST account/recovery-codes: new ones for the caller, shown once.
	 *
	 * @since 1.0.0
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function recovery_codes(): WP_REST_Response|WP_Error {
		$user  = wp_get_current_user();
		$codes = $this->passkeys->recovery_codes( $user );

		if ( is_wp_error( $codes ) ) {
			return $codes;
		}

		$response = new WP_REST_Response(
			array(
				'codes'   => $codes,
				'account' => $this->passkeys->account( $user ),
			)
		);
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * POST account/confirm/options: a prompt for the caller's own passkeys.
	 *
	 * @since 1.0.0
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function confirm_options(): WP_REST_Response|WP_Error {
		return $this->answer( $this->passkeys->confirm_options() );
	}

	/**
	 * POST account/confirm: the caller's session confirmed with a passkey.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function confirm( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$confirmed = $this->passkeys->confirm( (array) $request->get_param( 'credential' ) );

		return is_wp_error( $confirmed ) ? $confirmed : new WP_REST_Response( array( 'confirmed' => true ) );
	}

	/**
	 * The refusal for an account that is not there.
	 *
	 * @return WP_Error
	 */
	private static function no_user(): WP_Error {
		return new WP_Error( 'rest_user_invalid_id', __( 'Invalid user ID.', 'sugarcommerce' ), array( 'status' => 404 ) );
	}

	/**
	 * The account a request is about: `user`, or the caller's own.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return int
	 */
	private function user( WP_REST_Request $request ): int {
		$user = (int) $request->get_param( 'user' );

		return 0 === $user ? get_current_user_id() : $user;
	}

	/**
	 * Options as a response, or the refusal.
	 *
	 * @param array<string, mixed>|WP_Error $options The options.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	private function answer( array|WP_Error $options ): WP_REST_Response|WP_Error {
		if ( is_wp_error( $options ) ) {
			return $options;
		}

		$response = new WP_REST_Response( $options );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * Register one route.
	 *
	 * @param string          $path       Under the namespace.
	 * @param string          $methods    HTTP methods.
	 * @param callable        $callback   The handler.
	 * @param callable|string $permission Who may.
	 * @param array           $args       Arguments.
	 *
	 * @return void
	 */
	private function route( string $path, string $methods, callable $callback, callable|string $permission, array $args = array() ): void {
		register_rest_route(
			$this->namespace,
			'/' . $path,
			array(
				'methods'             => $methods,
				'callback'            => $callback,
				'permission_callback' => $permission,
				'args'                => $args,
			)
		);
	}
}
