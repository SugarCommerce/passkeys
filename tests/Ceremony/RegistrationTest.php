<?php
/**
 * Registration: WebAuthn Level 3, section 7.1.
 *
 * @package SugarCommerce\Passkeys
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Tests\Ceremony;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SugarCommerce\Passkeys\Ceremony\Registration;
use SugarCommerce\Passkeys\Cose\Algorithm;
use SugarCommerce\Passkeys\Encoding\ByteString;
use SugarCommerce\Passkeys\Protocol\AuthenticatorData as Data;
use SugarCommerce\Passkeys\Protocol\Credential;
use SugarCommerce\Passkeys\Reason;
use SugarCommerce\Passkeys\Tests\Support\Authenticator;
use SugarCommerce\Passkeys\Tests\Support\Site;

/**
 * One test per step of section 7.1 this server makes, named for it, and
 * a passing registration for every key type and kind of passkey.
 */
final class RegistrationTest extends TestCase {

	use Site;

	/**
	 * Every algorithm, synced and not.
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
	 * A passkey registers.
	 *
	 * @return void
	 */
	#[DataProvider( 'devices' )]
	public function test_a_passkey_registers( Algorithm $algorithm, bool $syncs ): void {
		$device  = new Authenticator( $algorithm, $syncs );
		$passkey = $this->register( $device );

		$this->assertSame( $device->id, $passkey->credential_id );
		$this->assertSame( $algorithm, $passkey->algorithm );
		$this->assertSame( Authenticator::AAGUID, $passkey->aaguid );
		$this->assertSame( $syncs, $passkey->backup_eligible );
		$this->assertSame( $syncs, $passkey->backed_up );
		$this->assertSame( array( 'internal', 'hybrid' ), $passkey->transports );
		$this->assertSame( $syncs ? 'platform' : 'cross-platform', $passkey->attachment );
	}

	/**
	 * Step 3 the response is an attestation.
	 *
	 * @return void
	 */
	public function test_step_3_the_response_is_an_attestation(): void {
		$posted = ( new Authenticator() )->register( self::RP_ID, self::ORIGIN, $this->challenge, $this->handle );
		unset( $posted['response']['attestationObject'] );

		$this->assertFails( Reason::Malformed, fn() => Registration::verify( Credential::from_array( $posted ), $this->expected() ) );
	}

	/**
	 * Step 7 type is webauthn create.
	 *
	 * @return void
	 */
	public function test_step_7_type_is_webauthn_create(): void {
		$this->assertFails( Reason::WrongType, fn() => $this->register( new Authenticator(), array( 'client' => array( 'type' => 'webauthn.get' ) ) ) );
	}

