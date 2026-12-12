<?php
/**
 * An engine over a memory store, and the browser's side of its ceremonies.
 *
 * @package SugarCommerce\Passkeys
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Tests\Engine;

use SugarCommerce\Passkeys\Models\Passkey;
use SugarCommerce\Passkeys\Passkeys;
use SugarCommerce\Passkeys\Stores\Memory;
use SugarCommerce\Passkeys\Tests\Support\Authenticator;
use SugarCommerce\Security\Base64Url;
use WP_Error;
use WP_User;

/**
 * For engine tests: `test` is the context, `https://example.com` the site.
 */
trait Engine {

	/** The engine under test. */
	protected Passkeys $passkeys;

	/**
	 * A clean WordPress and a fresh engine for each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		ts_reset();
		$this->passkeys = $this->engine();
	}

	/**
	 * An engine over a fresh memory store.
	 *
	 * @param array<string, mixed> $settings Settings.
	 *
	 * @return Passkeys
	 */
	protected function engine( array $settings = array() ): Passkeys {
		return new Passkeys( 'test', new Memory(), $settings );
	}

	/**
	 * Add a device to an account the way the browser would.
	 *
	 * @param WP_User              $user   The account, signed in.
	 * @param Authenticator        $device The device.
	 * @param string               $name   The name typed.
	 * @param array<string, mixed> $tamper Overrides for the device.
	 *
	 * @return Passkey|WP_Error
	 */
	protected function add( WP_User $user, Authenticator $device, string $name = '', array $tamper = array() ): Passkey|WP_Error {
		$options = $this->passkeys->creation_options( $user );
		$posted  = $device->register( 'example.com', 'https://example.com', $this->challenge( $options ), $this->handle( $options ), $tamper );

		return $this->passkeys->register( $user, $posted, $name );
	}

	/**
	 * Sign in with a device the way the login form would.
	 *
	 * @param Authenticator        $device The device.
	 * @param array<string, mixed> $tamper Overrides for the device.
	 * @param WP_User|null         $user   For a second step, the account.
	 *
	 * @return \SugarCommerce\Passkeys\Models\SignIn|WP_Error
	 */
	protected function sign_in( Authenticator $device, array $tamper = array(), ?WP_User $user = null ): \SugarCommerce\Passkeys\Models\SignIn|WP_Error {
		$options = $this->passkeys->request_options( $user );

		return $this->passkeys->authenticate( $device->sign_in( 'example.com', 'https://example.com', $this->challenge( $options ), $tamper ), $user );
	}

	/**
	 * The challenge in some options, raw.
	 *
	 * @param array<string, mixed> $options The options.
	 *
	 * @return string
	 */
	protected function challenge( array $options ): string {
		return (string) Base64Url::decode( $options['challenge'] );
	}

	/**
	 * The user handle in creation options, raw.
	 *
	 * @param array<string, mixed> $options The options.
	 *
	 * @return string
	 */
	protected function handle( array $options ): string {
		return (string) Base64Url::decode( $options['user']['id'] );
	}
}
