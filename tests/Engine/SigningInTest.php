<?php
/**
 * The engine: signing in.
 *
 * @package SugarCommerce\Passkeys
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Tests\Engine;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Passkeys\Cose\Algorithm;
use SugarCommerce\Passkeys\Models\SignIn;
use SugarCommerce\Passkeys\Protocol\AuthenticatorData as Data;
use SugarCommerce\Passkeys\Tests\Support\Authenticator;
use WP_Error;

/**
 * Any of the site's passkeys signs in its own account, once per
 * challenge, and the session it makes is core's.
 */
final class SigningInTest extends TestCase {

	use Engine;

	/**
	 * A passkey signs in its account.
	 *
	 * @return void
	 */
	public function test_a_passkey_signs_in_its_account(): void {
		$device = new Authenticator( Algorithm::EdDSA, false, true );
		$this->add( ts_user( 7, true ), $device );
		$GLOBALS['ts_current'] = 0;

		$sign_in = $this->sign_in( $device );

		$this->assertInstanceOf( SignIn::class, $sign_in );
		$this->assertSame( 7, $sign_in->user->ID );
		$this->assertSame( 1, $sign_in->passkey->sign_count );
		$this->assertNotSame( '', $sign_in->passkey->last_used_at );
		$this->assertTrue( $sign_in->verified );
	}

	/**
	 * Request options offer any passkey verified.
	 *
	 * @return void
	 */
	public function test_request_options_offer_any_passkey_verified(): void {
		$options = $this->passkeys->request_options();

		$this->assertSame( array(), $options['allowCredentials'] );
		$this->assertSame( 'required', $options['userVerification'] );
	}

	/**
	 * A response cannot be replayed.
	 *
	 * @return void
	 */
	public function test_a_response_cannot_be_replayed(): void {
		$device = $this->registered( 1 );
		$posted = $device->sign_in( 'example.com', 'https://example.com', $this->challenge( $this->passkeys->request_options() ) );

		$this->assertInstanceOf( SignIn::class, $this->passkeys->authenticate( $posted ) );
		$this->assertError( 'test_passkey_wrong_challenge', $this->passkeys->authenticate( $posted ) );
	}

	/**
	 * A passkey nobody registered is refused like any other.
	 *
	 * @return void
	 */
	public function test_a_passkey_nobody_registered_is_refused_like_any_other(): void {
		$this->assertError( 'test_passkey_wrong_credential', $this->sign_in( new Authenticator() ) );
	}

	/**
	 * A deleted account cannot sign in.
	 *
	 * @return void
	 */
	public function test_a_deleted_account_cannot_sign_in(): void {
		$device = $this->registered( 1 );
		unset( $GLOBALS['ts_users'][1] );

		$this->assertError( 'test_passkey_wrong_credential', $this->sign_in( $device ) );
	}

	/**
	 * Another accounts handle is refused.
	 *
	 * @return void
	 */
	public function test_another_accounts_handle_is_refused(): void {
		$device = $this->registered( 1 );
		$this->registered( 2 );

		$this->assertError( 'test_passkey_wrong_user', $this->sign_in( $device, array( 'user_handle' => random_bytes( 64 ) ) ) );
	}

	/**
	 * A whole sign in needs the user verified.
	 *
	 * @return void
	 */
	public function test_a_whole_sign_in_needs_the_user_verified(): void {
		$this->assertError( 'test_passkey_not_verified', $this->sign_in( $this->registered( 1 ), array( 'flags' => Data::USER_PRESENT ) ) );
	}

	/**
	 * A second step offers only the accounts passkeys and waives verification.
	 *
	 * @return void
	 */
	public function test_a_second_step_offers_only_the_accounts_passkeys_and_waives_verification(): void {
		$device  = $this->registered( 1 );
		$user    = ts_user( 1 );
		$options = $this->passkeys->request_options( $user );

		$this->assertCount( 1, $options['allowCredentials'] );
		$this->assertSame( 'preferred', $options['userVerification'] );

		$sign_in = $this->sign_in( $device, array( 'flags' => Data::USER_PRESENT ), $user );

		$this->assertInstanceOf( SignIn::class, $sign_in );
		$this->assertFalse( $sign_in->verified );
	}

	/**
	 * A second step refuses another accounts passkey.
	 *
	 * @return void
	 */
	public function test_a_second_step_refuses_another_accounts_passkey(): void {
		$this->registered( 1 );
		$other = $this->registered( 2 );

		$this->assertError( 'test_passkey_wrong_credential', $this->sign_in( $other, array(), ts_user( 1 ) ) );
	}

