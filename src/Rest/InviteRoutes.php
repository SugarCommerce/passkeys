<?php
/**
 * The routes a passkey invite uses.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Rest;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Open to anyone, as the key in the link is the check (Passkeys::invited()):
 *
 *     POST   invite/options   { login, key }                     -> creation options
 *     POST   invite           { login, key, credential, name }   -> the passkey; signed in
 *
 * @since 1.0.0
 */
trait InviteRoutes {

	/**
	 * Register them.
	 *
	 * @return void
	 */
	private function invite_routes(): void {
		$invite = array(
			'login' => array(
				'type'     => 'string',
				'required' => true,
			),
			'key'   => array(
				'type'     => 'string',
				'required' => true,
			),
		);

		$this->route( 'invite/options', WP_REST_Server::CREATABLE, array( $this, 'invite_options' ), '__return_true', $invite );
		$this->route(
			'invite',
			WP_REST_Server::CREATABLE,
			array( $this, 'accept_invite' ),
			'__return_true',
			$invite + array(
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
	}

	/**
	 * POST invite/options: what the browser needs to make an invited account's passkey.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function invite_options( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->answer( $this->passkeys->invite_options( (string) $request->get_param( 'login' ), (string) $request->get_param( 'key' ) ) );
	}

	/**
	 * POST invite: the invited account's passkey kept, and them signed in.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function accept_invite( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$passkey = $this->passkeys->accept_invite(
			(string) $request->get_param( 'login' ),
			(string) $request->get_param( 'key' ),
			(array) $request->get_param( 'credential' ),
			(string) $request->get_param( 'name' )
		);

		if ( is_wp_error( $passkey ) ) {
			return $passkey;
		}

		return new WP_REST_Response(
			array(
				'passkey'     => $passkey->to_array(),
				/** This filter is documented in wp-login.php */
				'redirect_to' => wp_validate_redirect( (string) apply_filters( 'login_redirect', admin_url( 'profile.php#passkeys' ), '', get_userdata( $passkey->owner_id ) ), admin_url() ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's own hook, as wp-login.php applies it.
			),
			201
		);
	}
}
