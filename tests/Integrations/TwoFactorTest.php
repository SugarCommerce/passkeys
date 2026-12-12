<?php
/**
 * A passkey as Two Factor's second step.
 *
 * @package SugarCommerce\Passkeys\Tests
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Tests\Integrations;

require_once dirname( __DIR__ ) . '/Support/two-factor.php';

use PHPUnit\Framework\TestCase;
use SugarCommerce\Passkeys\Integrations\TwoFactor;
use SugarCommerce\Passkeys\Integrations\TwoFactor\Provider;
use SugarCommerce\Passkeys\Protocol\AuthenticatorData as Data;
use SugarCommerce\Passkeys\Tests\Engine\Engine;
use SugarCommerce\Passkeys\Tests\Support\Authenticator;

/**
 * The provider answers only for an account's own passkeys, through Two
 * Factor's form.
 */
final class TwoFactorTest extends TestCase {

	use Engine;

	/**
	 * The provider, handed this test's engine.
	 *
	 * @return Provider
	 */
	private function provider(): Provider {
		( new TwoFactor( $this->passkeys ) )->providers( array() );

		return Provider::get_instance();
	}

	/**
	 * A device registered to an account, and the request options Two
	 * Factor's page would carry for it.
	 *
	 * @param int $user_id The account.
	 *
	 * @return Authenticator
	 */
	private function registered( int $user_id ): Authenticator {
		$device = new Authenticator();
		$this->add( ts_user( $user_id, true ), $device );
		$GLOBALS['ts_current'] = 0;

		return $device;
	}

	/**
	 * Post what the page's script would, for an account.
	 *
	 * @param Authenticator        $device The device.
	 * @param int                  $user_id The account the page is for.
	 * @param array<string, mixed> $tamper Overrides for the device.
	 *
	 * @return void
	 */
	private function post( Authenticator $device, int $user_id, array $tamper = array() ): void {
		$options = $this->passkeys->request_options( ts_user( $user_id ) );
		$posted  = $device->sign_in( 'example.com', 'https://example.com', $this->challenge( $options ), $tamper );

		$_POST[ Provider::FIELD ] = addslashes( (string) json_encode( $posted ) );
	}

	/**
	 * Clean up.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $_POST[ Provider::FIELD ] );
		parent::tearDown();
	}

	/**
	 * It is offered under a key that survives user meta.
	 *
	 * @return void
	 */
	public function test_it_is_offered_under_a_key_that_survives_user_meta(): void {
		$integration = new TwoFactor( $this->passkeys );
		$integration->hooks();
		$providers = $integration->providers( array( 'Two_Factor_Totp' => '/path' ) );

		// update_user_meta() unslashes, so a namespaced class name would not.
		$this->assertSame( array( 'Two_Factor_Totp', 'test_passkey' ), array_keys( $providers ) );
		$this->assertSame( Provider::class, apply_filters( 'two_factor_provider_classname_test_passkey', 'test_passkey', '' ) );
		$this->assertSame( 'test_passkey', Provider::get_instance()->get_key() );
	}

	/**
	 * It is available only to an account with a passkey.
	 *
	 * @return void
	 */
	public function test_it_is_available_only_to_an_account_with_a_passkey(): void {
		$this->registered( 1 );

		$this->assertTrue( $this->provider()->is_available_for_user( ts_user( 1 ) ) );
		$this->assertFalse( $this->provider()->is_available_for_user( ts_user( 2 ) ) );
	}

	/**
	 * It stands down where passkeys cannot work.
	 *
	 * @return void
	 */
	public function test_it_stands_down_where_passkeys_cannot_work(): void {
		$this->registered( 1 );
		$this->assertTrue( $this->provider()->is_available_for_user( ts_user( 1 ) ) );

		// The same passkeys, on a site that has moved off HTTPS.
		$this->passkeys = new \SugarCommerce\Passkeys\Passkeys( 'test', $this->passkeys->store(), array( 'site' => static fn() => \SugarCommerce\Passkeys\RelyingParty::from_url( 'http://example.com', 'Example' ) ) );

		$this->assertFalse( $this->provider()->is_available_for_user( ts_user( 1 ) ) );
	}

	/**
	 * The accounts passkey passes without verifying the person.
	 *
	 * @return void
	 */
	public function test_the_accounts_passkey_passes_without_verifying_the_person(): void {
		$device = $this->registered( 1 );
		$this->post( $device, 1, array( 'flags' => Data::USER_PRESENT ) );

		$this->assertTrue( $this->provider()->validate_authentication( ts_user( 1 ) ) );
	}

	/**
	 * Another accounts passkey does not.
	 *
	 * @return void
	 */
	public function test_another_accounts_passkey_does_not(): void {
		$this->registered( 1 );
		$other = $this->registered( 2 );
		$this->post( $other, 1 );

		$this->assertFalse( $this->provider()->validate_authentication( ts_user( 1 ) ) );
	}

	/**
	 * An answer counts once.
	 *
	 * @return void
	 */
	public function test_an_answer_counts_once(): void {
		$device = $this->registered( 1 );
		$this->post( $device, 1 );

		$this->assertTrue( $this->provider()->validate_authentication( ts_user( 1 ) ) );
		$this->assertFalse( $this->provider()->validate_authentication( ts_user( 1 ) ) );
	}

	/**
	 * Nothing posted is a failure.
	 *
	 * @return void
	 */
	public function test_nothing_posted_is_a_failure(): void {
		$this->registered( 1 );

		$this->assertFalse( $this->provider()->validate_authentication( ts_user( 1 ) ) );
	}
}
