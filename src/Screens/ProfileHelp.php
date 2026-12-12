<?php
/**
 * A Passkeys tab in the Help panel of the profile and Edit User screens.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Screens;

/**
 * Beside core's own Overview tab: what the Passkeys section does, told to
 * the account's owner on their profile, and to an administrator on
 * someone else's.
 *
 * @since 1.0.0
 */
final class ProfileHelp {

	/**
	 * Add the tab when either screen loads.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function hooks(): void {
		add_action( 'load-profile.php', array( self::class, 'own' ) );
		add_action( 'load-user-edit.php', array( self::class, 'someone_elses' ) );
	}

	/**
	 * Your own profile.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function own(): void {
		self::add(
			array(
				__( 'A passkey signs you in with your face, fingerprint or screen lock instead of a password. It only works on this site, so a fake login page cannot collect it.', 'sugarcommerce' ),
				__( 'Choose Add Passkey on the device you want to sign in with. Add one on each device you use, or save it in a password manager that syncs, such as Apple Passwords or Google Password Manager.', 'sugarcommerce' ),
				__( 'Rename or revoke a passkey under Manage. Revoking one also signs out anywhere it is signed in.', 'sugarcommerce' ),
				__( 'Make recovery codes and keep them somewhere safe. If you lose every passkey, type one in the password box on the login page. Each code works once.', 'sugarcommerce' ),
			)
		);
	}

	/**
	 * Someone else's profile, for an administrator.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function someone_elses(): void {
		self::add(
			array(
				__( 'The Passkeys section lists the passkeys this person signs in with. Only they can add one, from their own device. To help them start, select them on the Users screen and choose Send passkey invite.', 'sugarcommerce' ),
				__( 'Revoke a passkey they have lost: it stops signing in and anywhere it is signed in is signed out.', 'sugarcommerce' ),
				__( 'If they lost every passkey and have no recovery code, revoke all of their passkeys. Their password works again, and they can set a new one with "Lost your password?" on the login page.', 'sugarcommerce' ),
			)
		);
	}

	/**
	 * The tab itself.
	 *
	 * @param array<int, string> $paragraphs What it says.
	 *
	 * @return void
	 */
	private static function add( array $paragraphs ): void {
		$screen = get_current_screen();

		if ( null === $screen ) {
			return;
		}

		$screen->add_help_tab(
			array(
				'id'       => 'sc-passkeys',
				'title'    => __( 'Passkeys', 'sugarcommerce' ),
				// After core's Overview, which stays the tab that opens first.
				'priority' => 20,
				'content'  => implode( '', array_map( static fn( string $text ): string => '<p>' . esc_html( $text ) . '</p>', $paragraphs ) ),
			)
		);
	}
}
