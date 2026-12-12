<?php
/**
 * Authentication: WebAuthn Level 3, section 7.2.
 *
 * @package SugarCommerce\Passkeys
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Tests\Ceremony;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SugarCommerce\Passkeys\Ceremony\Authentication;
use SugarCommerce\Passkeys\Cose\Algorithm;
use SugarCommerce\Passkeys\Models\StoredPasskey;
use SugarCommerce\Passkeys\Protocol\AuthenticatorData as Data;
use SugarCommerce\Passkeys\Protocol\Credential;
use SugarCommerce\Passkeys\Reason;
use SugarCommerce\Passkeys\Tests\Support\Authenticator;
use SugarCommerce\Passkeys\Tests\Support\Site;
use SugarCommerce\Security\Base64Url;

/**
 * One test per step of section 7.2 this server makes, named for it, and
 * a passing sign-in for every key type and kind of passkey.
 */
final class AuthenticationTest extends TestCase {

	use Site;

	/**
	 * Every algorithm, as a synced passkey (no counter) and a security
	 * key (counting).
	 *
	 * @return array<string, array{Algorithm, bool}>
	 */
	public static function devices(): array {
		$devices = array();

		foreach ( Algorithm::cases() as $algorithm ) {
			$devices[ $algorithm->name . ' security key' ] = array( $algorithm, false );
			$devices[ $algorithm->name . ' synced' ]       = array( $algorithm, true );
		}

		return $devices;
	}

	/**
	 * A passkey signs in.
	 *
	 * @return void
	 */
	#[DataProvider( 'devices' )]
	public function test_a_passkey_signs_in( Algorithm $algorithm, bool $syncs ): void {
		$device = new Authenticator( $algorithm, $syncs, ! $syncs );
		$this->register( $device );

		$assertion = $this->sign_in( $device );

		$this->assertSame( $device->id, $assertion->credential_id );
		$this->assertSame( $syncs ? 0 : 1, $assertion->sign_count );
		$this->assertSame( $syncs, $assertion->backed_up );
		$this->assertTrue( $assertion->verified );
	}

	/**
	 * A counting key signs in again with the counter stored.
	 *
	 * @return void
	 */
	public function test_a_counting_key_signs_in_again_with_the_counter_stored(): void {
		$device = new Authenticator( Algorithm::EdDSA, false, true );
		$this->register( $device );

		$first  = $this->sign_in( $device );
		$second = $this->sign_in( $device, stored: $device->stored( $first->sign_count ) );

		$this->assertSame( 2, $second->sign_count );
	}

	/**
	 * Step 5 one of the passkeys offered.
	 *
	 * @return void
	 */
	public function test_step_5_one_of_the_passkeys_offered(): void {
		$device = $this->registered();

		$this->assertSame( $device->id, $this->sign_in( $device, allowed: array( random_bytes( 16 ), $device->id ) )->credential_id );
		$this->assertFails( Reason::WrongCredential, fn() => $this->sign_in( $device, allowed: array( random_bytes( 16 ) ) ) );
	}

	/**
	 * Step 6 the stored passkey is this credential.
	 *
	 * @return void
	 */
	public function test_step_6_the_stored_passkey_is_this_credential(): void {
		$device = $this->registered();
		$other  = $this->registered();

		$this->assertFails( Reason::WrongCredential, fn() => $this->sign_in( $device, stored: $other->stored() ) );
	}

	/**
	 * Step 6 the passkey belongs to the user handle returned.
	 *
	 * @return void
	 */
	public function test_step_6_the_passkey_belongs_to_the_user_handle_returned(): void {
		$device = $this->registered();

		$this->assertFails( Reason::WrongUser, fn() => $this->sign_in( $device, array( 'user_handle' => random_bytes( 64 ) ) ) );
	}

	/**
	 * Step 6 a discoverable sign in needs a user handle.
	 *
	 * @return void
	 */
	public function test_step_6_a_discoverable_sign_in_needs_a_user_handle(): void {
		$device = $this->registered();

		$this->assertFails( Reason::WrongUser, fn() => $this->sign_in( $device, array( 'user_handle' => '' ) ) );
	}

	/**
	 * Step 6 an offered passkey may leave the handle out.
	 *
	 * @return void
	 */
	public function test_step_6_an_offered_passkey_may_leave_the_handle_out(): void {
		$device = $this->registered();

		$this->assertSame( $device->id, $this->sign_in( $device, array( 'user_handle' => '' ), allowed: array( $device->id ) )->credential_id );
	}

	/**
	 * Step 10 type is webauthn get.
	 *
	 * @return void
	 */
	public function test_step_10_type_is_webauthn_get(): void {
		$this->assertFails( Reason::WrongType, fn() => $this->sign_in( $this->registered(), array( 'client' => array( 'type' => 'webauthn.create' ) ) ) );
	}

	/**
	 * Step 11 challenge is the one issued.
	 *
	 * @return void
	 */
	public function test_step_11_challenge_is_the_one_issued(): void {
		$device = $this->registered();
		$posted = $device->sign_in( self::RP_ID, self::ORIGIN, random_bytes( 32 ) );

		$this->assertFails( Reason::WrongChallenge, fn() => Authentication::verify( Credential::from_array( $posted ), $this->expected(), $device->stored() ) );
	}

	/**
	 * Step 12 origin is the sites.
	 *
	 * @return void
	 */
	public function test_step_12_origin_is_the_sites(): void {
		$this->assertFails( Reason::WrongOrigin, fn() => $this->sign_in( $this->registered(), array( 'client' => array( 'origin' => 'https://evil.example' ) ) ) );
	}

