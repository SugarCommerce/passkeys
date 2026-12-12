<?php
/**
 * The admin notice asking someone with no passkey to add one.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Screens;

use SugarCommerce\Passkeys\Passkeys;

/**
 * A suggestion shows on the Dashboard only; when the person's role signs
 * in with passkeys only it shows on every admin screen. Never on the
 * profile, where the Passkeys section already is. "Not now" goes through
 * admin-post.php (`{context}_nudge_later`, nonced) and puts it off
 * (Passkeys::snooze_nudge()).
 *
 * @since 1.0.0
 */
final class Nudge {

	/**
	 * Make one.
	 *
	 * @since 1.0.0
	 *
	 * @param Passkeys $passkeys The engine: who to ask (Nudging).
	 * @param string   $context  The plugin's prefix.
	 */
	public function __construct(
		private readonly Passkeys $passkeys,
		private readonly string $context,
	) {}

	/**
	 * Hook in.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
		add_action( 'admin_post_' . $this->action(), array( $this, 'later' ) );
	}

	/**
	 * The notice, when there is one for this person on this screen.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render(): void {
		$kind   = $this->passkeys->nudge( wp_get_current_user() );
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$id     = $screen ? $screen->id : '';

		if ( '' === $kind || in_array( $id, array( 'profile', 'user-edit', 'profile-network' ), true ) ) {
			return;
		}

		if ( 'suggest' === $kind && ! in_array( $id, array( 'dashboard', 'dashboard-network' ), true ) ) {
			return;
		}

		Templates::loader( $this->context )->get(
			'nudge/notice',
			array(
				'kind'      => $kind,
				'add_url'   => admin_url( 'profile.php#passkeys' ),
				'later_url' => wp_nonce_url(
					add_query_arg(
						array(
							'action' => $this->action(),
							'back'   => rawurlencode( Templates::current_url() ),
						),
						admin_url( 'admin-post.php' )
					),
					$this->action()
				),
			)
		);
	}

	/**
	 * Not now: put it off and go back.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function later(): void {
		check_admin_referer( $this->action() );

		$this->passkeys->snooze_nudge( wp_get_current_user() );

		$back = isset( $_GET['back'] ) ? esc_url_raw( wp_unslash( (string) $_GET['back'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- esc_url_raw() is the sanitising; wp_safe_redirect() keeps it on this site.

		wp_safe_redirect( '' !== $back ? $back : admin_url() );
		exit;
	}

	/**
	 * The admin-post action, and its nonce's.
	 *
	 * @return string
	 */
	private function action(): string {
		return $this->context . '_nudge_later';
	}
}