	/**
	 * Step 8 challenge is the one issued.
	 *
	 * @return void
	 */
	public function test_step_8_challenge_is_the_one_issued(): void {
		$this->assertFails( Reason::WrongChallenge, fn() => $this->register( new Authenticator(), array( 'client' => array( 'challenge' => 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA' ) ) ) );
	}

	/**
	 * Step 9 origin is the sites.
	 *
	 * @return void
	 */
	public function test_step_9_origin_is_the_sites(): void {
		foreach ( array( 'https://evil.example', 'https://example.com.evil.example', 'http://example.com', 'https://example.com:8443', 'https://sub.example.com' ) as $origin ) {
			$this->assertFails( Reason::WrongOrigin, fn() => $this->register( new Authenticator(), array( 'client' => array( 'origin' => $origin ) ) ) );
		}
	}

	/**
	 * Step 10 not from another sites frame.
	 *
	 * @return void
	 */
	public function test_step_10_not_from_another_sites_frame(): void {
		$this->assertFails( Reason::CrossOrigin, fn() => $this->register( new Authenticator(), array( 'client' => array( 'crossOrigin' => true ) ) ) );
	}

	/**
	 * Step 11 no top origin unless framing is allowed.
	 *
	 * @return void
	 */
	public function test_step_11_no_top_origin_unless_framing_is_allowed(): void {
		$this->assertFails( Reason::CrossOrigin, fn() => $this->register( new Authenticator(), array( 'client' => array( 'topOrigin' => 'https://evil.example' ) ) ) );
	}

	/**
	 * Step 13 the attestation object is valid CBOR.
	 *
	 * @return void
	 */
	public function test_step_13_the_attestation_object_is_valid_cbor(): void {
		$posted = ( new Authenticator() )->register( self::RP_ID, self::ORIGIN, $this->challenge, $this->handle );
		$posted['response']['attestationObject'] = 'oWNmbXRkbm9uZQ'; // { "fmt": "none" } and nothing else.

		$this->assertFails( Reason::Malformed, fn() => Registration::verify( Credential::from_array( $posted ), $this->expected() ) );
	}

	/**
	 * Step 14 scoped to this site.
	 *
	 * @return void
	 */
	public function test_step_14_scoped_to_this_site(): void {
		$this->assertFails( Reason::WrongSite, fn() => $this->register( new Authenticator(), array( 'rp_id' => 'evil.example' ) ) );
	}

	/**
	 * Step 15 the user was present.
	 *
	 * @return void
	 */
	public function test_step_15_the_user_was_present(): void {
		$this->assertFails( Reason::NotPresent, fn() => $this->register( new Authenticator(), array( 'flags' => Data::USER_VERIFIED ) ) );
	}

	/**
	 * Step 16 the user was verified.
	 *
	 * @return void
	 */
	public function test_step_16_the_user_was_verified(): void {
		$this->assertFails( Reason::NotVerified, fn() => $this->register( new Authenticator(), array( 'flags' => Data::USER_PRESENT ) ) );
	}

	/**
	 * Step 16 verification can be waived.
	 *
	 * @return void
	 */
	public function test_step_16_verification_can_be_waived(): void {
		$passkey = $this->register( new Authenticator(), array( 'flags' => Data::USER_PRESENT ), false );

		$this->assertNotSame( '', $passkey->credential_id );
	}

	/**
	 * Step 17 not backed UP unless it can be.
	 *
	 * @return void
	 */
	public function test_step_17_not_backed_up_unless_it_can_be(): void {
		$this->assertFails( Reason::BackupFlags, fn() => $this->register( new Authenticator(), array( 'flags' => Data::USER_PRESENT | Data::USER_VERIFIED | Data::BACKED_UP ) ) );
	}

	/**
	 * Step 20 an algorithm the site offered.
	 *
	 * @return void
	 */
	public function test_step_20_an_algorithm_the_site_offered(): void {
		$es384 = array(
			1  => 2,
			3  => -35,
			-1 => 2,
			-2 => new ByteString( random_bytes( 48 ) ),
			-3 => new ByteString( random_bytes( 48 ) ),
		);

		$this->assertFails( Reason::UnsupportedAlgorithm, fn() => $this->register( new Authenticator(), array( 'cose' => $es384 ) ) );
	}

	/**
	 * Step 24 any attestation format is accepted as none.
	 *
	 * @return void
	 */
	public function test_step_24_any_attestation_format_is_accepted_as_none(): void {
		$passkey = $this->register(
			new Authenticator(),
			array(
				'fmt'     => 'packed',
				'attStmt' => array(
					'alg' => -7,
					'sig' => new ByteString( random_bytes( 70 ) ),
				),
			)
		);

		$this->assertSame( Algorithm::ES256, $passkey->algorithm );
	}

	/**
	 * Step 25 credential ID at most 1023 bytes.
	 *
	 * @return void
	 */
	public function test_step_25_credential_id_at_most_1023_bytes(): void {
		$this->assertFails( Reason::Malformed, fn() => $this->register( new Authenticator(), array( 'credential' => str_repeat( 'x', 1024 ) ) ) );
	}

	/**
	 * The reported ID is the attested one.
	 *
	 * @return void
	 */
	public function test_the_reported_id_is_the_attested_one(): void {
		$this->assertFails( Reason::WrongCredential, fn() => $this->register( new Authenticator(), array( 'id' => random_bytes( 16 ) ) ) );
	}
}
