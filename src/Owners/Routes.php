<?php
/**
 * The REST routes the browser client talks to, for an owner type.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.1.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Owners;

use SugarCommerce\Passkeys\Models\Passkey;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * The paths assets/js/passkeys.js's client() asks for, under a namespace
 * and a base:
 *
 *     POST   {base}/sign-in/options   anyone      request options
 *     POST   {base}/sign-in           anyone      { credential } -> whatever `signed_in` answers
 *     GET    {base}/passkeys          the owner   the owner's passkeys
 *     POST   {base}/passkeys/options  the owner   creation options
 *     POST   {base}/passkeys          the owner   { credential, name } -> the new passkey
 *     PATCH  {base}/passkeys/{id}     the owner   { name } -> renamed
 *     DELETE {base}/passkeys/{id}     the owner   -> removed
 *
 * The plugin says who the request is signed in as, and does the rest of
 * its asking -- a switch, a nonce, a bot check, a limit -- in `guard`,
 * before anything else:
 *
 *     ( new Routes( $engine, 'myshop/v1', 'account', [
 *         'owner'     => fn( WP_REST_Request $request ): int => my_shop_customer_id(),
 *         'guard'     => fn( WP_REST_Request $request, string $action ): ?WP_Error => null,
 *         'signed_in' => fn( SignIn $sign_in, WP_REST_Request $request ): array|WP_Error => my_shop_sign_in( $sign_in ),
 *     ] ) )->hooks();
 *
 * `guard`'s actions are `options`, `sign_in`, `list`, `creation_options`,
 * `add`, `rename` and `remove`. `shape` (optional) turns a Passkey into
 * what the routes answer with; by default Passkey::to_array() without the
 * owner's ID.
 *
 * @since 1.1.0
 */
final class Routes {

	/**
	 * Make the routes.
	 *
	 * @since 1.1.0
	 *
	 * @param Engine                  $engine    The engine.
	 * @param string                  $namespace e.g. `myshop/v1`.
	 * @param string                  $base      The path under it, e.g. `account`; '' for none.
	 * @param array<string, callable> $callbacks `owner`, `signed_in`, and optionally `guard`, `shape`.
	 */
	public function __construct(
		private readonly Engine $engine,
		private readonly string $namespace,
		private readonly string $base,
		private readonly array $callbacks,
	) {}

	/**
	 * Register on rest_api_init.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register' ) );
	}

	/**
	 * Register the routes.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	public function register(): void {
		$credential = array(
			'credential' => array(
				'type'     => 'object',
				'required' => true,
			),
		);

		$this->route( 'sign-in/options', WP_REST_Server::CREATABLE, 'sign_in_options', 'options', false );
		$this->route( 'sign-in', WP_REST_Server::CREATABLE, 'sign_in', 'sign_in', false, $credential );
		$this->route( 'passkeys', WP_REST_Server::READABLE, 'list', 'list', true );
		$this->route( 'passkeys/options', WP_REST_Server::CREATABLE, 'creation_options', 'creation_options', true );
		$this->route(
			'passkeys',
			WP_REST_Server::CREATABLE,
			'add',
			'add',
			true,
			$credential + array(
				'name' => array(
					'type'    => 'string',
					'default' => '',
				),
			)
		);
		$this->route(
			'passkeys/(?P<id>\d+)',
			'PATCH',
			'rename',
			'rename',
			true,
			array(
				'name' => array(
					'type'     => 'string',
					'required' => true,
				),
			)
		);
		$this->route( 'passkeys/(?P<id>\d+)', WP_REST_Server::DELETABLE, 'remove', 'remove', true );
	}

	/**
	 * Whether a request may go on: the plugin's guard, then, for the
	 * owner's own routes, an owner signed in.
	 *
	 * @since 1.1.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @param string          $action  What it asks.
	 * @param bool            $owned   Whether it needs an owner signed in.
	 *
	 * @return true|WP_Error
	 */
	public function permitted( WP_REST_Request $request, string $action, bool $owned ): true|WP_Error {
		$guard   = $this->callbacks['guard'] ?? null;
		$refusal = is_callable( $guard ) ? $guard( $request, $action ) : null;

		if ( $refusal instanceof WP_Error ) {
			return $refusal;
		}

		if ( $owned && $this->owner( $request ) < 1 ) {
			return new WP_Error( 'rest_forbidden', __( 'Please sign in first.', 'sugarcommerce' ), array( 'status' => 401 ) );
		}

		return true;
	}

