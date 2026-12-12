<?php
/**
 * Account blocks other plugins keep on the login form's own check.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys;

use WP_Error;
use WP_User;

/**
 * WordPress asks whether an account may sign in on `wp_authenticate_user`,
 * and a passkey sign-in asks there too. Some plugins answer on
 * `authenticate` instead: the filter the login form's own checks run on,
 * beside captchas and second steps that have nothing to check on a passkey
 * and would refuse every one. So that filter is never run whole.
 *
 * The handlers named here are asked on their own. Each reads the account
 * and nothing else -- no form field, no password -- and is asked only
 * while its plugin has it hooked, so the plugin's settings are respected
 * and its own words are what the person reads:
 *
 *  - Ultimate Member: an account disabled, rejected, or awaiting review
 *    or its email confirmation.
 *  - WP-Members: an account not activated or deactivated, or one whose
 *    email address is not confirmed.
 *  - All-In-One Security: an account awaiting approval.
 *
 * A site adds another plugin's handler by name through the engine's
 * `{context}_passkey_account_checks` filter.
 *
 *     $verdict = AccountBlocks::ask( $user );   // the account, or the WP_Error keeping it out
 *
 * @since 1.0.0
 */
final class AccountBlocks {

	/**
	 * The `authenticate` handlers that are about an account's standing: a
	 * function's name, or `Class::method` for a method on that class or
	 * one that extends it.
	 *
	 * @var string[]
	 * @since 1.0.0
	 */
	public const HANDLERS = array(
		'um_wp_form_errors_hook_logincheck',
		'WP_Members_User::check_activated',
		'WP_Members_Validation_Link::check_validated',
		'AIOWPSecurity_User_Login::check_manual_registration_approval',
	);

	/**
	 * Ask the named handlers that are hooked whether an account may sign in.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User  $user     The account.
	 * @param string[] $handlers The handlers to ask.
	 *
	 * @return WP_User|WP_Error The account, or the first refusal.
	 */
	public static function ask( WP_User $user, array $handlers = self::HANDLERS ): WP_User|WP_Error {
		// As the login form hands them over: the account, its login, and no password.
		$given = array( $user, $user->user_login, '' );

		foreach ( self::hooked( $handlers ) as $callback ) {
			$answer = call_user_func_array( $callback['function'], array_slice( $given, 0, max( 1, (int) ( $callback['accepted_args'] ?? 1 ) ) ) );

			if ( $answer instanceof WP_Error ) {
				return $answer;
			}
		}

		return $user;
	}

	/**
	 * The named handlers hooked to `authenticate` now, in the order
	 * WordPress would run them.
	 *
	 * @param string[] $handlers The handlers to look for.
	 *
	 * @return array<int, array{function: callable, accepted_args?: int}>
	 */
	private static function hooked( array $handlers ): array {
		global $wp_filter;

		$priorities = (array) ( $wp_filter['authenticate']->callbacks ?? array() );
		$found      = array();

		ksort( $priorities, SORT_NUMERIC );

		foreach ( $priorities as $callbacks ) {
			foreach ( (array) $callbacks as $callback ) {
				if ( is_array( $callback ) && is_callable( $callback['function'] ?? null ) && self::named( $callback['function'], $handlers ) ) {
					$found[] = $callback;
				}
			}
		}

		return $found;
	}

	/**
	 * Whether a callback is one of the named handlers.
	 *
	 * @param mixed    $callback A hooked callback.
	 * @param string[] $handlers The names.
	 *
	 * @return bool
	 */
	private static function named( mixed $callback, array $handlers ): bool {
		foreach ( $handlers as $handler ) {
			if ( ! is_string( $handler ) || '' === $handler ) {
				continue;
			}

			if ( is_string( $callback ) ) {
				if ( ltrim( $callback, '\\' ) === $handler ) {
					return true;
				}

				continue;
			}

			[ $class, $method ] = array_pad( explode( '::', $handler, 2 ), 2, '' );

			if ( is_array( $callback ) && '' !== $method && ( $callback[1] ?? null ) === $method && is_a( $callback[0] ?? null, $class, true ) ) {
				return true;
			}
		}

		return false;
	}
}
