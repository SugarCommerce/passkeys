<?php
/**
 * Account blocks other plugins keep on `authenticate`.
 *
 * @package SugarCommerce\Passkeys\Tests
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Tests;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Passkeys\AccountBlocks;
use WP_Error;
use WP_User;

/**
 * A plugin's check of an account's standing, as Ultimate Member writes
 * its own: the account in, the account or a refusal out.
 *
 * @param mixed $user The account.
 *
 * @return mixed
 */
function standing_check( mixed $user ): mixed {
	return $user instanceof WP_User && 1 === $user->ID ? new WP_Error( 'inactive', 'Your account has been disabled.' ) : $user;
}

/**
 * A plugin's class with a check on it, as WP-Members has.
 */
class Blocker {

	/**
	 * What the last call was given.
	 *
	 * @var array<int, mixed>
	 */
	public array $given = array();

	/**
	 * Refuse account 1.
	 *
	 * @param mixed ...$given The account, and whatever else was handed over.
	 *
	 * @return mixed
	 */
	public function check( mixed ...$given ): mixed {
		$this->given = $given;

		return 1 === $given[0]->ID ? new WP_Error( 'authentication_failed', 'Not activated.' ) : $given[0];
	}

	/**
	 * Another method, about something else.
	 *
	 * @return WP_Error
	 */
	public function captcha(): WP_Error {
		return new WP_Error( 'captcha', 'Tick the box.' );
	}
}

/**
 * The same, extended: a plugin's own child class is still its check.
 */
final class ChildBlocker extends Blocker {}

/**
 * Only the handlers named are asked, only while hooked, and each as the
 * login form would ask it.
 */
final class AccountBlocksTest extends TestCase {

	private const CHECK = __NAMESPACE__ . '\\standing_check';

	/**
	 * Nothing stays hooked.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wp_filter'] );
	}

	/**
	 * Hook a callback to `authenticate`, in the shape WordPress keeps it.
	 *
	 * @param callable $callback The callback.
	 * @param int      $priority Its priority.
	 * @param int      $accepts  How many arguments it takes.
	 */
	private function hook( callable $callback, int $priority = 10, int $accepts = 1 ): void {
		$hook = $GLOBALS['wp_filter']['authenticate'] ?? (object) array( 'callbacks' => array() );

		$hook->callbacks[ $priority ][]       = array(
			'function'      => $callback,
			'accepted_args' => $accepts,
		);
		$GLOBALS['wp_filter']['authenticate'] = $hook;
	}

	/**
	 * A named handler that is hooked decides.
	 *
	 * @return void
	 */
	public function test_a_named_handler_that_is_hooked_is_asked(): void {
		$this->hook( self::CHECK, 50 );

		$refused = AccountBlocks::ask( new WP_User( 1, 'one' ), array( self::CHECK ) );

		$this->assertInstanceOf( WP_Error::class, $refused );
		$this->assertSame( 'Your account has been disabled.', $refused->get_error_message() );
		$this->assertInstanceOf( WP_User::class, AccountBlocks::ask( new WP_User( 2, 'two' ), array( self::CHECK ) ), 'Another account is let by.' );
	}

	/**
	 * Hooked is what says the plugin has the check switched on: a handler
	 * that merely exists is not asked.
	 *
	 * @return void
	 */
	public function test_a_named_handler_that_is_not_hooked_is_not_asked(): void {
		$this->assertInstanceOf( WP_User::class, AccountBlocks::ask( new WP_User( 1, 'one' ), array( self::CHECK ) ) );
	}

	/**
	 * Anything else on the filter is left alone, whatever it would say: a
	 * captcha has nothing to check on a passkey.
	 *
	 * @return void
	 */
	public function test_a_handler_that_is_not_named_is_never_asked(): void {
		$asked   = false;
		$captcha = static function () use ( &$asked ): WP_Error {
			$asked = true;

			return new WP_Error( 'captcha', 'Tick the box.' );
		};
		$blocker = new Blocker();

		$this->hook( $captcha, 1 );
		$this->hook( array( $blocker, 'captcha' ), 20 );
		$this->hook( self::CHECK, 50 );

		$this->assertInstanceOf( WP_User::class, AccountBlocks::ask( new WP_User( 2, 'two' ), array( self::CHECK, Blocker::class . '::check' ) ) );
		$this->assertFalse( $asked );
		$this->assertInstanceOf( WP_User::class, AccountBlocks::ask( new WP_User( 1, 'one' ), array() ), 'With nothing named, nothing is asked.' );
	}

	/**
	 * A method is matched on its class or a child of it, by its own name,
	 * and handed what the login form would hand it: the account, its login
	 * and no password -- and no more than it takes.
	 *
	 * @return void
	 */
	public function test_a_method_is_matched_on_its_class_and_asked_as_the_form_would(): void {
		$blocker = new ChildBlocker();
		$name    = Blocker::class . '::check';

		$this->hook( array( $blocker, 'check' ), 99, 3 );

		$this->assertInstanceOf( WP_Error::class, AccountBlocks::ask( new WP_User( 1, 'one' ), array( $name ) ) );
		$this->assertSame( array( 'one', '' ), array_slice( $blocker->given, 1 ) );

		unset( $GLOBALS['wp_filter'] );
		$this->hook( array( $blocker, 'check' ), 99, 1 );

		AccountBlocks::ask( new WP_User( 2, 'two' ), array( $name ) );
		$this->assertCount( 1, $blocker->given, 'One argument for a handler that takes one.' );

		$this->assertInstanceOf( WP_User::class, AccountBlocks::ask( new WP_User( 1, 'one' ), array( Blocker::class . '::captcha' ) ), 'Another method of the class is not this one.' );
		$this->assertInstanceOf( WP_User::class, AccountBlocks::ask( new WP_User( 1, 'one' ), array( self::class . '::check' ) ), 'Nor is the same method on another class.' );
	}

	/**
	 * The first refusal, in the order WordPress would have run them.
	 *
	 * @return void
	 */
	public function test_the_earliest_refusal_is_the_answer(): void {
		$this->hook( array( new Blocker(), 'check' ), 99, 3 );
		$this->hook( self::CHECK, 50 );

		$refused = AccountBlocks::ask( new WP_User( 1, 'one' ), array( Blocker::class . '::check', self::CHECK ) );

		$this->assertSame( 'inactive', $refused->get_error_code() );
	}

	/**
	 * The plugins covered out of the box.
	 *
	 * @return void
	 */
	public function test_the_handlers_named_out_of_the_box(): void {
		$this->assertSame(
			array(
				'um_wp_form_errors_hook_logincheck',
				'WP_Members_User::check_activated',
				'WP_Members_Validation_Link::check_validated',
				'AIOWPSecurity_User_Login::check_manual_registration_approval',
			),
			AccountBlocks::HANDLERS
		);
	}
}