	/**
	 * Step 13 not from another sites frame.
	 *
	 * @return void
	 */
	public function test_step_13_not_from_another_sites_frame(): void {
		$this->assertFails( Reason::CrossOrigin, fn() => $this->sign_in( $this->registered(), array( 'client' => array( 'crossOrigin' => true ) ) ) );
	}

	/**
	 * Step 14 no top origin unless framing is allowed.
	 *
	 * @return void
	 */
	public function test_step_14_no_top_origin_unless_framing_is_allowed(): void {
		$this->assertFails( Reason::CrossOrigin, fn() => $this->sign_in( $this->registered(), array( 'client' => array( 'topOrigin' => 'https://evil.example' ) ) ) );
	}

	/**
	 * Step 15 scoped to this site.
	 *
	 * @return void
	 */
	public function test_step_15_scoped_to_this_site(): void {
		$this->assertFails( Reason::WrongSite, fn() => $this->sign_in( $this->registered(), array( 'rp_id' => 'evil.example' ) ) );
	}

	/**
	 * Step 16 the user was present.
	 *
	 * @return void
	 */
	public function test_step_16_the_user_was_present(): void {
		$this->assertFails( Reason::NotPresent, fn() => $this->sign_in( $this->registered(), array( 'flags' => Data::USER_VERIFIED ) ) );
	}

	/**
	 * Step 17 the user was verified.
	 *
	 * @return void
	 */
	public function test_step_17_the_user_was_verified(): void {
		$this->assertFails( Reason::NotVerified, fn() => $this->sign_in( $this->registered(), array( 'flags' => Data::USER_PRESENT ) ) );
	}

	/**
	 * Step 17 verification can be waived for a second factor.
	 *
	 * @return void
	 */
	public function test_step_17_verification_can_be_waived_for_a_second_factor(): void {
		$device    = $this->registered();
		$assertion = $this->sign_in( $device, array( 'flags' => Data::USER_PRESENT ), allowed: array( $device->id ), verify: false );

		$this->assertFalse( $assertion->verified );
	}

	/**
	 * Step 18 not backed UP unless it can be.
	 *
	 * @return void
	 */
	public function test_step_18_not_backed_up_unless_it_can_be(): void {
		$this->assertFails( Reason::BackupFlags, fn() => $this->sign_in( $this->registered(), array( 'flags' => Data::USER_PRESENT | Data::USER_VERIFIED | Data::BACKED_UP ) ) );
	}

	/**
	 * Step 19 backup eligibility never changes.
	 *
	 * @return void
	 */
	public function test_step_19_backup_eligibility_never_changes(): void {
		$device = $this->registered();

		$this->assertFails( Reason::BackupFlags, fn() => $this->sign_in( $device, array( 'flags' => Data::USER_PRESENT | Data::USER_VERIFIED | Data::BACKUP_ELIGIBLE ) ) );
	}

	/**
	 * Step 21 the signature is the passkeys.
	 *
	 * @return void
	 */
	public function test_step_21_the_signature_is_the_passkeys(): void {
		$device = $this->registered();
		$posted = $device->sign_in( self::RP_ID, self::ORIGIN, $this->challenge );

		$posted['response']['signature'] = Base64Url::encode( ( new Authenticator() )->sign( 'anything' ) );

		$this->assertFails( Reason::BadSignature, fn() => Authentication::verify( Credential::from_array( $posted ), $this->expected(), $device->stored() ) );
	}

	/**
	 * Step 21 signed data cannot be altered.
	 *
	 * @return void
	 */
	public function test_step_21_signed_data_cannot_be_altered(): void {
		$device = $this->registered();
		$posted = $device->sign_in( self::RP_ID, self::ORIGIN, $this->challenge );
		$client = json_decode( (string) Base64Url::decode( $posted['response']['clientDataJSON'] ), true );

		// The same challenge and origin, re-serialised: a different hash.
		$client['extra']                      = 'x';
		$posted['response']['clientDataJSON'] = Base64Url::encode( (string) json_encode( $client, JSON_UNESCAPED_SLASHES ) );

		$this->assertFails( Reason::BadSignature, fn() => Authentication::verify( Credential::from_array( $posted ), $this->expected(), $device->stored() ) );
	}

	/**
	 * Step 21 another key on record fails.
	 *
	 * @return void
	 */
	public function test_step_21_another_key_on_record_fails(): void {
		$device = $this->registered();
		$other  = new Authenticator();
		$stored = new StoredPasskey( $device->id, $other->stored()->public_key, 0, false, $this->handle );

		$this->assertFails( Reason::BadSignature, fn() => $this->sign_in( $device, stored: $stored ) );
	}

	/**
	 * Step 22 a counter that does not rise is a clone.
	 *
	 * @return void
	 */
	public function test_step_22_a_counter_that_does_not_rise_is_a_clone(): void {
		$device = new Authenticator( Algorithm::ES256, false, true );
		$this->register( $device );

		$this->assertFails( Reason::Cloned, fn() => $this->sign_in( $device, stored: $device->stored( 5 ) ) );
		$this->assertFails( Reason::Cloned, fn() => $this->sign_in( $device, array( 'count' => 0 ), $device->stored( 3 ) ) );
	}

	/**
	 * Step 22 zero counters are never a clone.
	 *
	 * @return void
	 */
	public function test_step_22_zero_counters_are_never_a_clone(): void {
		$device = $this->registered();

		$this->assertSame( 0, $this->sign_in( $device )->sign_count );
		$this->assertSame( 0, $this->sign_in( $device )->sign_count );
	}

	/**
	 * A device registered to the account.
	 *
	 * @return Authenticator
	 */
	private function registered(): Authenticator {
		$device = new Authenticator();
		$this->register( $device );

		return $device;
	}
}
