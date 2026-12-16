<?php
/**
 * Passkeys for an owner type that is not a WordPress account.
 *
 * @package SugarCommerce\Passkeys
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Tests\Owners;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use SugarCommerce\Passkeys\Cose\Algorithm;
use SugarCommerce\Passkeys\Models\Passkey;
use SugarCommerce\Passkeys\Models\SignIn as UserSignIn;
use SugarCommerce\Passkeys\Owners\Engine;
use SugarCommerce\Passkeys\RelyingParty;
use SugarCommerce\Passkeys\Owners\SignIn;
use SugarCommerce\Passkeys\Passkeys;
use SugarCommerce\Passkeys\Stores\Memory;
use SugarCommerce\Passkeys\Tests\Support\Authenticator;
use SugarCommerce\Security\Base64Url;
use WP_Error;

/**
 * A customer's passkey signs in that customer and nothing else: not
 * another customer, not another owner type, not a WordPress account; and
 * a WordPress account's passkey never signs in a customer.
 */
final class EngineTest extends TestCase {

	/** The customers. */
	private Customers $customers;

	/** Their passkeys. */
	private Memory $store;

	/** The engine under test. */
	private Engine $engine;

	/**
	 * A clean WordPress, two customers and a fresh engine.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		ts_reset();
		$this->customers = new Customers();
		$this->store     = new Memory();
		$this->engine    = new Engine( 'test', $this->customers, $this->store );

		$this->customers->add( 1 );
		$this->customers->add( 2 );
	}

	/**
	 * A customer adds a passkey and signs in with it.
	 *
	 * @return void
	 */
	public function test_a_customer_adds_a_passkey_and_signs_in_with_it(): void {
		$device  = new Authenticator( Algorithm::EdDSA, false, true );
		$passkey = $this->add( 1, $device, 'Laptop' );

		$this->assertInstanceOf( Passkey::class, $passkey );
		$this->assertSame( 1, $passkey->owner_id );
		$this->assertSame( 'customer', $passkey->owner );
		$this->assertSame( 'Laptop', $passkey->name );
		$this->assertSame( 64, strlen( $passkey->user_handle ) );
		$this->assertCount( 1, ts_fired( 'test_customer_passkey_registered' ) );

		$sign_in = $this->sign_in( $this->engine, $device );

		$this->assertInstanceOf( SignIn::class, $sign_in );
		$this->assertSame( 'customer', $sign_in->type );
		$this->assertSame( 1, $sign_in->owner_id );
		$this->assertSame( 1, $sign_in->passkey->sign_count );
		$this->assertNotSame( '', $sign_in->passkey->last_used_at );
	}

	/**
	 * Creation options name the customer, require a discoverable passkey
	 * with the user verified, and leave out the ones they have.
	 *
	 * @return void
	 */
	public function test_creation_options_name_the_customer_and_exclude_their_passkeys(): void {
		$device = new Authenticator();
		$this->add( 1, $device );

		$options = $this->engine->creation_options( 1 );

		$this->assertSame( 'customer1@example.com', $options['user']['name'] );
		$this->assertSame( 'customer1@example.com', $options['user']['displayName'] );
		$this->assertSame( 'required', $options['authenticatorSelection']['userVerification'] );
		$this->assertSame( 'required', $options['authenticatorSelection']['residentKey'] );
		$this->assertSame( array( Base64Url::encode( $device->id ) ), array_column( $options['excludeCredentials'], 'id' ) );
	}

	/**
	 * Sign-in options name nobody and need the user verified.
	 *
	 * @return void
	 */
	public function test_sign_in_options_name_nobody_and_need_the_user_verified(): void {
		$options = $this->engine->request_options();

		$this->assertSame( array(), $options['allowCredentials'] );
		$this->assertSame( 'required', $options['userVerification'] );
		$this->assertSame( 'example.com', $options['rpId'] );
	}

	/**
	 * Each customer has a handle of their own, kept, and random.
	 *
	 * @return void
	 */
	public function test_each_customer_has_a_handle_of_their_own(): void {
		$one = $this->handle( $this->engine->creation_options( 1 ) );
		$two = $this->handle( $this->engine->creation_options( 2 ) );

		$this->assertSame( 64, strlen( $one ) );
		$this->assertNotSame( $one, $two );
		$this->assertSame( $one, $this->handle( $this->engine->creation_options( 1 ) ) );
		$this->assertSame( $one, Base64Url::decode( $this->customers->handle( 1 ) ) );
	}

