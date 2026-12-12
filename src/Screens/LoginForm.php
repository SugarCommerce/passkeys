<?php
/**
 * A login form for the front of the site: the Passkey Login block, the
 * shortcode and the template functions.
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
 * For a visitor, the username and password form posting to wp-login.php
 * with the passkey button under it (login/form.php), or the passkey button
 * alone; for someone signed in, who they are and a way out
 * (login/signed-in.php). A visitor comes back to the page they signed in
 * from, or to `redirect`.
 *
 * The passkey button shows once anyone has a passkey, as on wp-login.php.
 * A passkey-only form shows nothing until then, except in the editor.
 *
 * @since 1.0.0
 */
final class LoginForm {

	/**
	 * Forms drawn on this page, for unique element ids.
	 *
	 * @var int
	 */
	private static int $drawn = 0;

	/**
	 * Make one.
	 *
	 * @since 1.0.0
	 *
	 * @param Passkeys $passkeys The engine.
	 * @param Login    $login    The passkey button.
	 * @param string   $context  The plugin's prefix.
	 */
	public function __construct(
		private readonly Passkeys $passkeys,
		private readonly Login $login,
		private readonly string $context,
	) {}

	/**
	 * The form.
	 *
	 * @since 1.0.0
	 *
	 * @param array{password?: bool, redirect?: string, preview?: bool} $args
	 *        `password` false for the passkey button alone; `redirect` where
	 *        a visitor lands (this page by default, only addresses on this
	 *        site); `preview` to draw it as a visitor sees it, for the editor.
	 *
	 * @return string
	 */
	public function html( array $args = array() ): string {
		$args     = $args + array(
			'password' => true,
			'redirect' => '',
			'preview'  => false,
		);
		$preview  = (bool) $args['preview'];
		$redirect = wp_validate_redirect( esc_url_raw( (string) $args['redirect'] ), '' );
		$redirect = '' !== $redirect ? $redirect : Templates::current_url();
		$loader   = Templates::loader( $this->context );

		if ( is_user_logged_in() && ! $preview ) {
			return $loader->html(
				'login/signed-in',
				array(
					'user'       => wp_get_current_user(),
					'logout_url' => wp_logout_url( $redirect ),
				)
			);
		}

		$id       = $this->context . '-login-' . ( ++self::$drawn );
		$password = (bool) $args['password'];
		$button   = '';

		if ( $preview || $this->passkeys->in_use() ) {
			$button = $this->login->button_html(
				array(
					'username' => '#' . $id . '-user',
					'remember' => '#' . $id . '-remember',
					'redirect' => 'input[name="redirect_to"]',
					'fallback' => $redirect,
					'class'    => 'wp-element-button',
					'divider'  => $password,
					'shown'    => $preview,
				)
			);
		}

		if ( ! $password && '' === $button ) {
			return '';
		}

		return $loader->html(
			'login/form',
			array(
				'id'       => $id,
				'password' => $password,
				'action'   => site_url( 'wp-login.php', 'login_post' ),
				'redirect' => $redirect,
				'button'   => $button,
			)
		);
	}
}
