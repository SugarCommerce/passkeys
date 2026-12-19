<?php
/**
 * Passkeys on the login form.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Screens;

use Closure;
use SugarCommerce\Passkeys\Passkeys;
use SugarCommerce\Plugin\Assets;

/**
 * Adds to wp-login.php's form a "Sign in with a passkey" button, and offers
 * the site's passkeys in the username box's autofill where the browser can.
 * The password form is left as it is.
 *
 * Everything the script needs is in the markup's `data-passkeys-login`, so
 * there is no global and no second request to start.
 *
 *     ( new Login( $passkeys, 'myplugin', 'myplugin/v1' ) )->hooks();
 *
 * The button can carry the plugin's own icon before its words: the path of
 * an SVG file of the plugin's, read only when a button is drawn and filled
 * in the words' colour; none by default. Or a function that gives the
 * path, asked as each button is drawn -- so a filter on it is heard from a
 * theme too, which loads after the plugin made this.
 *
 *     new Login( $passkeys, 'myplugin', 'myplugin/v1', __DIR__ . '/assets/icons/key.svg' )
 *     new Login( $passkeys, 'myplugin', 'myplugin/v1', static fn(): string => apply_filters( 'myplugin_icon', $path ) )
 *
 * @since 1.0.0
 */
final class Login {

	/**
	 * Make one.
	 *
	 * @since 1.0.0
	 *
	 * @param Passkeys $passkeys  The engine: no passkey anywhere, no button.
	 * @param string   $context   The plugin's prefix, for handles.
	 * @param string   $namespace The REST namespace the routes are under.
	 * @param string|Closure $icon The path of an SVG file put before the button's words -- the plugin's own icon -- or a function giving it. None by default.
	 */
	public function __construct(
		private readonly Passkeys $passkeys,
		private readonly string $context,
		private readonly string $namespace,
		private readonly string|Closure $icon = '',
	) {}

	/**
	 * Hook into the login screen.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'login_init', array( $this, 'decide' ) );
		add_action( 'init', array( $this, 'register_style' ), 5 );
		add_filter( 'login_form_bottom', array( $this, 'core_form' ), 10, 2 );
	}

	/**
	 * The button under every wp_login_form(): core's Login/out block, a
	 * theme's login page, any plugin drawing the standard form. Once anyone
	 * has a passkey and while nobody is signed in -- or as the form's
	 * caller says, in `{context}_passkey` (`show`, `shown`), which the
	 * Passkey Login block passes for the editor's preview.
	 *
	 * @since 1.0.0
	 *
	 * @param string               $bottom What other plugins put at the form's end.
	 * @param array<string, mixed> $args   wp_login_form()'s arguments.
	 *
	 * @return string
	 */
	public function core_form( mixed $bottom, mixed $args ): string {
		$bottom = (string) $bottom;
		$args   = (array) $args;
		$asked  = (array) ( $args[ $this->context . '_passkey' ] ?? array() );

		if ( ! ( $asked['show'] ?? $this->wanted() ) ) {
			return $bottom;
		}

		return $bottom . $this->button_html(
			array(
				'username' => '#' . (string) ( $args['id_username'] ?? 'user_login' ),
				'remember' => '#' . (string) ( $args['id_remember'] ?? 'rememberme' ),
				'redirect' => 'input[name="redirect_to"]',
				'fallback' => (string) ( $args['redirect'] ?? '' ),
				'class'    => 'button wp-element-button',
				'shown'    => (bool) ( $asked['shown'] ?? false ),
			)
		);
	}

	/**
	 * Offer passkeys on the form only once somebody has one: until then the
	 * button could only fail.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function decide(): void {
		/**
		 * Filter whether the login form offers a passkey.
		 *
		 * @param bool $show Whether any account has one.
		 *
		 * @since 1.0.0
		 */
		if ( ! apply_filters( $this->context . '_login_button', $this->passkeys->in_use() ) ) {
			return;
		}

