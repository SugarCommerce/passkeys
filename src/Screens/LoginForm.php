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
 * For a visitor, core's wp_login_form() -- so whatever extends it works
 * here too -- with the passkey button under it, or the passkey button
 * alone (login/form.php wraps either); for someone signed in, who they are and a way out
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
		$show     = $preview || $this->passkeys->in_use();

		if ( $password ) {
			// Core's own form, so everything that extends it -- a CAPTCHA,
			// login_form_defaults -- works here too; the button joins it
			// through login_form_bottom (Login::core_form()).
			$form = wp_login_form(
				array(
					'echo'                   => false,
					'redirect'               => $redirect,
					'form_id'                => $id,
					'id_username'            => $id . '-user',
					'id_password'            => $id . '-pass',
					'id_remember'            => $id . '-remember',
					'id_submit'              => $id . '-submit',
					'required_username'      => true,
					'required_password'      => true,
					$this->context . '_passkey' => array(
						'show'  => $show,
						'shown' => $preview,
					),
				)
			);
			$form = self::themed_submit( (string) $form );
		} elseif ( $show ) {
			$form = $this->login->button_html(
				array(
					'fallback' => $redirect,
					'class'    => 'wp-element-button',
					'divider'  => false,
					'shown'    => $preview,
				)
			);
		} else {
			return '';
		}

		return $loader->html(
			'login/form',
			array(
				'password' => $password,
				'form'     => (string) $form,
				'redirect' => $redirect,
			)
		);
	}

	/**
	 * The theme's button look on the form's Log In, as core's Login/out
	 * block gives it: on a block theme, the submit gets the button classes.
	 *
	 * @param string $form wp_login_form()'s markup.
	 *
	 * @return string
	 */
	private static function themed_submit( string $form ): string {
		if ( ! wp_is_block_theme() ) {
			return $form;
		}

		$tags = new \WP_HTML_Tag_Processor( $form );

		while ( $tags->next_tag( 'input' ) ) {
			if ( 'submit' === $tags->get_attribute( 'type' ) && 'wp-submit' === $tags->get_attribute( 'name' ) ) {
				$tags->add_class( 'wp-block-button__link' );
				$tags->add_class( wp_theme_get_element_class_name( 'button' ) );

				return $tags->get_updated_html();
			}
		}

		return $form;
	}
}
