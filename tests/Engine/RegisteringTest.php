<?php
/**
 * The engine: adding a passkey.
 *
 * @package SugarCommerce\Passkeys
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Tests\Engine;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Passkeys\Models\Passkey;
use SugarCommerce\Passkeys\Tests\Support\Authenticator;
use SugarCommerce\Security\Base64Url;
use WP_Error;

/**
 * Only the owner, only recently signed in, only with a challenge issued to
 * them, only once.
 */
final class RegisteringTest extends TestCase {

	use Engine;

	/**
	 * The owner adds a passkey.
	 *
	 * @return void
	 */
	public function test_the_owner_adds_a_passkey(): void {
		$user    = ts_user( 1, true );
		$passkey = $this->add( $user, new Authenticator(), 'MacBook' );

		$this->assertInstanceOf( Passkey::class, $passkey );
		$this->assertSame( 1, $passkey->owner_id );
		$this->assertSame( 'MacBook', $passkey->name );
		$this->assertSame( array( $passkey ), $this->passkeys->for_user( 1 ) );
		$this->assertCount( 1, ts_fired( 'test_passkey_registered' ) );
	}

	/**
	 * Creation options name the account and exclude its passkeys.
	 *
	 * @return void
	 */
	public function test_creation_options_name_the_account_and_exclude_its_passkeys(): void {
		$user   = ts_user( 1, true );
		$device = new Authenticator();
		$this->add( $user, $device );

		$options = $this->passkeys->creation_options( $user );

		$this->assertSame( 'user1', $options['user']['name'] );
		$this->assertSame( 'User 1', $options['user']['displayName'] );
		$this->assertCount( 1, $options['excludeCredentials'] );
	}

	/**
	 * The user handle is random and kept.
	 *
	 * @return void
	 */
	public function test_the_user_handle_is_random_and_kept(): void {
		$user  = ts_user( 1, true );
		$first = $this->passkeys->creation_options( $user )['user']['id'];

		$this->assertSame( $first, $this->passkeys->creation_options( $user )['user']['id'] );
		$this->assertSame( 86, strlen( $first ) );
		$this->assertNotSame( $first, $this->passkeys->creation_options( ts_user( 2, true ) )['user']['id'] );
	}

	/**
	 * Two requests making an account's first handle at once go on with the
	 * same one: the one kept, not the one each made.
	 *
	 * @return void
	 */
	public function test_a_handle_made_at_the_same_moment_elsewhere_is_the_one_used(): void {
		$user  = ts_user( 1, true );
		$other = Base64Url::encode( random_bytes( 64 ) );

		// The other request's handle is kept already, but this one looked a moment before.
		$GLOBALS['ts_meta'][1]['test_passkey_handle'] = array( $other );

		$stale = static function ( $value, $id, $key ) use ( &$stale ) {
			if ( 'test_passkey_handle' !== $key ) {
				return $value;
			}

			remove_filter( 'get_user_metadata', $stale );

			return '';
		};

		add_filter( 'get_user_metadata', $stale, 10, 3 );

		$this->assertSame( $other, $this->passkeys->creation_options( $user )['user']['id'] );
		$this->assertSame( array( $other ), $GLOBALS['ts_meta'][1]['test_passkey_handle'], 'And the one kept is left alone.' );
	}

	/**
	 * An account holds no more passkeys than its list shows whole.
	 *
	 * @return void
	 */
	public function test_an_account_holds_no_more_than_the_limit(): void {
		$this->passkeys = $this->engine( array( 'per_account' => 2 ) );
		$user           = ts_user( 1, true );

		$this->add( $user, new Authenticator() );
		$this->add( $user, new Authenticator() );

		// The browser is not even asked, and one posted all the same is not read.
		$this->assertError( 'test_passkey_too_many', $this->passkeys->creation_options( $user ) );
		$this->assertError( 'test_passkey_too_many', $this->passkeys->register( $user, array() ) );
		$this->assertCount( 2, $this->passkeys->for_user( 1 ) );
	}

	/**
	 * By default the limit is 20.
	 *
	 * @return void
	 */
	public function test_the_limit_is_twenty_by_default(): void {
		$user = ts_user( 1, true );

		for ( $i = 0; $i < 20; $i++ ) {
			$this->assertNotInstanceOf( WP_Error::class, $this->add( $user, new Authenticator() ) );
		}

		$this->assertError( 'test_passkey_too_many', $this->passkeys->creation_options( $user ) );
	}

	/**
	 * A name is cleaned and cut.
	 *
	 * @return void
	 */
	public function test_a_name_is_cleaned_and_cut(): void {
		$passkey = $this->add( ts_user( 1, true ), new Authenticator(), "  <b>Work</b>\nlaptop " . str_repeat( 'x', 200 ) );

		$this->assertStringStartsWith( 'Work laptop xxx', $passkey->name );
		$this->assertSame( 100, mb_strlen( $passkey->name ) );
	}

