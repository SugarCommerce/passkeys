<?php
/**
 * A site to register and sign in against.
 *
 * @package SugarCommerce\Passkeys
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Tests\Support;

use SugarCommerce\Passkeys\Ceremony\Authentication;
use SugarCommerce\Passkeys\Ceremony\Expected;
use SugarCommerce\Passkeys\Ceremony\Registration;
use SugarCommerce\Passkeys\Failure;
use SugarCommerce\Passkeys\Models\Assertion;
use SugarCommerce\Passkeys\Models\NewPasskey;
use SugarCommerce\Passkeys\Models\StoredPasskey;
use SugarCommerce\Passkeys\Protocol\Credential;
use SugarCommerce\Passkeys\Reason;
use SugarCommerce\Passkeys\RelyingParty;

/**
 * `example.com`, a challenge, and the two ceremonies run against them, for
 * a test case to use.
 */
trait Site {

	protected const string RP_ID  = 'example.com';
	protected const string ORIGIN = 'https://example.com';

	/** The challenge this ceremony was issued. */
	protected string $challenge;

	/** The user handle of the account. */
	protected string $handle;

	/**
	 * A fresh challenge and account for each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->challenge = random_bytes( 32 );
		$this->handle    = random_bytes( 64 );
	}

	/**
	 * The relying party.
	 *
	 * @return RelyingParty
	 */
	protected function site(): RelyingParty {
		return new RelyingParty( self::RP_ID, 'Example', array( self::ORIGIN ) );
	}

	/**
	 * What the ceremony expects.
	 *
	 * @param bool $verify_user Whether to require user verification.
	 *
	 * @return Expected
	 */
	protected function expected( bool $verify_user = true ): Expected {
		return new Expected( $this->site(), $this->challenge, $verify_user );
	}

	/**
	 * Register a device.
	 *
	 * @param Authenticator        $device The device.
	 * @param array<string, mixed> $tamper Overrides.
	 * @param bool                 $verify Whether to require user verification.
	 *
	 * @return NewPasskey
	 */
	protected function register( Authenticator $device, array $tamper = array(), bool $verify = true ): NewPasskey {
		$posted = $device->register( self::RP_ID, self::ORIGIN, $this->challenge, $this->handle, $tamper );

		return Registration::verify( Credential::from_array( $posted ), $this->expected( $verify ) );
	}

	/**
	 * Sign in with a registered device.
	 *
	 * @param Authenticator        $device  The device.
	 * @param array<string, mixed> $tamper  Overrides.
	 * @param StoredPasskey|null   $stored  What the site stored; the device's own by default.
	 * @param string[]             $allowed Credential IDs offered.
	 * @param bool                 $verify  Whether to require user verification.
	 *
	 * @return Assertion
	 */
	protected function sign_in( Authenticator $device, array $tamper = array(), ?StoredPasskey $stored = null, array $allowed = array(), bool $verify = true ): Assertion {
		$posted = $device->sign_in( self::RP_ID, self::ORIGIN, $this->challenge, $tamper );

		return Authentication::verify( Credential::from_array( $posted ), $this->expected( $verify ), $stored ?? $device->stored(), $allowed );
	}

	/**
	 * Assert that something fails for a reason.
	 *
	 * @param Reason   $reason The reason.
	 * @param callable $run    What should fail.
	 *
	 * @return void
	 */
	protected function assertFails( Reason $reason, callable $run ): void {
		try {
			$run();
		} catch ( Failure $failure ) {
			$this->assertSame( $reason, $failure->reason, $failure->getMessage() );

			return;
		}

		$this->fail( "Expected a Failure for {$reason->value}; nothing was thrown." );
	}
}
