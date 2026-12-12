<?php
/**
 * Responses recorded from real browsers and authenticators.
 *
 * @package SugarCommerce\Passkeys
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Tests\Ceremony;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SugarCommerce\Passkeys\Ceremony\Authentication;
use SugarCommerce\Passkeys\Ceremony\Expected;
use SugarCommerce\Passkeys\Ceremony\Registration;
use SugarCommerce\Passkeys\Cose\Algorithm;
use SugarCommerce\Passkeys\Encoding\Cbor;
use SugarCommerce\Passkeys\Models\StoredPasskey;
use SugarCommerce\Passkeys\Protocol\AuthenticatorData;
use SugarCommerce\Passkeys\Protocol\Credential;
use SugarCommerce\Passkeys\Reason;
use SugarCommerce\Passkeys\RelyingParty;
use SugarCommerce\Passkeys\Failure;
use SugarCommerce\Security\Base64Url;

/**
 * The verifier against output it did not make: every attestation format a
 * device sends (read for its key, the statement ignored), RSA from Windows
 * Hello, and recorded sign-ins with real signatures.
 *
 * From SimpleWebAuthn's suite; see tests/Fixtures/README.md.
 */
final class RecordedTest extends TestCase {

	private const string ORIGIN = 'https://dev.dontneeda.pw';

	/**
	 * Recorded registrations, and the key type each should give.
	 *
	 * @return array<string, array{string, Algorithm}>
	 */
	public static function registrations(): array {
		return array(
			'FIDO U2F security key'      => array( 'fido-u2f', Algorithm::ES256 ),
			'packed, self attestation'   => array( 'packed-self', Algorithm::ES256 ),
			'packed, X.509 attestation'  => array( 'packed-x5c', Algorithm::ES256 ),
			'none'                       => array( 'none', Algorithm::ES256 ),
			'none, RSA key'              => array( 'none-rsa', Algorithm::RS256 ),
			'Windows Hello TPM, RSA key' => array( 'tpm-rsa', Algorithm::RS256 ),
			'Android Key'                => array( 'android-key', Algorithm::ES256 ),
		);
	}

	/**
	 * A recorded registration verifies.
	 *
	 * @return void
	 */
	#[DataProvider( 'registrations' )]
	public function test_a_recorded_registration_verifies( string $name, Algorithm $algorithm ): void {
		$vector  = self::vector( $name );
		$passkey = Registration::verify( Credential::from_array( self::with_attested_id( $vector['response'] ) ), $this->expected( $vector ) );

		$this->assertSame( $algorithm, $passkey->algorithm );
	}

	/**
	 * A recorded registration fails for another challenge.
	 *
	 * @return void
	 */
	#[DataProvider( 'registrations' )]
	public function test_a_recorded_registration_fails_for_another_challenge( string $name, Algorithm $algorithm ): void {
		$vector              = self::vector( $name );
		$vector['challenge'] = Base64Url::encode( random_bytes( 32 ) );

		$this->expectExceptionObject( new Failure( Reason::WrongChallenge ) );

		Registration::verify( Credential::from_array( self::with_attested_id( $vector['response'] ) ), $this->expected( $vector ) );
	}

	/**
	 * A recorded unverified registration fails when verification is required.
	 *
	 * @return void
	 */
	public function test_a_recorded_unverified_registration_fails_when_verification_is_required(): void {
		$vector       = self::vector( 'tpm-rsa' );
		$vector['uv'] = true;

		$this->expectExceptionObject( new Failure( Reason::NotVerified ) );

		Registration::verify( Credential::from_array( self::with_attested_id( $vector['response'] ) ), $this->expected( $vector ) );
	}

	/**
	 * A recorded sign in verifies.
	 *
	 * @return void
	 */
	public function test_a_recorded_sign_in_verifies(): void {
		$vector    = self::vector( 'assertion' );
		$assertion = $this->sign_in( $vector, $vector['counter'] );

		$this->assertSame( 144, $assertion->sign_count );
	}

	/**
	 * A recorded first sign in with no counter verifies.
	 *
	 * @return void
	 */
	public function test_a_recorded_first_sign_in_with_no_counter_verifies(): void {
		$vector = self::vector( 'assertion-first-use' );

		$this->assertSame( 0, $this->sign_in( $vector, 0 )->sign_count );
	}

	/**
	 * A recorded sign in is a clone once its counter is seen.
	 *
	 * @return void
	 */
	public function test_a_recorded_sign_in_is_a_clone_once_its_counter_is_seen(): void {
		$vector = self::vector( 'assertion' );

		$this->expectExceptionObject( new Failure( Reason::Cloned, '144 after 144' ) );

		$this->sign_in( $vector, 144 );
	}

	/**
	 * A recorded signature fails under another key.
	 *
	 * @return void
	 */
	public function test_a_recorded_signature_fails_under_another_key(): void {
		$vector              = self::vector( 'assertion' );
		$vector['publicKey'] = self::vector( 'assertion-first-use' )['publicKey'];

		$this->expectExceptionObject( new Failure( Reason::BadSignature ) );

		$this->sign_in( $vector, 0 );
	}

	/**
	 * Verify a recorded sign-in. These predate user verification and user
	 * handles, so -- as a second factor would -- the passkey is offered by
	 * ID and verification is not required.
	 *
	 * @param array<string, mixed> $vector  The vector.
	 * @param int                  $counter The counter stored.
	 *
	 * @return \SugarCommerce\Passkeys\Models\Assertion
	 */
	private function sign_in( array $vector, int $counter ): \SugarCommerce\Passkeys\Models\Assertion {
		$credential = Credential::from_array( $vector['response'] );
		$stored     = new StoredPasskey( $credential->id, (string) Base64Url::decode( $vector['publicKey'] ), $counter, false, '' );

		return Authentication::verify( $credential, $this->expected( $vector ), $stored, array( $credential->id ) );
	}

	/**
	 * What a recorded ceremony expected.
	 *
	 * @param array<string, mixed> $vector The vector.
	 *
	 * @return Expected
	 */
	private function expected( array $vector ): Expected {
		$site = new RelyingParty( 'dev.dontneeda.pw', 'Test', array( self::ORIGIN ) );

		return new Expected( $site, (string) Base64Url::decode( $vector['challenge'] ), $vector['uv'] ?? false );
	}

	/**
	 * A recorded response with `id` set to the credential it attests.
	 *
	 * Two of SimpleWebAuthn's vectors carry a placeholder id ("aaa"); a
	 * browser always reports the attested one, and this server checks it.
	 *
	 * @param array<string, mixed> $response The response.
	 *
	 * @return array<string, mixed>
	 */
	private static function with_attested_id( array $response ): array {
		$object = Cbor::decode( (string) Base64Url::decode( rtrim( $response['response']['attestationObject'], '=' ) ) );
		$id     = Base64Url::encode( (string) AuthenticatorData::parse( $object['authData']->bytes )->credential_id );

		$response['id']    = $id;
		$response['rawId'] = $id;

		return $response;
	}

	/**
	 * One vector from the fixture.
	 *
	 * @param string $name Its key.
	 *
	 * @return array<string, mixed>
	 */
	private static function vector( string $name ): array {
		static $all = null;

		$all ??= json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/Fixtures/simplewebauthn.json' ), true );

		return $all[ $name ];
	}
}
