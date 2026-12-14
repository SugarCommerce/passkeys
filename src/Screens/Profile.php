<?php
/**
 * Passkeys on the profile screen.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Screens;

use SugarCommerce\Passkeys\Models\Passkey;
use SugarCommerce\Passkeys\Passkeys;
use SugarCommerce\Plugin\Assets;
use WP_User;

/**
 * A "Passkeys" section on Profile and Edit User, laid out like core's
 * Application Passwords: a name box and an add button, then the list --
 * name, where it lives, when it was added and last used, rename and
 * remove.
 *
 * Only the account's owner sees the add button (a passkey is made on the
 * device in front of them); an administrator editing someone else sees
 * their list and can remove one.
 *
 *     ( new Profile( $passkeys, 'myplugin', 'myplugin/v1' ) )->hooks();
 *
 * @since 1.0.0
 */
final class Profile {

	/**
	 * Make one.
	 *
	 * @since 1.0.0
	 *
	 * @param Passkeys $passkeys  The engine.
	 * @param string   $context   The plugin's prefix, for handles.
	 * @param string   $namespace The REST namespace the routes are under.
	 */
	public function __construct(
		private readonly Passkeys $passkeys,
		private readonly string $context,
		private readonly string $namespace,
	) {}

	/**
	 * Hook into the profile screens.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'show_user_profile', array( $this, 'render' ) );
		add_action( 'edit_user_profile', array( $this, 'render' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		ProfileHelp::hooks();
	}

	/**
	 * Load the script on the two profile screens.
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook_suffix The screen.
	 *
	 * @return void
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( in_array( $hook_suffix, array( 'profile.php', 'user-edit.php' ), true ) ) {
			$this->load();
		}
	}

	/**
	 * Load the script and styles now: for the section on a page of the
	 * site's own, such as a shop's account page.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function load(): void {
		Assets::enqueue_script( $this->context . '-passkeys-profile', __FILE__, 'js/profile.js', array( Scripts::client( $this->context ) ) );
		Assets::enqueue_style( $this->context . '-passkeys', __FILE__, 'css/passkeys.css' );
	}

	/**
	 * The section.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user The account on screen.
	 *
	 * @return void
	 */
	public function render( WP_User $user ): void {
		if ( ! current_user_can( 'edit_user', $user->ID ) ) {
			return;
		}

		if ( ! is_admin() ) {
			$this->load();
		}

		$config = $this->config( $user );
		$own    = $config['own'];

		?>
		<div class="sc-passkeys-profile" id="passkeys" data-passkeys-profile="<?php echo esc_attr( (string) wp_json_encode( $config ) ); ?>">
			<h2><?php esc_html_e( 'Passkeys', 'sugarcommerce' ); ?></h2>
			<p class="description">
				<?php
				echo $own
					? esc_html__( 'Sign in with your face, fingerprint, device PIN or a security key instead of a password. Each passkey stays on your device or in your password manager; this site only keeps a public key.', 'sugarcommerce' )
					: esc_html__( 'The passkeys this person can sign in with. Only they can add one, from their own device.', 'sugarcommerce' );
				?>
			</p>

			<?php if ( $own ) : ?>
				<div class="sc-passkeys-profile__add form-wrap" hidden>
					<div class="form-field sc-passkeys-profile__field">
						<label for="sc-passkey-name"><?php esc_html_e( 'New Passkey Name', 'sugarcommerce' ); ?></label>
						<input type="text" size="30" id="sc-passkey-name" class="input sc-passkeys-profile__name" maxlength="<?php echo (int) Passkeys::MAX_NAME; ?>" aria-describedby="sc-passkey-name-description" autocomplete="off" spellcheck="false">
						<p class="description" id="sc-passkey-name-description"><?php esc_html_e( 'Optional. Leave it blank to name it after your device or password manager.', 'sugarcommerce' ); ?></p>
					</div>
					<button type="button" class="button button-secondary sc-passkeys-profile__add-button"><?php esc_html_e( 'Add Passkey', 'sugarcommerce' ); ?></button>
				</div>
				<p class="sc-passkeys-profile__unsupported description" hidden><?php esc_html_e( 'This browser cannot make passkeys. Try a current version of Safari, Chrome, Edge or Firefox.', 'sugarcommerce' ); ?></p>
			<?php endif; ?>

			<div class="sc-passkeys-profile__notice" role="status" aria-live="polite"></div>

			<table class="wp-list-table widefat fixed striped table-view-list sc-passkeys-profile__list">
				<thead><?php self::columns(); ?></thead>
				<tbody></tbody>
				<tfoot><?php self::columns(); ?></tfoot>
			</table>

			<?php // Passkeys only and recovery codes, drawn by profile.js from `account`. ?>
			<div class="sc-passkeys-profile__account"></div>
		</div>
		<?php
	}

	/**
	 * What profile.js starts from: where the routes are, a nonce, the
	 * account's passkeys and settings, and the words. The same for the
	 * profile screen and the front-end section (Screens\Manage).
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user The account on screen.
	 *
	 * @return array{root: string, nonce: string, user: int, own: bool, passkeys: array<int, array<string, mixed>>, account: array<string, mixed>|null, signals: array<string, mixed>, reauth: string, words: array<string, string>}
	 */
	public function config( WP_User $user ): array {
		$own = get_current_user_id() === $user->ID;

		return array(
			'root'     => esc_url_raw( rest_url( $this->namespace . '/' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'user'     => $own ? 0 : $user->ID,
			'own'      => $own,
			'passkeys' => array_map( static fn( Passkey $passkey ): array => $passkey->to_array(), $this->passkeys->for_user( $user->ID ) ),
			'account'  => $this->passkeys->account( $user ),
			'signals'  => $own ? $this->passkeys->signals( $user ) : array(),
			'reauth'   => wp_login_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), true ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Only handed to wp_login_url(), which encodes it.
			'words'    => Scripts::words(),
		);
	}

	/**
	 * The column headings, printed above the list and again below it.
	 *
	 * @return void
	 */
	private static function columns(): void {
		?>
		<tr>
			<th scope="col" class="column-primary"><?php esc_html_e( 'Name', 'sugarcommerce' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Kept In', 'sugarcommerce' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Created', 'sugarcommerce' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Last Used', 'sugarcommerce' ); ?></th>
			<th scope="col" class="sc-passkeys-profile__actions"><?php esc_html_e( 'Manage', 'sugarcommerce' ); ?></th>
		</tr>
		<?php
	}
}
