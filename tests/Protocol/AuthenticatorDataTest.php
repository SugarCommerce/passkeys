<?php
/**
 * Authenticator data.
 *
 * @package SugarCommerce\Passkeys
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Tests\Protocol;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Passkeys\Failure;
use SugarCommerce\Passkeys\Protocol\AuthenticatorData as Data;
use SugarCommerce\Passkeys\Reason;
use SugarCommerce\Passkeys\Tests\Support\Authenticator;
use SugarCommerce\Passkeys\Tests\Support\CborWriter;

/**
 * Read strictly: the flags must match what follows, and nothing may trail.
 */
final class AuthenticatorDataTest extends TestCase {

	/**
	 * It reads the fixed part.
	 *
	 * @return void
	 */
	public function test_it_reads_the_fixed_part(): void {
		$data = Data::parse( $this->head( Data::USER_PRESENT | Data::BACKUP_ELIGIBLE, 7 ) );

		$this->assertSame( hash( 'sha256', 'example.com', true ), $data->rp_id_hash );
		$this->assertTrue( $data->has( Data::USER_PRESENT ) );
		$this->assertFalse( $data->has( Data::USER_VERIFIED ) );
		$this->assertSame( 7, $data->sign_count );
		$this->assertNull( $data->credential_id );
		$this->assertSame( '', $data->aaguid() );
	}

	/**
	 * It reads attested credential data.
	 *
	 * @return void
	 */
	public function test_it_reads_attested_credential_data(): void {
		$key  = CborWriter::encode( ( new Authenticator() )->cose() );
		$data = Data::parse( $this->head( Data::USER_PRESENT | Data::ATTESTED_DATA ) . $this->attested( 'cred', $key ) );

		$this->assertSame( 'cred', $data->credential_id );
		$this->assertSame( $key, $data->public_key );
		$this->assertSame( Authenticator::AAGUID, $data->aaguid() );
	}

	/**
	 * It reads extensions.
	 *
	 * @return void
	 */
	public function test_it_reads_extensions(): void {
		$data = Data::parse( $this->head( Data::USER_PRESENT | Data::EXTENSIONS ) . CborWriter::encode( array( 'credProtect' => 2 ) ) );

		$this->assertTrue( $data->has( Data::EXTENSIONS ) );
	}

	/**
	 * Under 37 bytes is refused.
	 *
	 * @return void
	 */
	public function test_under_37_bytes_is_refused(): void {
		$this->assertRefused( substr( $this->head( Data::USER_PRESENT ), 0, 36 ) );
	}

	/**
	 * Bytes after the data are refused.
	 *
	 * @return void
	 */
	public function test_bytes_after_the_data_are_refused(): void {
		$this->assertRefused( $this->head( Data::USER_PRESENT ) . "\x00" );
	}

	/**
	 * The attested flag without a credential is refused.
	 *
	 * @return void
	 */
	public function test_the_attested_flag_without_a_credential_is_refused(): void {
		$this->assertRefused( $this->head( Data::USER_PRESENT | Data::ATTESTED_DATA ) );
	}

	/**
	 * A credential without the attested flag is refused.
	 *
	 * @return void
	 */
	public function test_a_credential_without_the_attested_flag_is_refused(): void {
		$key = CborWriter::encode( ( new Authenticator() )->cose() );

		$this->assertRefused( $this->head( Data::USER_PRESENT ) . $this->attested( 'cred', $key ) );
	}

	/**
	 * The extensions flag without extensions is refused.
	 *
	 * @return void
	 */
	public function test_the_extensions_flag_without_extensions_is_refused(): void {
		$this->assertRefused( $this->head( Data::USER_PRESENT | Data::EXTENSIONS ) );
	}

	/**
	 * An empty credential ID is refused.
	 *
	 * @return void
	 */
	public function test_an_empty_credential_id_is_refused(): void {
		$key = CborWriter::encode( ( new Authenticator() )->cose() );

		$this->assertRefused( $this->head( Data::USER_PRESENT | Data::ATTESTED_DATA ) . $this->attested( '', $key ) );
	}

	/**
	 * A credential ID longer than the data is refused.
	 *
	 * @return void
	 */
	public function test_a_credential_id_longer_than_the_data_is_refused(): void {
		$this->assertRefused( $this->head( Data::USER_PRESENT | Data::ATTESTED_DATA ) . hex2bin( str_replace( '-', '', Authenticator::AAGUID ) ) . pack( 'n', 64 ) . 'short' );
	}

	/**
	 * The fixed 37 bytes.
	 *
	 * @param int $flags The flags.
	 * @param int $count The counter.
	 *
	 * @return string
	 */
	private function head( int $flags, int $count = 0 ): string {
		return hash( 'sha256', 'example.com', true ) . chr( $flags ) . pack( 'N', $count );
	}

	/**
	 * Attested credential data.
	 *
	 * @param string $id  The credential ID.
	 * @param string $key The COSE key.
	 *
	 * @return string
	 */
	private function attested( string $id, string $key ): string {
		return hex2bin( str_replace( '-', '', Authenticator::AAGUID ) ) . pack( 'n', strlen( $id ) ) . $id . $key;
	}

	/**
	 * Assert some bytes are refused as malformed.
	 *
	 * @param string $bytes The bytes.
	 *
	 * @return void
	 */
	private function assertRefused( string $bytes ): void {
		$this->expectExceptionObject( new Failure( Reason::Malformed ) );

		Data::parse( $bytes );
	}
}
