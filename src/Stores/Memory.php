<?php
/**
 * Passkeys kept in an array.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Stores;

use SugarCommerce\Passkeys\Models\Passkey;
use SugarCommerce\Passkeys\Owners\Store as OwnerStore;
use SugarCommerce\Passkeys\Store;

/**
 * A store for tests, and the reference for what a table must do: a
 * credential ID is unique across every account. It is a store for an
 * owner type too (Owners\Store), where `owner_id` is the owner's ID.
 *
 * @since 1.0.0
 */
final class Memory implements Store, OwnerStore {

	/**
	 * The passkeys, by row.
	 *
	 * @var array<int, Passkey>
	 */
	private array $rows = array();

	/**
	 * The last row given out.
	 */
	private int $last = 0;

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.0.0
	 */
	public function find( string $credential_id ): ?Passkey {
		foreach ( $this->rows as $passkey ) {
			if ( hash_equals( $passkey->credential_id, $credential_id ) ) {
				return $passkey;
			}
		}

		return null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.0.0
	 */
	public function any(): bool {
		return array() !== $this->rows;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.0.0
	 */
	public function counts( array $owner_ids ): array {
		$counts = array();

		foreach ( $this->rows as $passkey ) {
			if ( in_array( $passkey->owner_id, $owner_ids, true ) ) {
				$counts[ $passkey->owner_id ] = ( $counts[ $passkey->owner_id ] ?? 0 ) + 1;
			}
		}

		return $counts;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get( int $id ): ?Passkey {
		return $this->rows[ $id ] ?? null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.0.0
	 */
	public function for_user( int $user_id ): array {
		$mine = array_filter( $this->rows, static fn( Passkey $passkey ): bool => $passkey->owner_id === $user_id );

		krsort( $mine );

		return array_values( $mine );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.0.0
	 */
	public function add( Passkey $passkey ): int {
		if ( null !== $this->find( $passkey->credential_id ) ) {
			return 0;
		}

		$id = ++$this->last;

		$this->rows[ $id ] = $this->with( $passkey, array( 'id' => $id ) );

		return $id;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.0.0
	 */
	public function touch( int $id, int $sign_count, bool $backed_up, string $used_at ): bool {
		return $this->change(
			$id,
			array(
				'sign_count'   => $sign_count,
				'backed_up'    => $backed_up,
				'last_used_at' => $used_at,
			)
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.0.0
	 */
	public function rename( int $id, string $name ): bool {
		return $this->change( $id, array( 'name' => $name ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.0.0
	 */
	public function remove( int $id ): bool {
		$had = isset( $this->rows[ $id ] );

		unset( $this->rows[ $id ] );

		return $had;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.0.0
	 */
	public function remove_for_user( int $user_id ): int {
		$mine = $this->for_user( $user_id );

		foreach ( $mine as $passkey ) {
			unset( $this->rows[ $passkey->id ] );
		}

		return count( $mine );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.1.0
	 */
	public function for_owner( int $owner_id ): array {
		return $this->for_user( $owner_id );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.1.0
	 */
	public function remove_for_owner( int $owner_id ): int {
		return $this->remove_for_user( $owner_id );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.1.0
	 */
	public function move( int $from, int $to ): int {
		$moved = 0;

		foreach ( $this->for_user( $from ) as $passkey ) {
			$this->change( $passkey->id, array( 'owner_id' => $to ) );
			++$moved;
		}

		return $moved;
	}

	/**
	 * Change some fields of a row.
	 *
	 * @param int                  $id      The row.
	 * @param array<string, mixed> $changes Field => value.
	 *
	 * @return bool
	 */
	private function change( int $id, array $changes ): bool {
		if ( ! isset( $this->rows[ $id ] ) ) {
			return false;
		}

		$this->rows[ $id ] = $this->with( $this->rows[ $id ], $changes );

		return true;
	}

	/**
	 * A copy of a passkey with some fields changed.
	 *
	 * @param Passkey              $passkey The passkey.
	 * @param array<string, mixed> $changes Field => value.
	 *
	 * @return Passkey
	 */
	private function with( Passkey $passkey, array $changes ): Passkey {
		return new Passkey( ...array_merge( get_object_vars( $passkey ), $changes ) );
	}
}
