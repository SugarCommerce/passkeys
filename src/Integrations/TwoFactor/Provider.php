<?php
/**
 * The passkey provider Two Factor shows.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Integrations\TwoFactor;

use SugarCommerce\Passkeys\Models\SignIn;
use SugarCommerce\Passkeys\Passkeys;
use SugarCommerce\Passkeys\Screens\Scripts;
use SugarCommerce\Plugin\Assets;
use Two_Factor_Provider;
use WP_User;

/**
 * A passkey as the step after a password.
 *
 * The page carries the request options, made for this account once its
 * password is known -- never from a public route, which would say which
 * accounts have passkeys. The browser's answer goes back in Two Factor's
 * own form, so its nonce, rate limit and redirect all still apply, and
 * validate_authentication() hands it to the engine with the account: only
 * that account's passkeys answer, and the device need not have checked a
 * PIN or face, since the password already counted as one factor.
 *
 * Only loaded once Two Factor is (TwoFactor::providers()), so the class it
 * extends exists. Two Factor finds it by key, through its
 * `two_factor_provider_classname_{key}` filter.
 *
 * @since 1.0.0
 */
final class Provider extends Two_Factor_Provider {

	/**
	 * The field the browser's answer is posted in.
	 *
	 * @since 1.0.0
	 */
	public const FIELD = 'passkey_credential';

	/**
	 * The engine.
	 */
	private static ?Passkeys $passkeys = null;

	/**
	 * The key Two Factor knows it by (TwoFactor::key()).
	 */
	private static string $key = '';

	/**
	 * Hand over the engine and key, before Two Factor builds the provider.
	 *
	 * @since 1.0.0
	 *
	 * @param Passkeys $passkeys The engine.
	 * @param string   $key      The key.
	 *
	 * @return void
	 */
	public static function use( Passkeys $passkeys, string $key ): void {
		self::$passkeys = $passkeys;
		self::$key      = $key;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_key() {
		return self::$key;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label() {
		return __( 'Passkey', 'sugarcommerce' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_alternative_provider_label() {
		return __( 'Use a passkey or security key', 'sugarcommerce' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param WP_User $user The account.
	 */
	public function is_available_for_user( $user ) {
		// Never offered where passkeys cannot work: an account whose only
		// second step is a passkey would be shut out of a site moved off HTTPS.
		return null !== self::$passkeys
			&& $user instanceof WP_User
			&& self::$passkeys->available()
			&& array() !== self::$passkeys->for_user( $user->ID );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param WP_User $user The account, its password already checked.
	 */
	public function authentication_page( $user ) {
		if ( null === self::$passkeys || ! $user instanceof WP_User ) {
			return;
		}

		$options = self::$passkeys->request_options( $user );

		if ( is_wp_error( $options ) ) {
			printf( '<p class="sc-passkeys-two-factor__error notice notice-error">%s</p>', esc_html( $options->get_error_message() ) );

			return;
		}

		$context = self::$passkeys->context();
		Assets::enqueue_script( $context . '-passkeys-two-factor', __FILE__, 'js/two-factor.js', array( Scripts::client( $context ) ) );
		Assets::enqueue_style( $context . '-passkeys', __FILE__, 'css/passkeys.css' );

		$words = array_intersect_key( Scripts::words(), array_flip( array( 'unsupported', 'browser', 'generic', 'working' ) ) );

		/** This action is documented in Two Factor's providers/class-two-factor-backup-codes.php */
		do_action( 'two_factor_before_authentication_prompt', $this );

		$data = array(
			'options' => $options,
			'field'   => self::FIELD,
			'words'   => $words,
		);
		?>
		<div class="sc-passkeys-two-factor" data-passkeys-two-factor="<?php echo esc_attr( (string) wp_json_encode( $data ) ); ?>">
			<p class="two-factor-prompt"><?php esc_html_e( 'Use a passkey on this account to finish signing in: your phone, computer, password manager or security key.', 'sugarcommerce' ); ?></p>
			<?php do_action( 'two_factor_after_authentication_prompt', $this ); ?>
			<input type="hidden" name="<?php echo esc_attr( self::FIELD ); ?>" value="">
			<p><button type="button" class="button button-primary button-large sc-passkeys-two-factor__button"><?php esc_html_e( 'Use a passkey', 'sugarcommerce' ); ?></button></p>
			<p class="sc-passkeys-two-factor__status" role="status" aria-live="polite"></p>
			<?php do_action( 'two_factor_after_authentication_input', $this ); ?>
		</div>
		<?php
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param WP_User $user The account, its password already checked.
	 */
	public function validate_authentication( $user ) {
		// Two Factor checks its own nonce before asking. The credential is JSON
		// that the engine parses and verifies, so it is taken as it came:
		// text sanitizing would only corrupt it.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$posted = isset( $_POST[ self::FIELD ] ) ? wp_unslash( $_POST[ self::FIELD ] ) : '';

		if ( null === self::$passkeys || ! $user instanceof WP_User || ! is_string( $posted ) || '' === $posted ) {
			return false;
		}

		$sign_in = self::$passkeys->authenticate( $posted, $user );

		if ( ! $sign_in instanceof SignIn ) {
			return false;
		}

		// Two Factor makes the session next: it is this passkey's too.
		self::$passkeys->mark_next_session( $sign_in );

		return true;
	}

	/**
	 * What Two Factor shows beside the provider on the profile screen.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user The account.
	 *
	 * @return void
	 */
	public function user_options( $user ) {
		$count = $user instanceof WP_User && null !== self::$passkeys ? count( self::$passkeys->for_user( $user->ID ) ) : 0;

		printf(
			'<p>%s <a href="#passkeys">%s</a></p>',
			esc_html(
				0 === $count
					? __( 'Add a passkey first.', 'sugarcommerce' )
					/* translators: %d: how many passkeys the account has. */
					: sprintf( _n( 'You have %d passkey, and it can be used for this step.', 'You have %d passkeys, and any of them can be used for this step.', $count, 'sugarcommerce' ), $count )
			),
			esc_html__( 'Manage passkeys', 'sugarcommerce' )
		);
	}

	/**
	 * Hook the profile row once Two Factor builds the provider.
	 */
	protected function __construct() {
		add_action( 'two_factor_user_options_' . self::$key, array( $this, 'user_options' ) );
		parent::__construct();
	}
}
