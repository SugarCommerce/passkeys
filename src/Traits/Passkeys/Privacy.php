<?php
/**
 * Passkeys in WordPress's personal data tools.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Traits\Passkeys;

use SugarCommerce\Passkeys\Models\Passkey;
use SugarCommerce\Privacy\PersonalData;
use WP_User;

/**
 * Tools → Export Personal Data lists an account's passkeys: the name each
 * was given, what made it, when it was added and last used. Never the key.
 *
 * Tools → Erase Personal Data keeps them, and tells the screen why. A
 * passkey is how the account signs in, as its password is, and WordPress's
 * erasure leaves the account and its password where they are: a tool run
 * over somebody's comments must not shut them out of an account whose
 * password has been stopped. They go with the account
 * ({@see \SugarCommerce\Passkeys\Passkeys::forget_user()}), when their owner
 * revokes them, or -- for a site that wants an erasure to take them -- when
 * the `{context}_passkey_erase` filter answers true.
 *
 * The privacy policy guide is given words that say all of that.
 *
 * Through sugarcommerce/privacy, so an add-on's own rows join in on the
 * `{context}_personal_data_groups` filter.
 *
 * @since 1.0.0
 */
trait Privacy {

	/**
	 * Hook into the personal data tools and the privacy policy guide.
	 *
	 * The tools are told on `init`: their labels are translated, and core
	 * complains of a translation asked for sooner.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private function answer_for_personal_data(): void {
		if ( did_action( 'init' ) ) {
			$this->register_personal_data();
		} else {
			add_action( 'init', array( $this, 'register_personal_data' ), 0 );
		}

		add_action( 'admin_init', array( $this, 'suggest_privacy_policy' ) );
	}

	/**
	 * Tell WordPress's export and erasure tools about passkeys.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_personal_data(): void {
		( new PersonalData( $this->context, '', $this->personal_data_groups() ) )->register();
	}

	/**
	 * Passkeys, as sugarcommerce/privacy is told about them.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function personal_data_groups(): array {
		return array(
			'passkeys' => array(
				'label'            => __( 'Passkeys', 'sugarcommerce' ),
				'description'      => __( 'The passkeys this account can sign in with. The secret half of a passkey never leaves the device or password manager that holds it, so it is not here.', 'sugarcommerce' ),
				'find'             => array( $this, 'personal_passkeys' ),
				'fields'           => array(
					'name'  => array(
						'label' => __( 'Name', 'sugarcommerce' ),
						'value' => static fn ( array $columns, Passkey $passkey ): string => $passkey->name,
					),
					'made'  => array(
						'label' => __( 'Made by', 'sugarcommerce' ),
						'value' => static fn ( array $columns, Passkey $passkey ): string => $passkey->provider(),
					),
					'added' => array(
						'label' => __( 'Added', 'sugarcommerce' ),
						'value' => fn ( array $columns, Passkey $passkey ): string => $this->personal_date( $passkey->created_at ),
					),
					'used'  => array(
						'label' => __( 'Last used', 'sugarcommerce' ),
						'value' => fn ( array $columns, Passkey $passkey ): string => $this->personal_date( $passkey->last_used_at ),
					),
				),
				'erase'            => array( $this, 'erase_personal_passkeys' ),
				'retained_message' => __( 'Passkeys were kept: they are how this account signs in, as its password is. They are removed when the account is deleted, or when its owner revokes them.', 'sugarcommerce' ),
			),
		);
	}

	/**
	 * The passkeys of the account an email address belongs to.
	 *
	 * An account holds a handful, so there is one page.
	 *
	 * @since 1.0.0
	 *
	 * @param string $email The address the request is for.
	 * @param int    $page  The page, from 1.
	 *
	 * @return list<Passkey>
	 */
	public function personal_passkeys( string $email, int $page = 1 ): array {
		$user = get_user_by( 'email', $email );

		return $user instanceof WP_User && 1 === $page ? array_values( $this->store->for_user( $user->ID ) ) : array();
	}

	/**
	 * Answer an erasure request: keep the account's way in, and say so --
	 * or take it, on a site that has asked for that.
	 *
	 * @since 1.0.0
	 *
	 * @param string $email The address the request is for.
	 *
	 * @return array{removed: int, retained: int}
	 */
	public function erase_personal_passkeys( string $email ): array {
		$user = get_user_by( 'email', $email );

		if ( ! $user instanceof WP_User ) {
			return array(
				'removed'  => 0,
				'retained' => 0,
			);
		}

		$count = count( $this->store->for_user( $user->ID ) );

		/**
		 * Filters whether an erasure request removes the account's
		 * passkeys, recovery codes and choices. Off by default: with its
		 * password stopped, the account could no longer be signed in to.
		 *
		 * @since 1.0.0
		 *
		 * @param bool    $erase Whether to remove them. Default false.
		 * @param WP_User $user  The account.
		 */
		if ( true !== apply_filters( $this->context . '_passkey_erase', false, $user ) ) {
			return array(
				'removed'  => 0,
				'retained' => $count,
			);
		}

		$this->forget_user( $user->ID );

		return array(
			'removed'  => $count,
			'retained' => 0,
		);
	}

	/**
	 * Suggest words for the site's privacy policy.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function suggest_privacy_policy(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$text = '<p>' . esc_html__( 'If you add a passkey to your account, we keep its public key, the name you give it, the kind of device or password manager that made it, and when it was added and last used. The secret half of a passkey never leaves your device or password manager, and your fingerprint or face is never sent to us.', 'sugarcommerce' ) . '</p>'
			. '<p>' . esc_html__( 'A passkey is kept until you revoke it or your account is deleted. It is listed in an export of your personal data.', 'sugarcommerce' ) . '</p>';

		wp_add_privacy_policy_content( __( 'Passkeys', 'sugarcommerce' ), wp_kses_post( $text ) );
	}

	/**
	 * A stored moment as the site writes dates, for an export.
	 *
	 * @since 1.0.0
	 *
	 * @param string $stored `Y-m-d H:i:s`, UTC; '' for never.
	 *
	 * @return string
	 */
	private function personal_date( string $stored ): string {
		$time = '' === $stored ? false : strtotime( $stored . ' UTC' );

		if ( false === $time ) {
			return __( 'Never', 'sugarcommerce' );
		}

		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
	}
}
