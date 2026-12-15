<?php
/**
 * An owner type for tests: customers kept in an array.
 *
 * @package SugarCommerce\Passkeys
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Tests\Owners;

use SugarCommerce\Passkeys\Owners\Owner;

/**
 * Customers by ID, each with a name, whether they are active, and a handle.
 */
final class Customers implements Owner {

	/**
	 * Customers: ID => [ email, active ].
	 *
	 * @var array<int, array{0: string, 1: bool}>
	 */
	public array $people = array();

	/**
	 * Handles kept, by ID.
	 *
	 * @var array<int, string>
	 */
	public array $handles = array();

	/**
	 * Make the type.
	 *
	 * @param string $type Its name.
	 */
	public function __construct( private readonly string $type = 'customer' ) {}

	/**
	 * Add a customer.
	 *
	 * @param int  $id     The ID.
	 * @param bool $active Whether they may sign in.
	 *
	 * @return int
	 */
	public function add( int $id, bool $active = true ): int {
		$this->people[ $id ] = array( 'customer' . $id . '@example.com', $active );

		return $id;
	}

	public function type(): string {
		return $this->type;
	}

	public function exists( int $id ): bool {
		return ( $this->people[ $id ][1] ?? false ) === true;
	}

	public function name( int $id ): string {
		return $this->people[ $id ][0] ?? '';
	}

	public function display_name( int $id ): string {
		return '';
	}

	public function handle( int $id ): string {
		return $this->handles[ $id ] ?? '';
	}

	public function keep_handle( int $id, string $handle ): void {
		$this->handles[ $id ] ??= $handle;
	}

	public function forget_handle( int $id ): void {
		unset( $this->handles[ $id ] );
	}
}
