<?php
/**
 * The site's rule for passwords.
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
 * Who must use passkeys (`passwords`) and the switch that turns every rule
 * off (`allow_passwords`).
 *
 * **On a multisite network a role counts wherever the account has it.** A
 * sign-in cookie made on one site of a network opens the others, so a rule
 * for administrators that one site could be signed in around would be no
 * rule: an account that is an administrator on any site of the network is
 * one here, and a super admin is one everywhere.
 *
 * @since 1.0.0
 */
trait PasswordRule {

	/**
	 * Whether the account's role must use passkeys.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user The account.
	 *
	 * @return bool
	 */
	public function required( WP_User $user ): bool {
		$rule = $this->password_rule();

		return 'roles' === $rule['mode'] && array() !== array_intersect( $this->roles_everywhere( $user ), $rule['roles'] );
	}

	/**
	 * The site's rule, from the `passwords` setting.
	 *
	 * @return array{mode: string, roles: string[]}
	 */
	private function password_rule(): array {
		$rule  = $this->settings['passwords'] ?? array();
		$rule  = is_callable( $rule ) ? $rule() : $rule;
		$rule  = is_array( $rule ) ? $rule : array();
		$mode  = in_array( $rule['mode'] ?? '', array( 'personal', 'roles' ), true ) ? $rule['mode'] : 'allowed';
		$roles = array_values( array_filter( (array) ( $rule['roles'] ?? array() ), 'is_string' ) );

		return array(
			'mode'  => $mode,
			'roles' => $roles,
		);
	}

	/**
	 * Whether every rule is off: the `allow_passwords` setting.
	 *
	 * @return bool
	 */
	private function override(): bool {
		$override = $this->settings['allow_passwords'] ?? false;

		return (bool) ( is_callable( $override ) ? $override() : $override );
	}

	/**
	 * Every role an account has: on this site, or on a network every site's.
	 *
	 * @param WP_User $user The account.
	 *
	 * @return string[]
	 */
	private function roles_everywhere( WP_User $user ): array {
		$roles = $user->roles;

		if ( ! is_multisite() ) {
			return $roles;
		}

		if ( is_super_admin( $user->ID ) ) {
			$roles[] = 'administrator';
		}

		global $wpdb;

		// Read from each site's capabilities meta: no switch_to_blog() per site.
		foreach ( array_keys( get_blogs_of_user( $user->ID ) ) as $site_id ) {
			$caps  = get_user_meta( $user->ID, $wpdb->get_blog_prefix( $site_id ) . 'capabilities', true );
			$roles = array_merge( $roles, is_array( $caps ) ? array_keys( array_filter( $caps ) ) : array() );
		}

		return array_values( array_unique( $roles ) );
	}
}