	/**
	 * A passkey answering with another customer's handle is refused: the
	 * handle must be the one it was made with.
	 *
	 * @return void
	 */
	public function test_another_customers_handle_is_refused(): void {
		$device = new Authenticator();
		$this->add( 1, $device );
		$other = $this->handle( $this->engine->creation_options( 2 ) );

		$this->assertError( 'test_passkey_wrong_user', $this->sign_in( $this->engine, $device, array( 'user_handle' => $other ) ) );
	}

	/**
	 * A sign-in with no user handle is refused: a discoverable sign-in has
	 * no other way to say whose it is.
	 *
	 * @return void
	 */
	public function test_a_sign_in_without_a_handle_is_refused(): void {
		$device = new Authenticator();
		$this->add( 1, $device );

		$this->assertError( 'test_passkey_wrong_user', $this->sign_in( $this->engine, $device, array( 'user_handle' => '' ) ) );
	}

	/**
	 * A creation challenge is the customer's it was issued to.
	 *
	 * @return void
	 */
	public function test_a_creation_challenge_is_the_customers_it_was_issued_to(): void {
		$device = new Authenticator();
		$this->engine->creation_options( 2 ); // So customer 2 has a handle of their own.
		$options = $this->engine->creation_options( 1 );
		$posted  = $device->register( 'example.com', 'https://example.com', $this->challenge( $options ), $this->handle( $options ) );

		$this->assertError( 'test_passkey_wrong_challenge', $this->engine->register( 2, $posted ) );
		$this->assertSame( array(), $this->store->for_owner( 2 ) );

		// And spent by trying: the customer it was for cannot use it now.
		$this->assertError( 'test_passkey_wrong_challenge', $this->engine->register( 1, $posted ) );
	}

	/**
	 * A challenge is for its ceremony: a sign-in challenge makes no
	 * passkey, and a creation challenge signs nobody in.
	 *
	 * @return void
	 */
	public function test_a_challenge_is_for_its_ceremony(): void {
		$device = new Authenticator();
		$this->add( 1, $device );

		$get    = $this->challenge( $this->engine->request_options() );
		$posted = ( new Authenticator() )->register( 'example.com', 'https://example.com', $get, random_bytes( 64 ) );
		$this->assertError( 'test_passkey_wrong_challenge', $this->engine->register( 1, $posted ) );

		$create = $this->challenge( $this->engine->creation_options( 1 ) );
		$this->assertError( 'test_passkey_wrong_challenge', $this->engine->authenticate( $device->sign_in( 'example.com', 'https://example.com', $create ) ) );
	}

	/**
	 * A sign-in response is good once.
	 *
	 * @return void
	 */
	public function test_a_response_cannot_be_replayed(): void {
		$device = new Authenticator();
		$this->add( 1, $device );
		$posted = $device->sign_in( 'example.com', 'https://example.com', $this->challenge( $this->engine->request_options() ) );

		$this->assertInstanceOf( SignIn::class, $this->engine->authenticate( $posted ) );
		$this->assertError( 'test_passkey_wrong_challenge', $this->engine->authenticate( $posted ) );
	}

	/**
	 * A removed passkey signs nobody in.
	 *
	 * @return void
	 */
	public function test_a_removed_passkey_is_refused(): void {
		$device  = new Authenticator();
		$passkey = $this->add( 1, $device );

		$this->assertInstanceOf( Passkey::class, $this->engine->remove( 1, $passkey->id ) );
		$this->assertCount( 1, ts_fired( 'test_customer_passkey_removed' ) );
		$this->assertError( 'test_passkey_wrong_credential', $this->sign_in( $this->engine, $device ) );
	}

	/**
	 * A customer blocked, or gone, cannot sign in with their passkey, nor
	 * add one.
	 *
	 * @return void
	 */
	public function test_a_customer_who_may_not_sign_in_is_refused(): void {
		$device = new Authenticator();
		$this->add( 1, $device );
		$this->customers->add( 1, false );

		$this->assertError( 'test_passkey_wrong_credential', $this->sign_in( $this->engine, $device ) );
		$this->assertError( 'test_passkey_not_owner', $this->engine->creation_options( 1 ) );
		$this->assertError( 'test_passkey_not_owner', $this->engine->creation_options( 0 ) );
		$this->assertError( 'test_passkey_not_owner', $this->engine->creation_options( 99 ) );
	}