		add_action( 'login_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'login_form', array( $this, 'render' ) );
	}

	/**
	 * Register the stylesheet early, for a block to name.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_style(): void {
		Assets::register_style( $this->style_handle(), __FILE__, 'css/passkeys.css' );
	}

	/**
	 * The stylesheet's handle, `{context}-passkeys`: a block names it in its
	 * block.json `style`, so the editor's canvas has it too.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function style_handle(): string {
		return $this->context . '-passkeys';
	}

	/**
	 * The button's script and the stylesheet.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function enqueue(): void {
		$client = Scripts::client( $this->context );

		Assets::enqueue_script( $this->context . '-passkeys-login', __FILE__, 'js/login.js', array( $client ) );
		Assets::enqueue_style( $this->style_handle(), __FILE__, 'css/passkeys.css' );
	}

	/**
	 * The button, under wp-login.php's form.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render(): void {
		$this->button( array( 'at_end' => true ) );
	}

	/**
	 * Whether any form should offer a passkey now: someone has one, and
	 * nobody is signed in.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function wanted(): bool {
		/** This filter is documented in decide(). */
		return ! is_user_logged_in() && (bool) apply_filters( $this->context . '_login_button', $this->passkeys->in_use() );
	}

	/**
	 * The button for any login form: wp-login.php's, or a shop's. Placed
	 * at the end of the form it is printed in, and loads what it needs.
	 *
	 * @since 1.0.0
	 *
	 * @param array{username?: string, remember?: string, redirect?: string, fallback?: string, class?: string, at_end?: bool} $form
	 *        The form's fields, as selectors within it: `username` (the box autofill offers passkeys
	 *        in), `remember` (the checkbox) and `redirect` (a hidden field with where to go); `fallback`,
	 *        where to go when that is empty (wp-admin by default); `class`, the button's classes;
	 *        `at_end`, move it to the end of the form (for a hook that fires mid-form).
	 *
	 * @return void
	 */
	public function button( array $form = array() ): void {
		echo $this->button_html( $form ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- login/button.php, escaped there.
	}

	/**
	 * The passkey button's markup (login/button.php), its script and style
	 * queued. `$form` as button(), and `shown` true to draw it without
	 * waiting for the script (the editor's preview); `divider` false for no
	 * "or" line.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $form The form's fields.
	 *
	 * @return string
	 */
	public function button_html( array $form = array() ): string {
		$this->enqueue();

		$form   = $form + array(
			'username' => '#user_login',
			'remember' => '#rememberme',
			'redirect' => 'input[name="redirect_to"]',
			'fallback' => '',
			'class'    => 'button button-large',
			'at_end'   => false,
			'divider'  => true,
			'shown'    => false,
		);
		$config = array(
			'root'     => esc_url_raw( rest_url( $this->namespace . '/' ) ),
			'words'    => Scripts::words(),
			'username' => $form['username'],
			'remember' => $form['remember'],
			'redirect' => $form['redirect'],
			'fallback' => esc_url_raw( (string) $form['fallback'] ),
			'atEnd'    => (bool) $form['at_end'],
		);

		return Templates::loader( $this->context )->html(
			'login/button',
			array(
				'config'  => $config,
				'class'   => (string) $form['class'],
				'divider' => (bool) $form['divider'],
				'shown'   => (bool) $form['shown'],
				'icon'    => $this->icon_markup(),
			)
		);
	}

	/**
	 * The icon's markup, read from its file: '' for none, or for a file
	 * that is not there.
	 *
	 * @return string
	 */
	private function icon_markup(): string {
		$icon = $this->icon instanceof Closure ? ( $this->icon )() : $this->icon;

		if ( ! is_string( $icon ) || '' === $icon || ! is_readable( $icon ) ) {
			return '';
		}

		return trim( (string) file_get_contents( $icon ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of the plugin's own, not a web address.
	}
}
