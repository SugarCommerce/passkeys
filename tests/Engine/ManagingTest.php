<?php
/**
 * The engine: renaming and removing.
 *
 * @package SugarCommerce\Passkeys
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Tests\Engine;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Passkeys\Models\Passkey;
use SugarCommerce\Passkeys\Passkeys;
use SugarCommerce\Passkeys\Tests\Support\Authenticator;
use SugarCommerce\Passkeys\Tests\Support\Unremovable;
use WP_Error;

/**
 * A passkey is only ever reached through its own account, and removing
 * one signs out where it signed in.
 */
final class ManagingTest extends TestCase {

	use Engine;

	/**
	 * Rename.
	 *
	 * @return void
	 */
	public function test_rename(): void {
		$passkey = $this->add( ts_user( 1, true ), new Authenticator(), 'Old' );
		$renamed = $this->passkeys->rename( 1, $passkey->id, 'New' );

		$this->assertSame( 'New', $renamed->name );
		$this->assertSame( array( array( $renamed, 'Old' ) ), ts_fired( 'test_passkey_renamed' ) );
	}

	/**
	 * Another accounts passkey is not there.
	 *
	 * @return void
	 */
	public function test_another_accounts_passkey_is_not_there(): void {
		$passkey = $this->add( ts_user( 1, true ), new Authenticator() );

		$this->assertError( 'test_passkey_not_found', $this->passkeys->rename( 2, $passkey->id, 'Mine now' ) );
		$this->assertError( 'test_passkey_not_found', $this->passkeys->remove( ts_user( 2, true ), $passkey->id ) );
		$this->assertCount( 1, $this->passkeys->for_user( 1 ) );
	}

	/**
	 * Counts passkeys for a page of accounts.
	 *
	 * @return void
	 */
	public function test_counts_passkeys_for_a_page_of_accounts(): void {
		$this->add( ts_user( 1, true ), new Authenticator() );
		$this->add( ts_user( 1, true ), new Authenticator() );

		$counts = $this->passkeys->counts( array( 1, 2 ) );

		$this->assertSame( 2, $counts[1] );
		$this->assertSame( 0, $counts[2] ?? 0 );
	}

	/**
	 * Remove.
	 *
	 * @return void
	 */
	public function test_remove(): void {
		$user    = ts_user( 1, true );
		$passkey = $this->add( $user, new Authenticator() );

		$this->assertInstanceOf( Passkey::class, $this->passkeys->remove( $user, $passkey->id ) );
		$this->assertSame( array(), $this->passkeys->for_user( 1 ) );
		$this->assertCount( 1, ts_fired( 'test_passkey_removed' ) );
	}

	/**
	 * A passkey the store did not remove is not said to be gone: the owner
	 * would be told it can no longer sign in while it still can.
	 *
	 * @return void
	 */
	public function test_a_passkey_the_store_kept_is_not_said_to_be_removed(): void {
		$this->passkeys = new Passkeys( 'test', new Unremovable() );
		$user           = ts_user( 1, true );
		$passkey        = $this->add( $user, new Authenticator() );

		$this->assertError( 'test_passkey_not_removed', $this->passkeys->remove( $user, $passkey->id ) );
		$this->assertCount( 1, $this->passkeys->for_user( 1 ) );
		$this->assertCount( 0, ts_fired( 'test_passkey_removed' ) );
	}

	/**
	 * Removing needs a recent sign in.
	 *
	 * @return void
	 */
	public function test_removing_needs_a_recent_sign_in(): void {
		$user                  = ts_user( 1, true );
		$passkey               = $this->add( $user, new Authenticator() );
		$GLOBALS['ts_session'] = array( 'login' => time() - 3600 );

		$this->assertError( 'test_passkey_reauth', $this->passkeys->remove( $user, $passkey->id ) );
	}

	/**
	 * Removing ends the sessions it made but not this one.
	 *
	 * @return void
	 */
	public function test_removing_ends_the_sessions_it_made_but_not_this_one(): void {
		$user    = ts_user( 1, true );
		$passkey = $this->add( $user, new Authenticator() );
		$current = hash( 'sha256', wp_get_session_token() );

		update_user_meta(
			1,
			'session_tokens',
			array(
				'phone'   => array( 'passkey' => $passkey->id ),
				'laptop'  => array( 'login' => 1 ),
				'other'   => array( 'passkey' => $passkey->id + 1 ),
				$current  => array( 'passkey' => $passkey->id ),
			)
		);

		$this->passkeys->remove( $user, $passkey->id );

		$this->assertSame( array( 'laptop', 'other', $current ), array_keys( get_user_meta( 1, 'session_tokens', true ) ) );
	}

	/**
	 * A deleted account takes its passkeys and handle.
	 *
	 * @return void
	 */
	public function test_a_deleted_account_takes_its_passkeys_and_handle(): void {
		$this->add( ts_user( 1, true ), new Authenticator() );
		$this->passkeys->hooks();

		do_action( 'deleted_user', 1 );

		$this->assertSame( array(), $this->passkeys->for_user( 1 ) );
		$this->assertSame( '', get_user_meta( 1, 'test_passkey_handle', true ) );
	}

	/**
	 * Taken off one site of a network, the account is still there and
	 * keeps its passkeys; deleted from the network, it takes them.
	 *
	 * @return void
	 */
	public function test_an_account_taken_off_one_site_of_a_network_keeps_its_passkeys(): void {
		$this->add( ts_user( 1, true ), new Authenticator() );
		$this->passkeys->hooks();

		$GLOBALS['ts_multisite'] = true;

		// wp_delete_user() on a network: the account's row stays.
		do_action( 'deleted_user', 1 );

		$this->assertCount( 1, $this->passkeys->for_user( 1 ) );
		$this->assertNotSame( '', get_user_meta( 1, 'test_passkey_handle', true ) );

		// wpmu_delete_user(): the row has gone.
		unset( $GLOBALS['ts_users'][1] );
		do_action( 'deleted_user', 1 );

		$this->assertSame( array(), $this->passkeys->for_user( 1 ) );
		$this->assertSame( '', get_user_meta( 1, 'test_passkey_handle', true ) );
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
