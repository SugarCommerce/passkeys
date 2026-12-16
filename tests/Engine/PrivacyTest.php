<?php
/**
 * Passkeys in WordPress's personal data tools.
 *
 * @package SugarCommerce\Passkeys
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Tests\Engine;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Passkeys\Models\Passkey;
use SugarCommerce\Passkeys\Passkeys;
use SugarCommerce\Passkeys\Stores\Memory;
use SugarCommerce\Passkeys\Tests\Support\Authenticator;
use SugarCommerce\Security\Base64Url;

/**
 * An export of somebody's personal data lists their passkeys and never a
 * key. An erasure keeps their way in and says so, unless the site has asked
 * for it to go.
 */
final class PrivacyTest extends TestCase {

	use Engine;

	/**
	 * What WordPress would call for the passkeys group.
	 *
	 * @param string $filter The exporters' filter or the erasers'.
	 *
	 * @return callable
	 */
	private function tool( string $filter ): callable {
		$tools = apply_filters( $filter, array() );

		$this->assertSame( array( 'test-passkeys' ), array_keys( $tools ), $filter );

		return $tools['test-passkeys']['callback'];
	}

	/**
	 * An item's facts, name => value.
	 *
	 * @param array<string, mixed> $item One exported item.
	 *
	 * @return array<string, string>
	 */
	private static function facts( array $item ): array {
		return array_column( $item['data'], 'value', 'name' );
	}

	public function test_the_tools_are_told_once_wordpress_has_started(): void {
		$this->passkeys->hooks();

		$this->assertSame( array(), apply_filters( 'wp_privacy_personal_data_exporters', array() ), 'Not before init: the labels are translated.' );

		do_action( 'init' );

		$this->assertSame( 'Passkeys', apply_filters( 'wp_privacy_personal_data_exporters', array() )['test-passkeys']['exporter_friendly_name'] );
		$this->assertSame( 'Passkeys', apply_filters( 'wp_privacy_personal_data_erasers', array() )['test-passkeys']['eraser_friendly_name'] );
	}

	public function test_an_engine_hooked_after_init_tells_them_at_once(): void {
		do_action( 'init' );
		$this->passkeys->hooks();

		$this->assertArrayHasKey( 'test-passkeys', apply_filters( 'wp_privacy_personal_data_exporters', array() ) );
	}

	public function test_an_export_lists_an_accounts_passkeys_and_never_a_key(): void {
		$passkey = $this->add( ts_user( 1, true ), new Authenticator(), 'Work laptop' );
		$this->add( ts_user( 2, true ), new Authenticator(), 'Somebody else’s' );

		$this->passkeys->hooks();
		do_action( 'init' );

		$export = $this->tool( 'wp_privacy_personal_data_exporters' );
		$answer = $export( 'user1@example.com', 1 );

		$this->assertTrue( $answer['done'] );
		$this->assertCount( 1, $answer['data'], 'Their own, nobody else’s.' );
		$this->assertSame( 'Passkeys', $answer['data'][0]['group_label'] );
		$this->assertSame( 'passkeys-' . $passkey->id, $answer['data'][0]['item_id'] );

		$facts = self::facts( $answer['data'][0] );

		$this->assertSame( array( 'Name', 'Added', 'Last used' ), array_keys( $facts ), 'What made it is not said when nothing says.' );
		$this->assertSame( 'Work laptop', $facts['Name'] );
		$this->assertSame( gmdate( 'Y-m-d H:i', (int) strtotime( $passkey->created_at . ' UTC' ) ), $facts['Added'], 'As the site writes dates.' );
		$this->assertSame( 'Never', $facts['Last used'] );

		$whole = (string) json_encode( $answer );

		$this->assertStringNotContainsString( Base64Url::encode( $passkey->public_key ), $whole );
		$this->assertStringNotContainsString( Base64Url::encode( $passkey->credential_id ), $whole );

		$this->assertSame( array(), $export( 'user1@example.com', 2 )['data'], 'One page.' );
		$this->assertSame( array(), $export( 'nobody@example.com', 1 )['data'], 'No account, nothing.' );
	}

	public function test_what_made_a_passkey_is_named_when_it_is_known(): void {
		$store = new Memory();
		$store->add(
			new Passkey(
				id: 0,
				owner_id: 1,
				credential_id: 'credential',
				public_key: 'key',
				algorithm: -7,
				sign_count: 0,
				transports: array( 'internal', 'hybrid' ),
				aaguid: 'fbfc3007-154e-4ecc-8c0b-6e020557d7bd',
				backup_eligible: true,
				backed_up: true,
				name: 'My phone',
				created_at: '2026-12-12 17:58:50',
				last_used_at: '2026-12-12 22:17:11',
			)
		);

		ts_user( 1 );

		$passkeys = new Passkeys( 'test', $store );
		$passkeys->hooks();
		do_action( 'init' );

		$facts = self::facts( $this->tool( 'wp_privacy_personal_data_exporters' )( 'user1@example.com', 1 )['data'][0] );

		$this->assertSame(
			array(
				'Name'      => 'My phone',
				'Made by'   => 'Apple Passwords',
				'Added'     => '2026-12-12 17:58',
				'Last used' => '2026-12-12 22:17',
			),
			$facts
		);
	}

