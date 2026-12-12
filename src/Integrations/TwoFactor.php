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

/**
 * Offers a passkey as a second step in the Two Factor plugin
 * (wordpress.org/plugins/two-factor), beside its codes and emails.
 *
 * The other direction needs nothing here: a whole sign-in with a passkey
 * that verified its user already skips Two Factor's step (Sessions::log_in).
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
	}

	/**
	 * Add the passkey provider.
	 *
	 * Two Factor keys providers by class name and builds each with no
	 * arguments, so the engine is handed over before it asks. Its key is
	 * this copy's own class name -- prefixed in each plugin that bundles the
	 * library -- so two plugins never answer for each other's passkeys.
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

		Provider::use( $this->passkeys );

		$providers[ Provider::class ] = '';

		return $providers;
	}
}
