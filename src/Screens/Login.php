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
	 */
	public function __construct(
		private readonly Passkeys $passkeys,
		private readonly string $context,
		private readonly string $namespace,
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
	 * Load the script and styles.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function enqueue(): void {
		$client = Scripts::client( $this->context );

		Assets::enqueue_script( $this->context . '-passkeys-login', __FILE__, 'js/login.js', array( $client ) );
		Assets::enqueue_style( $this->context . '-passkeys', __FILE__, 'css/passkeys.css' );
	}

	/**
	 * The button, under the password form's fields.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render(): void {
		$config = array(
			'root'  => esc_url_raw( rest_url( $this->namespace . '/' ) ),
			'words' => Scripts::words(),
		);

		printf(
			'<div class="sc-passkeys-login" data-passkeys-login="%1$s" hidden>
				<div class="sc-passkeys-login__or"><span>%2$s</span></div>
				<button type="button" class="button button-large sc-passkeys-login__button">%3$s</button>
				<div class="sc-passkeys-login__error notice notice-error" role="alert" hidden><p></p></div>
			</div>',
			esc_attr( (string) wp_json_encode( $config ) ),
			esc_html__( 'or', 'sugarcommerce' ),
			esc_html__( 'Sign in with a passkey', 'sugarcommerce' )
		);
	}
}