	/**
	 * A passkey of another owner type never signs in a customer, even kept
	 * in the same store: neither its owner type nor its challenges are
	 * this engine's.
	 *
	 * @return void
	 */
	public function test_another_owner_types_passkey_is_refused(): void {
		$vendors = new Customers( 'vendor' );
		$vendors->add( 1 );
		$other  = new Engine( 'test', $vendors, $this->store );
		$device = new Authenticator();
		$this->add( 1, $device, '', $other );

		$this->assertSame( 'vendor', $this->store->for_owner( 1 )[0]->owner );
		$this->assertError( 'test_passkey_wrong_credential', $this->sign_in( $this->engine, $device ) );

		// A vendor's sign-in challenge is not a customer's.
		$challenge = $this->challenge( $other->request_options() );
		$this->assertError( 'test_passkey_wrong_challenge', $this->engine->authenticate( $device->sign_in( 'example.com', 'https://example.com', $challenge ) ) );

		$this->assertInstanceOf( SignIn::class, $this->sign_in( $other, $device ) );
	}

	/**
	 * A customer's passkey never signs in a WordPress account, even one
	 * with the same ID in the same store; and a WordPress account's never
	 * signs in a customer.
	 *
	 * @return void
	 */
	public function test_customers_and_wordpress_accounts_never_cross(): void {
		$users  = new Passkeys( 'test', $this->store );
		$device = new Authenticator();
		$this->add( 1, $device );
		ts_user( 1 );

		$challenge = $this->challenge( $users->request_options() );
		$this->assertError( 'test_passkey_wrong_credential', $users->authenticate( $device->sign_in( 'example.com', 'https://example.com', $challenge ) ) );

		$account = new Authenticator();
		ts_user( 2, true );
		$options = $users->creation_options( ts_user( 2, true ) );
		$this->assertInstanceOf( Passkey::class, $users->register( ts_user( 2, true ), $account->register( 'example.com', 'https://example.com', $this->challenge( $options ), $this->handle( $options ) ) ) );
		$GLOBALS['ts_current'] = 0;

		$this->assertError( 'test_passkey_wrong_credential', $this->sign_in( $this->engine, $account ) );
		$this->assertInstanceOf( UserSignIn::class, $users->authenticate( $account->sign_in( 'example.com', 'https://example.com', $this->challenge( $users->request_options() ) ) ) );
	}

	/**
	 * The user must be verified, at making and at signing in.
	 *
	 * @return void
	 */
	public function test_the_user_must_be_verified(): void {
		$present = \SugarCommerce\Passkeys\Protocol\AuthenticatorData::USER_PRESENT;
		$device  = new Authenticator();

		$this->assertError( 'test_passkey_not_verified', $this->add( 1, $device, '', null, array( 'flags' => $present ) ) );

		$this->add( 1, $device );
		$this->assertError( 'test_passkey_not_verified', $this->sign_in( $this->engine, $device, array( 'flags' => $present ) ) );
	}

	/**
	 * A counter that goes backwards is a cloned key, and refused; one that
	 * goes up signs in.
	 *
	 * @return void
	 */
	public function test_a_counter_that_does_not_go_up_is_refused(): void {
		$device = new Authenticator( Algorithm::ES256, false, true );
		$this->add( 1, $device );

		$this->assertInstanceOf( SignIn::class, $this->sign_in( $this->engine, $device, array( 'count' => 5 ) ) );
		$this->assertError( 'test_passkey_cloned', $this->sign_in( $this->engine, $device, array( 'count' => 5 ) ) );
		$this->assertError( 'test_passkey_cloned', $this->sign_in( $this->engine, $device, array( 'count' => 3 ) ) );
		$this->assertInstanceOf( SignIn::class, $this->sign_in( $this->engine, $device, array( 'count' => 6 ) ) );
	}

	/**
	 * A synced passkey keeps its counter at nought and is never taken for a
	 * clone.
	 *
	 * @return void
	 */
	public function test_a_synced_passkey_at_nought_signs_in_again_and_again(): void {
		$device = new Authenticator( Algorithm::ES256, true, false );
		$this->add( 1, $device );

		$this->assertInstanceOf( SignIn::class, $this->sign_in( $this->engine, $device ) );
		$this->assertInstanceOf( SignIn::class, $this->sign_in( $this->engine, $device ) );
	}

	/**
	 * The wrong site, or a page of another origin, is refused.
	 *
	 * @return void
	 */
	public function test_another_site_is_refused(): void {
		$device = new Authenticator();
		$this->add( 1, $device );

		$this->assertError( 'test_passkey_wrong_origin', $this->sign_in( $this->engine, $device, array( 'client' => array( 'origin' => 'https://evil.example' ) ) ) );
		$this->assertError( 'test_passkey_wrong_site', $this->sign_in( $this->engine, $device, array( 'rp_id' => 'evil.example' ) ) );
	}