	public function test_a_passkey_that_has_signed_in_says_when(): void {
		$device = new Authenticator();

		$this->add( ts_user( 1, true ), $device );
		$this->sign_in( $device );

		$this->passkeys->hooks();
		do_action( 'init' );

		$facts = self::facts( $this->tool( 'wp_privacy_personal_data_exporters' )( 'user1@example.com', 1 )['data'][0] );

		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $facts['Last used'] );
	}

	/**
	 * WordPress's erasure leaves the account and its password in place. A
	 * passkey is the same kind of thing, and for an account whose password
	 * has been stopped it is the only way in.
	 */
	public function test_an_erasure_keeps_the_accounts_way_in_and_says_so(): void {
		$this->add( ts_user( 1, true ), new Authenticator() );

		$this->passkeys->hooks();
		do_action( 'init' );

		$answer = $this->tool( 'wp_privacy_personal_data_erasers' )( 'user1@example.com', 1 );

		$this->assertFalse( $answer['items_removed'] );
		$this->assertTrue( $answer['items_retained'] );
		$this->assertTrue( $answer['done'] );
		$this->assertCount( 1, $answer['messages'] );
		$this->assertStringContainsString( 'Passkeys were kept', $answer['messages'][0] );

		$this->assertCount( 1, $this->passkeys->for_user( 1 ) );
		$this->assertNotSame( '', get_user_meta( 1, 'test_passkey_handle', true ) );
	}

	public function test_a_site_can_have_an_erasure_take_them(): void {
		$this->add( ts_user( 1, true ), new Authenticator() );
		$this->add( ts_user( 2, true ), new Authenticator() );

		$asked = array();

		add_filter(
			'test_passkey_erase',
			static function ( $erase, $user ) use ( &$asked ) {
				$asked[] = array( $erase, $user->ID );

				return true;
			}
		);

		$this->passkeys->hooks();
		do_action( 'init' );

		$answer = $this->tool( 'wp_privacy_personal_data_erasers' )( 'user1@example.com', 1 );

		$this->assertSame( array( array( false, 1 ) ), $asked, 'Asked about the account, and off unless told.' );
		$this->assertTrue( $answer['items_removed'] );
		$this->assertFalse( $answer['items_retained'] );
		$this->assertSame( array(), $answer['messages'] );

		$this->assertSame( array(), $this->passkeys->for_user( 1 ) );
		$this->assertSame( '', get_user_meta( 1, 'test_passkey_handle', true ), 'Everything forget_user() takes.' );
		$this->assertCount( 1, $this->passkeys->for_user( 2 ), 'Nobody else’s.' );
	}

	public function test_an_answer_that_is_not_true_takes_nothing(): void {
		$this->add( ts_user( 1, true ), new Authenticator() );

		add_filter( 'test_passkey_erase', static fn () => 'yes' );

		$this->passkeys->hooks();
		do_action( 'init' );

		$this->assertTrue( $this->tool( 'wp_privacy_personal_data_erasers' )( 'user1@example.com', 1 )['items_retained'] );
		$this->assertCount( 1, $this->passkeys->for_user( 1 ) );
	}

	public function test_an_account_with_no_passkey_has_nothing_kept_or_taken(): void {
		ts_user( 1 );

		$this->passkeys->hooks();
		do_action( 'init' );

		$erase = $this->tool( 'wp_privacy_personal_data_erasers' );

		foreach ( array( 'user1@example.com', 'nobody@example.com' ) as $email ) {
			$answer = $erase( $email, 1 );

			$this->assertFalse( $answer['items_removed'], $email );
			$this->assertFalse( $answer['items_retained'], $email );
			$this->assertSame( array(), $answer['messages'], $email );
		}
	}

	public function test_the_privacy_policy_guide_is_given_words(): void {
		$this->passkeys->hooks();

		$this->assertSame( array(), $GLOBALS['ts_policy'] );

		do_action( 'admin_init' );

		$this->assertSame( array( 'Passkeys' ), array_keys( $GLOBALS['ts_policy'] ) );
		$this->assertStringContainsString( 'public key', $GLOBALS['ts_policy']['Passkeys'] );
		$this->assertStringContainsString( 'until you revoke it or your account is deleted', $GLOBALS['ts_policy']['Passkeys'] );
	}
}