	/**
	 * POST sign-in/options.
	 *
	 * @since 1.1.0
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function sign_in_options(): WP_REST_Response|WP_Error {
		return $this->answer( $this->engine->request_options() );
	}

	/**
	 * POST sign-in.
	 *
	 * @since 1.1.0
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function sign_in( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$sign_in = $this->engine->authenticate( (array) $request->get_param( 'credential' ) );

		if ( is_wp_error( $sign_in ) ) {
			return $sign_in;
		}

		$answer = ( $this->callbacks['signed_in'] )( $sign_in, $request );

		if ( is_wp_error( $answer ) ) {
			return $answer;
		}

		$response = new WP_REST_Response( (array) $answer );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * GET passkeys.
	 *
	 * @since 1.1.0
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response
	 */
	public function list( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( array_map( array( $this, 'shape' ), $this->engine->for_owner( $this->owner( $request ) ) ) );
	}

	/**
	 * POST passkeys/options.
	 *
	 * @since 1.1.0
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function creation_options( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->answer( $this->engine->creation_options( $this->owner( $request ) ) );
	}

	/**
	 * POST passkeys.
	 *
	 * @since 1.1.0
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function add( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$passkey = $this->engine->register( $this->owner( $request ), (array) $request->get_param( 'credential' ), (string) $request->get_param( 'name' ) );

		return is_wp_error( $passkey ) ? $passkey : new WP_REST_Response( $this->shape( $passkey ), 201 );
	}

	/**
	 * PATCH passkeys/{id}.
	 *
	 * @since 1.1.0
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function rename( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$passkey = $this->engine->rename( $this->owner( $request ), (int) $request->get_param( 'id' ), (string) $request->get_param( 'name' ) );

		return is_wp_error( $passkey ) ? $passkey : new WP_REST_Response( $this->shape( $passkey ) );
	}

	/**
	 * DELETE passkeys/{id}.
	 *
	 * @since 1.1.0
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function remove( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$passkey = $this->engine->remove( $this->owner( $request ), (int) $request->get_param( 'id' ) );

		return is_wp_error( $passkey )
			? $passkey
			: new WP_REST_Response(
				array(
					'deleted'  => true,
					'previous' => $this->shape( $passkey ),
				)
			);
	}

	/**
	 * A passkey as the routes answer with it.
	 *
	 * @since 1.1.0
	 *
	 * @param Passkey $passkey The passkey.
	 *
	 * @return array<string, mixed>
	 */
	public function shape( Passkey $passkey ): array {
		$shape = $this->callbacks['shape'] ?? null;

		if ( is_callable( $shape ) ) {
			return (array) $shape( $passkey );
		}

		$shown = $passkey->to_array();
		unset( $shown['owner_id'] );

		return $shown;
	}

	/**
	 * The owner the request is signed in as, or 0.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return int
	 */
	private function owner( WP_REST_Request $request ): int {
		return max( 0, (int) ( $this->callbacks['owner'] )( $request ) );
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
	 * @param string               $path     Under the base.
	 * @param string               $methods  HTTP methods.
	 * @param string               $callback The handler, a method here.
	 * @param string               $action   What guard is told.
	 * @param bool                 $owned    Whether it needs an owner signed in.
	 * @param array<string, mixed> $args     Arguments.
	 *
	 * @return void
	 */
	private function route( string $path, string $methods, string $callback, string $action, bool $owned, array $args = array() ): void {
		register_rest_route(
			$this->namespace,
			'/' . ( '' !== $this->base ? trim( $this->base, '/' ) . '/' : '' ) . $path,
			array(
				'methods'             => $methods,
				'callback'            => array( $this, $callback ),
				'permission_callback' => fn( WP_REST_Request $request ): true|WP_Error => $this->permitted( $request, $action, $owned ),
				'args'                => $args,
			)
		);
	}
}
