<?php
/**
 * Recovery codes.
 *
 * @package SugarCommerce\Passkeys\Tests
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Tests;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Passkeys\RecoveryCodes;

/**
 * Made, used once, gone.
 */
final class RecoveryCodesTest extends TestCase {

	/**
	 * The codes under test.
	 */
	private RecoveryCodes $codes;

	/**
	 * Start clean.
	 */
	protected function setUp(): void {
		ts_reset();
		$this->codes = new RecoveryCodes( 'test' );
	}

	/**
	 * It makes ten distinct codes and keeps only hashes.
	 *
	 * @return void
	 */
	public function test_it_makes_ten_distinct_codes_and_keeps_only_hashes(): void {
		$made = $this->codes->generate( 7 );

		$this->assertCount( RecoveryCodes::COUNT, $made );
		$this->assertCount( RecoveryCodes::COUNT, array_unique( $made ) );
		$this->assertSame( RecoveryCodes::COUNT, $this->codes->remaining( 7 ) );

		foreach ( $made as $code ) {
			$this->assertMatchesRegularExpression( '/^[2-9a-hjkmnp-z]{5}-[2-9a-hjkmnp-z]{5}$/', $code );
		}

		$kept = implode( ' ', get_user_meta( 7, 'test_recovery_code' ) );

		foreach ( $made as $code ) {
			$this->assertStringNotContainsString( str_replace( '-', '', $code ), $kept );
		}
	}

	/**
	 * A code works once.
	 *
	 * @return void
	 */
	public function test_a_code_works_once(): void {
		$made = $this->codes->generate( 7 );

		$this->assertTrue( $this->codes->use( 7, $made[3] ) );
		$this->assertSame( RecoveryCodes::COUNT - 1, $this->codes->remaining( 7 ) );
		$this->assertFalse( $this->codes->use( 7, $made[3] ) );
	}

	/**
	 * It reads a code however it is typed.
	 *
	 * @return void
	 */
	public function test_it_reads_a_code_however_it_is_typed(): void {
		$made = $this->codes->generate( 7 );

		$this->assertTrue( $this->codes->use( 7, '  ' . strtoupper( str_replace( '-', ' ', $made[0] ) ) ) );
		$this->assertTrue( $this->codes->use( 7, str_replace( '-', '', $made[1] ) ) );
	}

	/**
	 * It refuses another accounts code and anything not a code.
	 *
	 * @return void
	 */
	public function test_it_refuses_another_accounts_code_and_anything_not_a_code(): void {
		$mine   = $this->codes->generate( 7 );
		$theirs = $this->codes->generate( 8 );

		$this->assertFalse( $this->codes->use( 7, $theirs[0] ) );
		$this->assertFalse( $this->codes->use( 7, 'hunter2' ) );
		$this->assertFalse( $this->codes->use( 7, '' ) );
		$this->assertFalse( $this->codes->use( 7, substr( $mine[0], 0, -1 ) ) );
		$this->assertSame( '', RecoveryCodes::normalize( 'abcde-fghi0' ) );
		$this->assertSame( RecoveryCodes::COUNT, $this->codes->remaining( 7 ) );
	}

	/**
	 * New codes replace the old ones.
	 *
	 * @return void
	 */
	public function test_new_codes_replace_the_old_ones(): void {
		$old = $this->codes->generate( 7 );
		$new = $this->codes->generate( 7 );

		$this->assertSame( RecoveryCodes::COUNT, $this->codes->remaining( 7 ) );
		$this->assertFalse( $this->codes->use( 7, $old[0] ) );
		$this->assertTrue( $this->codes->use( 7, $new[0] ) );

		$this->codes->clear( 7 );
		$this->assertSame( 0, $this->codes->remaining( 7 ) );
	}
}