	/**
	 * A second step challenge is not a whole sign in.
	 *
	 * @return void
	 */
	public function test_a_second_step_challenge_is_not_a_whole_sign_in(): void {
		$device = $this->registered( 1 );
		$posted = $device->sign_in( 'example.com', 'https://example.com', $this->challenge( $this->passkeys->request_options( ts_user( 1 ) ) ) );

		$this->assertError( 'test_passkey_wrong_challenge', $this->passkeys->authenticate( $posted ) );
	}

	/**
	 * A site without HTTPS refuses every ceremony plainly.
	 *
	 * @return void
	 */
	public function test_a_site_without_https_refuses_every_ceremony_plainly(): void {
		$engine = $this->engine( array( 'site' => static fn() => \SugarCommerce\Passkeys\RelyingParty::from_url( 'http://example.com', 'Example' ) ) );

		$this->assertFalse( $engine->available() );
		$this->assertError( 'test_passkey_insecure', $engine->request_options() );
		$this->assertError( 'test_passkey_insecure', $engine->authenticate( array() ) );
		$this->assertError( 'test_passkey_insecure', $engine->creation_options( ts_user( 1, true ) ) );
	}

	/**
	 * The limit refuses before any work.
	 *
	 * @return void
	 */
	public function test_the_limit_refuses_before_any_work(): void {
		$engine = $this->engine( array( 'limit' => static fn( string $action ): WP_Error => new WP_Error( 'too_many', $action ) ) );

		$this->assertSame( 'options', $engine->request_options()->get_error_message() );
		$this->assertSame( 'sign_in', $engine->authenticate( array() )->get_error_message() );
	}

	/**
	 * Log in makes a session marked with the passkey.
	 *
	 * @return void
	 */
	public function test_log_in_makes_a_session_marked_with_the_passkey(): void {
		$sign_in = $this->sign_in( $this->registered( 3 ) );
		$GLOBALS['ts_current'] = 0;

		$this->passkeys->log_in( $sign_in, true );

		$this->assertSame( 3, $GLOBALS['ts_cookie']['user'] );
		$this->assertTrue( $GLOBALS['ts_cookie']['remember'] );
		$this->assertSame( $sign_in->passkey->id, $GLOBALS['ts_cookie']['session']['passkey'] );
		$this->assertSame( 3, get_current_user_id() );
		$this->assertSame( array( array( 'user3', $sign_in->user ) ), ts_fired( 'wp_login' ) );
		$this->assertCount( 1, ts_fired( 'test_passkey_signed_in' ) );
		$this->assertSame( array(), $GLOBALS['ts_hooks']['attach_session_information'] );
	}

	/**
	 * Two factor asks for nothing more after a verified passkey.
	 *
	 * @return void
	 */
	public function test_two_factor_asks_for_nothing_more_after_a_verified_passkey(): void {
		$sign_in = $this->sign_in( $this->registered( 3 ) );
		$heard   = null;

		add_action(
			'wp_login',
			static function () use ( &$heard ): void {
				$heard = apply_filters( 'two_factor_enabled_providers_for_user', array( 'Two_Factor_Totp' ), 3 );
			}
		);

		$this->passkeys->log_in( $sign_in );

		$this->assertSame( array(), $heard );
		$this->assertSame( array( 'x' ), apply_filters( 'two_factor_enabled_providers_for_user', array( 'x' ), 3 ) );
	}

	/**
	 * Two factor is left alone after an unverified second step.
	 *
	 * @return void
	 */
	public function test_two_factor_is_left_alone_after_an_unverified_second_step(): void {
		$device  = $this->registered( 1 );
		$sign_in = $this->sign_in( $device, array( 'flags' => Data::USER_PRESENT ), ts_user( 1 ) );
		$heard   = null;

		add_action(
			'wp_login',
			static function () use ( &$heard ): void {
				$heard = apply_filters( 'two_factor_enabled_providers_for_user', array( 'Two_Factor_Totp' ), 1 );
			}
		);

		$this->passkeys->log_in( $sign_in );

		$this->assertSame( array( 'Two_Factor_Totp' ), $heard );
	}

	/**
	 * A device registered to an account, then signed out.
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
	 * Assert a WP_Error with a code.
	 *
	 * @param string $code  The code.
	 * @param mixed  $thing What came back.
	 *
	 * @return void
	 */
	private function assertError( string $code, mixed $thing ): void {
		$this->assertInstanceOf( WP_Error::class, $thing );
		$this->assertSame( $code, $thing->get_error_code() );
	}
}