	/**
	 * The same passkey cannot be added twice, to anyone.
	 *
	 * @return void
	 */
	public function test_a_passkey_cannot_be_added_twice(): void {
		$device = new Authenticator();
		$this->add( 1, $device );

		$this->assertError( 'test_passkey_exists', $this->add( 2, $device ) );
	}

	/**
	 * A customer's passkeys are theirs to rename and remove; another
	 * customer's read as not there.
	 *
	 * @return void
	 */
	public function test_only_the_owner_renames_or_removes(): void {
		$passkey = $this->add( 1, new Authenticator() );

		$this->assertError( 'test_passkey_not_found', $this->engine->rename( 2, $passkey->id, 'Mine now' ) );
		$this->assertError( 'test_passkey_not_found', $this->engine->remove( 2, $passkey->id ) );
		$this->assertError( 'test_passkey_not_found', $this->engine->remove( 0, $passkey->id ) );
		$this->assertCount( 1, $this->engine->for_owner( 1 ) );

		$renamed = $this->engine->rename( 1, $passkey->id, '  <b>Phone</b> ' );
		$this->assertSame( 'Phone', $renamed->name );
		$this->assertCount( 1, ts_fired( 'test_customer_passkey_renamed' ) );
		$this->assertSame( array(), $this->engine->for_owner( 0 ) );
	}

	/**
	 * An empty name is the device's, and a long one is cut.
	 *
	 * @return void
	 */
	public function test_names_are_cleaned(): void {
		$this->assertNotSame( '', $this->add( 1, new Authenticator(), '   ' )->name );
		$this->assertSame( Engine::MAX_NAME, mb_strlen( $this->add( 1, new Authenticator(), str_repeat( 'é', 300 ) )->name ) );
	}

	/**
	 * An owner holds at most `per_owner` passkeys.
	 *
	 * @return void
	 */
	public function test_an_owner_holds_at_most_per_owner(): void {
		$this->engine = new Engine( 'test', $this->customers, $this->store, array( 'per_owner' => 1 ) );
		$this->add( 1, new Authenticator() );

		$this->assertError( 'test_passkey_too_many', $this->engine->creation_options( 1 ) );
	}

	/**
	 * Forgetting an owner takes their passkeys and handle; nothing of anyone
	 * else's.
	 *
	 * @return void
	 */
	public function test_forgetting_an_owner_takes_their_passkeys_and_handle(): void {
		$device = new Authenticator();
		$this->add( 1, $device );
		$this->add( 2, new Authenticator() );

		$this->assertSame( 1, $this->engine->forget( 1 ) );
		$this->assertSame( '', $this->customers->handle( 1 ) );
		$this->assertCount( 1, $this->engine->for_owner( 2 ) );
		$this->assertError( 'test_passkey_wrong_credential', $this->sign_in( $this->engine, $device ) );
	}

	/**
	 * Moved to another owner, a passkey signs that owner in, with the
	 * handle it was made with.
	 *
	 * @return void
	 */
	public function test_a_moved_passkey_signs_in_its_new_owner(): void {
		$device = new Authenticator();
		$this->add( 1, $device );
		$this->engine->creation_options( 2 );

		$this->assertSame( 1, $this->engine->move( 1, 2 ) );
		$this->assertSame( 0, $this->engine->move( 2, 2 ) );
		$this->assertSame( array(), $this->engine->for_owner( 1 ) );
		$this->assertSame( '', $this->customers->handle( 1 ) );

		$sign_in = $this->sign_in( $this->engine, $device );
		$this->assertInstanceOf( SignIn::class, $sign_in );
		$this->assertSame( 2, $sign_in->owner_id );
	}

	/**
	 * The plugin's limit is asked before any work, and its refusal given.
	 *
	 * @return void
	 */
	public function test_the_limit_is_asked_first(): void {
		$asked        = array();
		$this->engine = new Engine(
			'test',
			$this->customers,
			$this->store,
			array(
				'limit' => static function ( string $action ) use ( &$asked ): ?WP_Error {
					$asked[] = $action;

					return 'sign_in' === $action ? new WP_Error( 'test_slow_down', 'Slow down.', array( 'status' => 429 ) ) : null;
				},
			)
		);
		$device       = new Authenticator();
		$this->add( 1, $device );

		$this->assertError( 'test_slow_down', $this->sign_in( $this->engine, $device ) );
		$this->assertSame( array( 'options', 'sign_in' ), $asked );
	}

