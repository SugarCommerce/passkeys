<?php
/**
 * Whether to suggest a passkey to someone who has none.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Traits\Passkeys;

use WP_User;

/**
 * Someone with no passkey is asked to add one: gently (`suggest`), or,
 * when their role signs in with passkeys only, plainly (`required`).
 * "Not now" puts it off -- 30 days for a suggestion, a day when it is
 * required -- in user meta `{context}_nudge`.
 *
 * Off with the `nudge` setting false, or a callable given the account
 * answering false.
 *
 * @since 1.0.0
 */
trait Nudging {

	/**
	 * The user meta holding when the suggestion may show again.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function nudge_key(): string {
		return $this->context . '_nudge';
	}

	/**
	 * What to say to this account: '' for nothing, `suggest` or `required`.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user The account.
	 *
	 * @return string
	 */
	public function nudge( WP_User $user ): string {
		$on = $this->settings['nudge'] ?? true;

		if ( ! $user->exists() || ! ( is_callable( $on ) ? $on( $user ) : $on ) ) {
			return '';
		}

		if ( ( $this->counts( array( $user->ID ) )[ $user->ID ] ?? 0 ) > 0 ) {
			return '';
		}

		if ( (int) get_user_meta( $user->ID, $this->nudge_key(), true ) > time() ) {
			return '';
		}

		return $this->required( $user ) ? 'required' : 'suggest';
	}

	/**
	 * Not now: put the suggestion off.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user The account.
	 *
	 * @return void
	 */
	public function snooze_nudge( WP_User $user ): void {
		$days = $this->required( $user ) ? 1 : 30;

		/**
		 * Filter how many days "Not now" puts the suggestion off.
		 *
		 * @param int     $days 30, or 1 when the role needs a passkey.
		 * @param WP_User $user The account.
		 *
		 * @since 1.0.0
		 */
		$days = max( 1, (int) apply_filters( $this->context . '_nudge_snooze_days', $days, $user ) );

		update_user_meta( $user->ID, $this->nudge_key(), time() + $days * DAY_IN_SECONDS );
	}
}
