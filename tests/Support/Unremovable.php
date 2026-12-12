<?php
/**
 * A store that keeps what it is asked to remove.
 *
 * @package SugarCommerce\Passkeys
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Tests\Support;

use SugarCommerce\Passkeys\Models\Passkey;
use SugarCommerce\Passkeys\Store;
use SugarCommerce\Passkeys\Stores\Memory;

/**
 * A memory store whose remove() fails, as a database that could not be
 * written to would: everything else is the memory store's.
 */
final class Unremovable implements Store {

	/**
	 * Where the passkeys really are.
	 */
	private Memory $store;

	/**
	 * Make one, empty.
	 */
	public function __construct() {
		$this->store = new Memory();
	}

	/** {@inheritDoc} */
	public function find( string $credential_id ): ?Passkey {
		return $this->store->find( $credential_id );
	}

	/** {@inheritDoc} */
	public function any(): bool {
		return $this->store->any();
	}

	/** {@inheritDoc} */
	public function counts( array $user_ids ): array {
		return $this->store->counts( $user_ids );
	}

	/** {@inheritDoc} */
	public function get( int $id ): ?Passkey {
		return $this->store->get( $id );
	}

	/** {@inheritDoc} */
	public function for_user( int $user_id ): array {
		return $this->store->for_user( $user_id );
	}

	/** {@inheritDoc} */
	public function add( Passkey $passkey ): int {
		return $this->store->add( $passkey );
	}

	/** {@inheritDoc} */
	public function touch( int $id, int $sign_count, bool $backed_up, string $used_at ): bool {
		return $this->store->touch( $id, $sign_count, $backed_up, $used_at );
	}

	/** {@inheritDoc} */
	public function rename( int $id, string $name ): bool {
		return $this->store->rename( $id, $name );
	}

	/**
	 * Refuse.
	 *
	 * @param int $id The row.
	 *
	 * @return bool
	 */
	public function remove( int $id ): bool {
		return false;
	}

	/** {@inheritDoc} */
	public function remove_for_user( int $user_id ): int {
		return $this->store->remove_for_user( $user_id );
	}
}