	/**
	 * Without HTTPS nothing is offered, and nothing is verified.
	 *
	 * @return void
	 */
	public function test_without_https_nothing_works(): void {
		$engine = new Engine( 'test', $this->customers, $this->store, array( 'site' => static fn() => throw new InvalidArgumentException( 'Passkeys need HTTPS' ) ) );

		$this->assertFalse( $engine->available() );
		$this->assertError( 'test_passkey_insecure', $engine->request_options() );
		$this->assertError( 'test_passkey_insecure', $engine->creation_options( 1 ) );
		$this->assertError( 'test_passkey_insecure', $engine->authenticate( array() ) );
	}

	/**
	 * The site is asked each time, so an address that changes (a test, a
	 * multisite switch) is never answered from what it was.
	 *
	 * @return void
	 */
	public function test_the_site_is_worked_out_each_time(): void {
		$secure = false;
		$engine = new Engine(
			'test',
			$this->customers,
			$this->store,
			array(
				'site' => static function () use ( &$secure ): RelyingParty {
					if ( ! $secure ) {
						throw new InvalidArgumentException( 'Passkeys need HTTPS' );
					}

					return new RelyingParty( 'example.com', 'Example', array( 'https://example.com' ) );
				},
			)
		);

		$this->assertFalse( $engine->available() );

		$secure = true;
		$this->assertTrue( $engine->available() );

		$secure = false;
		$this->assertFalse( $engine->available() );
	}

	/**
	 * The password manager's signals: the site, the customer's handle and
	 * names; nothing before they have a handle.
	 *
	 * @return void
	 */
	public function test_signals_name_the_customer_once_they_have_a_handle(): void {
		$this->assertSame( array(), $this->engine->signals( 1 ) );

		$options = $this->engine->creation_options( 1 );
		$signals = $this->engine->signals( 1 );

		$this->assertSame( 'example.com', $signals['rpId'] );
		$this->assertSame( $options['user']['id'], $signals['userId'] );
		$this->assertSame( 'customer1@example.com', $signals['name'] );
		$this->assertSame( array(), $this->engine->signals( 0 ) );
	}

	/**
	 * `user` is the Passkeys engine's, never an owner type.
	 *
	 * @return void
	 */
	public function test_user_is_not_an_owner_type(): void {
		$this->expectException( InvalidArgumentException::class );

		new Engine( 'test', new Customers( 'user' ), $this->store );
	}

	/**
	 * Add a passkey to a customer the way the browser would.
	 *
	 * @param int                  $customer The customer.
	 * @param Authenticator        $device   The device.
	 * @param string               $name     The name typed.
	 * @param Engine|null          $engine   Another engine.
	 * @param array<string, mixed> $tamper   Overrides for the device.
	 *
	 * @return Passkey|WP_Error
	 */
	private function add( int $customer, Authenticator $device, string $name = '', ?Engine $engine = null, array $tamper = array() ): Passkey|WP_Error {
		$engine ??= $this->engine;
		$options  = $engine->creation_options( $customer );

		return $engine->register( $customer, $device->register( 'example.com', 'https://example.com', $this->challenge( $options ), $this->handle( $options ), $tamper ), $name );
	}

	/**
	 * Sign in with a device the way the sign-in form would.
	 *
	 * @param Engine               $engine The engine.
	 * @param Authenticator        $device The device.
	 * @param array<string, mixed> $tamper Overrides for the device.
	 *
	 * @return SignIn|WP_Error
	 */
	private function sign_in( Engine $engine, Authenticator $device, array $tamper = array() ): SignIn|WP_Error {
		$options = $engine->request_options();

		if ( is_wp_error( $options ) ) {
			return $options;
		}

		return $engine->authenticate( $device->sign_in( 'example.com', 'https://example.com', $this->challenge( $options ), $tamper ) );
	}

	/**
	 * The challenge in some options, raw.
	 *
	 * @param array<string, mixed> $options The options.
	 *
	 * @return string
	 */
	private function challenge( array $options ): string {
		return (string) Base64Url::decode( $options['challenge'] );
	}

	/**
	 * The user handle in creation options, raw.
	 *
	 * @param array<string, mixed> $options The options.
	 *
	 * @return string
	 */
	private function handle( array $options ): string {
		return (string) Base64Url::decode( $options['user']['id'] );
	}

	/**
	 * A refusal with this code.
	 *
	 * @param string $code  The code.
	 * @param mixed  $thing What came back.
	 *
	 * @return void
	 */
	private function assertError( string $code, mixed $thing ): void {
		$this->assertInstanceOf( WP_Error::class, $thing, 'Expected ' . $code );
		$this->assertSame( $code, $thing->get_error_code() );
	}
}