	/**
	 * No name falls back to passkey.
	 *
	 * @return void
	 */
	public function test_no_name_falls_back_to_passkey(): void {
		$this->assertSame( 'Passkey', $this->add( ts_user( 1, true ), new Authenticator() )->name );
	}

	/**
	 * Nobody adds a passkey to someone elses account.
	 *
	 * @return void
	 */
	public function test_nobody_adds_a_passkey_to_someone_elses_account(): void {
		$owner = ts_user( 1 );
		ts_user( 2, true );

		$this->assertError( 'test_passkey_not_owner', $this->passkeys->creation_options( $owner ) );
	}

	/**
	 * A stale session must sign in again.
	 *
	 * @return void
	 */
	public function test_a_stale_session_must_sign_in_again(): void {
		$user                  = ts_user( 1, true );
		$GLOBALS['ts_session'] = array( 'login' => time() - 601 );

		$this->assertError( 'test_passkey_reauth', $this->passkeys->creation_options( $user ) );
	}

	/**
	 * The recent check can be turned off.
	 *
	 * @return void
	 */
	public function test_the_recent_check_can_be_turned_off(): void {
		$user                  = ts_user( 1, true );
		$GLOBALS['ts_session'] = array( 'login' => time() - 86400 );

		$this->assertIsArray( $this->engine( array( 'recent' => 0 ) )->creation_options( $user ) );
	}

	/**
	 * The same passkey twice is refused.
	 *
	 * @return void
	 */
	public function test_the_same_passkey_twice_is_refused(): void {
		$user   = ts_user( 1, true );
		$device = new Authenticator();
		$this->add( $user, $device );

		$this->assertError( 'test_passkey_exists', $this->add( $user, $device ) );
	}

	/**
	 * A challenge is spent once.
	 *
	 * @return void
	 */
	public function test_a_challenge_is_spent_once(): void {
		$user    = ts_user( 1, true );
		$device  = new Authenticator();
		$options = $this->passkeys->creation_options( $user );
		$posted  = $device->register( 'example.com', 'https://example.com', $this->challenge( $options ), $this->handle( $options ) );

		$this->assertInstanceOf( Passkey::class, $this->passkeys->register( $user, $posted ) );
		$this->assertError( 'test_passkey_wrong_challenge', $this->passkeys->register( $user, $posted ) );
	}

	/**
	 * A challenge is spent even when verification fails.
	 *
	 * @return void
	 */
	public function test_a_challenge_is_spent_even_when_verification_fails(): void {
		$user    = ts_user( 1, true );
		$device  = new Authenticator();
		$options = $this->passkeys->creation_options( $user );
		$bad     = $device->register( 'example.com', 'https://evil.example', $this->challenge( $options ), $this->handle( $options ), array( 'client' => array( 'origin' => 'https://evil.example' ) ) );

		$this->assertError( 'test_passkey_wrong_origin', $this->passkeys->register( $user, $bad ) );
		$this->assertSame( array(), $GLOBALS['ts_transients'] );
	}

	/**
	 * A challenge issued to another account is refused.
	 *
	 * @return void
	 */
	public function test_a_challenge_issued_to_another_account_is_refused(): void {
		$other   = ts_user( 2, true );
		$options = $this->passkeys->creation_options( $other );
		$user    = ts_user( 1, true );
		$posted  = ( new Authenticator() )->register( 'example.com', 'https://example.com', $this->challenge( $options ), $this->handle( $options ) );

		$this->assertError( 'test_passkey_wrong_challenge', $this->passkeys->register( $user, $posted ) );
	}

	/**
	 * A refusal is told to the failed hook.
	 *
	 * @return void
	 */
	public function test_a_refusal_is_told_to_the_failed_hook(): void {
		$user = ts_user( 1, true );
		$this->add( $user, new Authenticator(), '', array( 'flags' => 0x01 ) );

		$failed = ts_fired( 'test_passkey_failed' );

		$this->assertCount( 1, $failed );
		$this->assertSame( 'test_passkey_not_verified', $failed[0][0]->get_error_code() );
		$this->assertSame( 'not_verified', $failed[0][1]->reason->value );
	}

	/**
	 * Garbage is refused not thrown.
	 *
	 * @return void
	 */
	public function test_garbage_is_refused_not_thrown(): void {
		$this->assertError( 'test_passkey_malformed', $this->passkeys->register( ts_user( 1, true ), '{"type":"public-key"}' ) );
		$this->assertError( 'test_passkey_malformed', $this->passkeys->register( ts_user( 1, true ), 'not json' ) );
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
