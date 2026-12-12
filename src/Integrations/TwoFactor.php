<?php
/**
 * Passkeys in the Two Factor plugin.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Integrations;

use SugarCommerce\Passkeys\Integrations\TwoFactor\Provider;
use SugarCommerce\Passkeys\Passkeys;
use WP_User;

/**
 * Offers a passkey as a second step in the Two Factor plugin
 * (wordpress.org/plugins/two-factor), beside its codes and emails.
 *
 * The other direction needs nothing here: a whole sign-in with a passkey
 * that verified its user already skips Two Factor's step (Sessions::log_in).
 * So an account with a second step is never invited to make its passkey
 * from an emailed link, which would be a way round the step (invitable()).
 *
 * Nothing happens unless Two Factor is active: it is the one that asks for
 * the provider, through its `two_factor_providers` filter.
 *
 * @since 1.0.0
 */
final class TwoFactor {

	/**
	 * @param Passkeys $passkeys The engine.
	 */
	public function __construct( private readonly Passkeys $passkeys ) {}

	/**
	 * Hook in.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function hooks(): void {
		add_filter( 'two_factor_providers', array( $this, 'providers' ) );
		add_filter( 'two_factor_provider_classname_' . $this->key(), array( $this, 'class_name' ) );
		add_filter( $this->passkeys->context() . '_passkey_invitable', array( $this, 'invitable' ), 10, 2 );
	}

	/**
	 * An account that signs in with a second step is not invited to make a
	 * passkey from an emailed link (Passkeys::invitable()): the link would
	 * be a way round the step.
	 *
	 * @since 1.0.0
	 *
	 * @param bool  $invitable What was decided so far.
	 * @param mixed $user      The account.
	 *
	 * @return bool
	 */
	public function invitable( mixed $invitable, mixed $user ): bool {
		if ( ! $user instanceof WP_User || ! class_exists( 'Two_Factor_Core' ) ) {
			return (bool) $invitable;
		}

		return (bool) $invitable && ! \Two_Factor_Core::is_user_using_two_factor( $user->ID );
	}

	/**
	 * The key Two Factor knows the provider by, and saves in each account's
	 * enabled list: the plugin's prefix, so two plugins bundling this never
	 * answer for each other's passkeys. Not the class name Two Factor would
	 * use by default -- a namespaced name loses its backslashes on its way
	 * into user meta, and the saved choice would never match again.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function key(): string {
		return $this->passkeys->context() . '_passkey';
	}

	/**
	 * Add the passkey provider, with no file: the autoloader has it.
	 *
	 * Two Factor builds each provider with no arguments, so the engine and
	 * key are handed over before it asks.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, string> $providers Class name => file.
	 *
	 * @return array<string, string>
	 */
	public function providers( mixed $providers ): array {
		$providers = is_array( $providers ) ? $providers : array();

		if ( ! class_exists( 'Two_Factor_Provider' ) ) {
			return $providers;
		}

		Provider::use( $this->passkeys, $this->key() );

		$providers[ $this->key() ] = '';

		return $providers;
	}

	/**
	 * The class behind the key.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function class_name(): string {
		return Provider::class;
	}
}
