<?php
/**
 * The credential as posted.
 *
 * @package SugarCommerce\Passkeys
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Tests\Protocol;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Passkeys\Failure;
use SugarCommerce\Passkeys\Protocol\Credential;
use SugarCommerce\Passkeys\Reason;

/**
 * A credential is small, however it arrives: the limit holds for JSON and
 * for the decoded form a REST request hands over alike.
 */
final class CredentialTest extends TestCase {

	/**
	 * One with a megabyte in a field is refused before any of it is read,
	 * as JSON and decoded: the CBOR in it would cost a hundred times its
	 * size in memory.
	 *
	 * @return void
	 */
	public function test_a_credential_too_large_is_refused_however_it_arrives(): void {
		$data = $this->credential( array( 'attestationObject' => str_repeat( 'A', Credential::MAX_JSON ) ) );

		foreach ( array( fn() => Credential::from_array( $data ), fn() => Credential::from_json( (string) json_encode( $data ) ) ) as $read ) {
			try {
				$read();
				$this->fail( 'Read it.' );
			} catch ( Failure $failure ) {
				$this->assertSame( Reason::Malformed, $failure->reason );
				$this->assertStringContainsString( 'too large', $failure->getMessage() );
			}
		}
	}

	/**
	 * The size is all the text in it, nested lists included.
	 *
	 * @return void
	 */
	public function test_the_size_counts_every_field(): void {
		$data = $this->credential( array( 'transports' => array_fill( 0, 9, str_repeat( 'x', 8000 ) ) ) );

		$this->expectException( Failure::class );
		$this->expectExceptionMessage( 'too large' );

		Credential::from_array( $data );
	}

	/**
	 * One of an ordinary size is read.
	 *
	 * @return void
	 */
	public function test_an_ordinary_one_is_read(): void {
		$credential = Credential::from_array( $this->credential( array( 'clientDataJSON' => 'e30' ) ) );

		$this->assertSame( 'id', $credential->id );
		$this->assertSame( '{}', $credential->binary( 'clientDataJSON' ) );
	}

	/**
	 * A failure's detail may quote what was posted, and goes to logs: it is
	 * kept short and to printable ASCII.
	 *
	 * @return void
	 */
	public function test_a_failures_detail_is_kept_short_and_printable(): void {
		$failure = new Failure( Reason::WrongOrigin, "https://evil.example\n[fake log line]\x00" . str_repeat( 'x', 5000 ) );

		$this->assertStringNotContainsString( "\n", $failure->getMessage() );
		$this->assertStringNotContainsString( "\x00", $failure->getMessage() );
		$this->assertStringContainsString( 'https://evil.example?[fake log line]?xxx', $failure->getMessage() );
		$this->assertLessThanOrEqual( Failure::MAX_DETAIL + strlen( Reason::WrongOrigin->value . ': ' ), strlen( $failure->getMessage() ) );
	}

	/**
	 * A credential's decoded JSON.
	 *
	 * @param array<string, mixed> $response Its `response`.
	 *
	 * @return array<string, mixed>
	 */
	private function credential( array $response ): array {
		return array(
			'type'     => 'public-key',
			'id'       => 'aWQ',
			'rawId'    => 'aWQ',
			'response' => $response,
		);
	}
}
