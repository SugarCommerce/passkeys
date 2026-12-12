<?php
/**
 * The page a passkey invite opens: "Create your passkey".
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
use WP_User;

/**
 * On wp-login.php, as core's own "set your password" page is:
 * `wp-login.php?action={context}_invite&login=…&token=…`. One button makes
 * the passkey on this device and signs the person in. A link that has
 * run out says so; a browser that cannot make passkeys says so.
 *
 * @since 1.0.0
 */
final class Invite {

	/**
	 * Make one.
	 *
	 * @since 1.0.0
	 *
	 * @param Passkeys $passkeys  The engine.
	 * @param string   $context   The plugin's prefix.
	 * @param string   $namespace The REST namespace the routes are under.
	 */
	public function __construct(
		private readonly Passkeys $passkeys,
		private readonly string $context,
		private readonly string $namespace,
	) {}

	/**
	 * Hook in.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'login_form_' . $this->context . '_invite', array( $this, 'page' ) );
	}

	/**
	 * Draw the page, and stop.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function page(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the key in the link is the check, as in core's reset link.
		$login = isset( $_GET['login'] ) ? sanitize_user( rawurldecode( wp_unslash( (string) $_GET['login'] ) ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_user().
		$key   = isset( $_GET['token'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', wp_unslash( (string) $_GET['token'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only letters and digits kept.
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// The link is a key to the account: never cached, never sent on as a referrer.
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );

		$user = $this->passkeys->invited( $login, (string) $key );

		Assets::enqueue_script( $this->context . '-passkeys-invite', __FILE__, 'js/invite.js', array( Scripts::client( $this->context ) ) );
		Assets::enqueue_style( $this->context . '-passkeys', __FILE__, 'css/passkeys.css' );

		login_header( __( 'Create your passkey', 'sugarcommerce' ), '', $user instanceof WP_User ? null : $user );

		if ( $user instanceof WP_User ) {
			$this->form( $user, $login, (string) $key );
		}

		echo '<p id="nav"><a href="' . esc_url( wp_login_url() ) . '">' . esc_html__( 'Log in', 'sugarcommerce' ) . '</a></p>';

		login_footer();
		exit;
	}

	/**
	 * The button.
	 *
	 * @param WP_User $user  The account invited.
	 * @param string  $login From the link.
	 * @param string  $key   From the link.
	 *
	 * @return void
	 */
	private function form( WP_User $user, string $login, #[\SensitiveParameter] string $key ): void {
		$config = array(
			'root'   => esc_url_raw( rest_url( $this->namespace . '/' ) ),
			'invite' => array(
				'login' => $login,
				'key'   => $key,
			),
			'words'  => Scripts::words(),
		);
		?>
		<form class="sc-passkeys-invite" data-passkeys-invite="<?php echo esc_attr( (string) wp_json_encode( $config ) ); ?>" onsubmit="return false">
			<p>
				<?php
				/* translators: %s: the person's name. */
				echo esc_html( sprintf( __( 'Hi %s. Your account signs in with a passkey: your face, fingerprint or screen lock on this device, or your password manager. There is no password to remember.', 'sugarcommerce' ), $user->display_name ) );
				?>
			</p>
			<p class="sc-passkeys-invite__unsupported" hidden><?php esc_html_e( 'This browser cannot make passkeys. Open the link on a phone or computer with a current version of Safari, Chrome, Edge or Firefox.', 'sugarcommerce' ); ?></p>
			<p class="submit">
				<button type="button" class="button button-primary button-large sc-passkeys-invite__button" hidden><?php esc_html_e( 'Create your passkey', 'sugarcommerce' ); ?></button>
			</p>
			<div class="sc-passkeys-login__error notice notice-error" role="alert" hidden><p></p></div>
		</form>
		<?php
	}
}
