<?php
/**
 * Passkeys on a page of the site's own: a block, a shortcode, an account
 * page.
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
 * The profile's Passkeys section for the front of the site, in the
 * theme's look (manage/passkeys.php): add, rename and revoke, and
 * optionally passkeys only and recovery codes.
 *
 * Only ever the account signed in -- there is no way to ask for another --
 * and nothing it does is its own: profile.js calls the same REST routes as
 * the profile screen, which check the owner, a recent sign-in or a
 * confirmed session, the nonce and the limits. A visitor gets a way to
 * sign in (manage/signed-out.php), or nothing.
 *
 *     ( new Manage( $profile, 'myplugin' ) )->html( [ 'account' => false ] );
 *
 * @since 1.0.0
 */
final class Manage {

	/**
	 * Sections drawn on this page, for unique element ids.
	 *
	 * @var int
	 */
	private static int $drawn = 0;

	/**
	 * Make one.
	 *
	 * @since 1.0.0
	 *
	 * @param Profile $profile The profile's section, for its script and settings.
	 * @param string  $context The plugin's prefix.
	 */
	public function __construct(
		private readonly Profile $profile,
		private readonly string $context,
	) {}

	/**
	 * The section.
	 *
	 * @since 1.0.0
	 *
	 * @param array{account?: bool, signed_out?: string, preview?: bool} $args
	 *        `account` false to leave out passkeys only and recovery codes;
	 *        `signed_out` 'link' (a way to sign in) or 'none' for a visitor;
	 *        `preview` to draw a sample, for the editor: no account's own.
	 *
	 * @return string
	 */
	public function html( array $args = array() ): string {
		$args   = $args + array(
			'account'    => true,
			'signed_out' => 'link',
			'preview'    => false,
		);
		$loader = Templates::loader( $this->context );
		$id     = str_replace( '_', '-', $this->context ) . '-passkeys-' . ( ++self::$drawn );

		if ( (bool) $args['preview'] ) {
			return $loader->html( 'manage/passkeys', $this->vars( $id, null, (bool) $args['account'] ) );
		}

		if ( ! is_user_logged_in() ) {
			if ( 'none' === $args['signed_out'] ) {
				return '';
			}

			return $loader->html( 'manage/signed-out', array( 'login_url' => wp_login_url( Templates::current_url() ) ) );
		}

		$user = wp_get_current_user();

		if ( ! current_user_can( 'edit_user', $user->ID ) ) {
			return '';
		}

		self::private_page();
		$this->profile->load();

		$config          = $this->profile->config( $user );
		$config['front'] = true;

		if ( ! (bool) $args['account'] ) {
			$config['account'] = null;
		}

		return $loader->html( 'manage/passkeys', $this->vars( $id, $config, (bool) $args['account'] ) );
	}

	/**
	 * The template's variables.
	 *
	 * @param string                    $id      The section's element id.
	 * @param array<string, mixed>|null $config  What profile.js starts from; null for the editor's sample.
	 * @param bool                      $account Whether passkeys only and recovery codes are shown.
	 *
	 * @return array<string, mixed>
	 */
	private function vars( string $id, ?array $config, bool $account ): array {
		return array(
			'id'       => $id,
			'config'   => null === $config ? '' : (string) wp_json_encode( $config ),
			'preview'  => null === $config,
			'account'  => $account,
			'columns'  => self::columns(),
			'samples'  => null === $config ? self::samples() : array(),
			'max_name' => Passkeys::MAX_NAME,
		);
	}

	/**
	 * Keep the page out of every cache: it holds the account's passkeys and
	 * a nonce. Core already sends no-cache headers to anyone signed in;
	 * page-caching plugins read DONOTCACHEPAGE, set as the page is drawn.
	 *
	 * @return void
	 */
	private static function private_page(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The caching plugins' own constant.
		}

		if ( ! headers_sent() ) {
			nocache_headers();
		}
	}

	/**
	 * The column headings.
	 *
	 * @return array<string, string>
	 */
	private static function columns(): array {
		return array(
			'name'    => __( 'Name', 'sugarcommerce' ),
			'kept_in' => __( 'Kept In', 'sugarcommerce' ),
			'created' => __( 'Created', 'sugarcommerce' ),
			'used'    => __( 'Last Used', 'sugarcommerce' ),
			'manage'  => __( 'Manage', 'sugarcommerce' ),
		);
	}

	/**
	 * Made-up passkeys for the editor, so it shows the layout without
	 * showing the editor's own.
	 *
	 * @return array<int, array{name: string, kept_in: string, created: string, used: string}>
	 */
	private static function samples(): array {
		$today = wp_date( (string) get_option( 'date_format' ) );

		return array(
			array(
				'name'    => __( 'iCloud Keychain', 'sugarcommerce' ),
				'kept_in' => __( 'Synced passkey', 'sugarcommerce' ),
				'created' => (string) $today,
				'used'    => (string) $today,
			),
			array(
				'name'    => __( 'Security key', 'sugarcommerce' ),
				'kept_in' => __( 'On one device', 'sugarcommerce' ),
				'created' => (string) $today,
				'used'    => __( 'Never', 'sugarcommerce' ),
			),
		);
	}
}
