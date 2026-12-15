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
	 * How the dates can be shown: `relative` ("2 days ago", the date once
	 * it is a month old), `date` or `datetime`. Every one carries the full
	 * date and time as its tooltip.
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	public const array DATES = array( 'relative', 'date', 'datetime' );

	/**
	 * How rename and revoke can be shown: `icons`, labelled for screen
	 * readers and as a tooltip, or `text`.
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	public const array BUTTONS = array( 'icons', 'text' );

	/**
	 * The icons, as @wordpress/icons draws them: 24 by 24, stroked in the
	 * text's colour; a path marked `fill` is filled as well. profile.js
	 * draws them from these, and so does the editor's sample.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, array<int, array{d: string, fill?: bool}>>
	 */
	public const array ICONS = array(
		'rename' => array(
			array( 'd' => 'M5 19.25H12' ),
			array(
				'd'    => 'M10 15L7.5 15.5L8 13L16 5L18 7L10 15Z',
				'fill' => true,
			),
		),
		'revoke' => array(
			array( 'd' => 'M5 7.5H7M19 7.5H17M17 7.5L16.1588 17.1733C16.069 18.2068 15.2038 19 14.1664 19H9.83363C8.79622 19 7.93102 18.2068 7.84115 17.1733L7 7.5M17 7.5H14.9897M7 7.5H9.01027M14.9897 7.5C14.8627 5.96012 13.5727 4.75 12 4.75C10.4273 4.75 9.13731 5.96012 9.01027 7.5M14.9897 7.5H9.01027' ),
		),
		'save'   => array(
			array( 'd' => 'M7 12L10 15L17 8' ),
		),
		'cancel' => array(
			array( 'd' => 'M7.75 16.25L16.25 7.75M16.25 16.25L7.75 7.75' ),
		),
	);

	/**
	 * The section.
	 *
	 * @since 1.0.0
	 *
	 * @param array{account?: bool, signed_out?: string, dates?: string, buttons?: string, description?: bool, compact?: bool, table_class?: string, button_class?: string, preview?: bool} $args
	 *        `account` false to leave out passkeys only and recovery codes;
	 *        `signed_out` 'link' (a way to sign in) or 'none' for a visitor;
	 *        `dates` one of DATES; `buttons` one of BUTTONS; `description`
	 *        false to leave out the paragraph at the top; `compact` for no
	 *        description or name box (a passkey is named after where it
	 *        lives, and renamed from the list) and passwords and recovery
	 *        codes folded away; `table_class` and `button_class` for a
	 *        shop's own look, in place of the theme's; `preview` to draw a
	 *        sample, for the editor: no account's own.
	 *
	 * @return string
	 */
	public function html( array $args = array() ): string {
		$args    = $args + array(
			'account'     => true,
			'signed_out'  => 'link',
			'dates'       => 'relative',
			'buttons'     => 'icons',
			'description'  => true,
			'compact'      => false,
			'table_class'  => '',
			'button_class' => '',
			'preview'      => false,
		);
		$compact = (bool) $args['compact'];
		$display = array(
			'account'      => (bool) $args['account'],
			'dates'        => in_array( $args['dates'], self::DATES, true ) ? (string) $args['dates'] : 'relative',
			'buttons'      => in_array( $args['buttons'], self::BUTTONS, true ) ? (string) $args['buttons'] : 'icons',
			'description'  => (bool) $args['description'] && ! $compact,
			'compact'      => $compact,
			'table_class'  => self::classes( (string) $args['table_class'] ),
			'button_class' => self::classes( (string) $args['button_class'] ),
		);
		$loader  = Templates::loader( $this->context );
		$id      = str_replace( '_', '-', $this->context ) . '-passkeys-' . ( ++self::$drawn );

		if ( (bool) $args['preview'] ) {
			return $loader->html( 'manage/passkeys', $this->vars( $id, null, $display ) );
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

		$config            = $this->profile->config( $user );
		$config['front']   = true;
		$config['dates']   = $display['dates'];
		$config['buttons'] = $display['buttons'];
		$config['icons']   = self::ICONS;
		$config['classes'] = array( 'button' => $display['button_class'] );

		if ( ! $display['account'] ) {
			$config['account'] = null;
		}

		return $loader->html( 'manage/passkeys', $this->vars( $id, $config, $display ) );
	}

	/**
	 * The template's variables.
	 *
	 * @param string                    $id      The section's element id.
	 * @param array<string, mixed>|null $config  What profile.js starts from; null for the editor's sample.
	 * @param array{account: bool, dates: string, buttons: string, description: bool, compact: bool, table_class: string, button_class: string} $display How it is shown.
	 *
	 * @return array<string, mixed>
	 */
	private function vars( string $id, ?array $config, array $display ): array {
		return array(
			'id'          => $id,
			'config'      => null === $config ? '' : (string) wp_json_encode( $config ),
			'preview'     => null === $config,
			'account'     => $display['account'],
			'description' => $display['description'],
			'compact'     => $display['compact'],
			'icons'       => 'icons' === $display['buttons'],
			'table_class' => '' !== $display['table_class'] ? $display['table_class'] : 'sc-passkeys-manage__list',
			'button'      => ( '' !== $display['button_class'] ? $display['button_class'] : 'wp-element-button' ) . ' sc-passkeys-button',
			'columns'     => self::columns(),
			'labels'      => self::labels(),
			'samples'     => null === $config ? self::samples( $display['dates'] ) : array(),
			'max_name'    => Passkeys::MAX_NAME,
		);
	}

	/**
	 * Class names, each one checked: a shop's own, for its look.
	 *
	 * @param string $classes Space-separated.
	 *
	 * @return string
	 */
	private static function classes( string $classes ): string {
		$names = array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', $classes ) ?: array() ) );

		return implode( ' ', array_unique( $names ) );
	}

	/**
	 * An icon, for the editor's sample: the same drawing profile.js makes.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name A key of ICONS.
	 *
	 * @return string
	 */
	public static function icon( string $name ): string {
		$paths = '';

		foreach ( self::ICONS[ $name ] ?? array() as $path ) {
			$paths .= sprintf( '<path d="%s"%s/>', esc_attr( $path['d'] ), empty( $path['fill'] ) ? '' : ' fill="currentColor"' );
		}

		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false">' . $paths . '</svg>';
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
	 * The words around the name box: its label, its help and the button.
	 *
	 * @since 1.1.0
	 *
	 * @return array{name: string, help: string, add: string}
	 */
	public static function labels(): array {
		return array(
			'name' => __( 'New Passkey Name', 'sugarcommerce' ),
			'help' => __( 'Optional. Leave it blank to name it after your device or password manager.', 'sugarcommerce' ),
			'add'  => __( 'Add Passkey', 'sugarcommerce' ),
		);
	}

	/**
	 * The column headings.
	 *
	 * @since 1.1.0
	 *
	 * @return array<string, string>
	 */
	public static function columns(): array {
		return array(
			'name'    => __( 'Name', 'sugarcommerce' ),
			'created' => __( 'Created', 'sugarcommerce' ),
			'used'    => __( 'Last Used', 'sugarcommerce' ),
			'manage'  => __( 'Manage', 'sugarcommerce' ),
		);
	}

	/**
	 * Made-up passkeys for the editor, so it shows the layout without
	 * showing the editor's own, their dates drawn as the block asks.
	 *
	 * @param string $dates One of DATES.
	 *
	 * @return array<int, array{name: string, kind: string, created: string, created_full: string, used: string, used_full: string}>
	 */
	private static function samples( string $dates ): array {
		$now     = time();
		$created = $now - 3 * DAY_IN_SECONDS;
		$used    = $now - 2 * HOUR_IN_SECONDS;

		return array(
			array(
				'name'         => __( 'YubiKey', 'sugarcommerce' ),
				'kind'         => __( 'Security key', 'sugarcommerce' ),
				'created'      => self::sample_date( $created, $dates ),
				'created_full' => self::sample_date( $created, 'datetime' ),
				'used'         => self::sample_date( $used, $dates ),
				'used_full'    => self::sample_date( $used, 'datetime' ),
			),
			array(
				'name'         => __( 'iCloud Keychain', 'sugarcommerce' ),
				'kind'         => '',
				'created'      => self::sample_date( $created, $dates ),
				'created_full' => self::sample_date( $created, 'datetime' ),
				'used'         => __( 'Never', 'sugarcommerce' ),
				'used_full'    => '',
			),
		);
	}

	/**
	 * A sample's date, as the block asks.
	 *
	 * @param int    $time  The moment.
	 * @param string $dates One of DATES.
	 *
	 * @return string
	 */
	private static function sample_date( int $time, string $dates ): string {
		$date = (string) get_option( 'date_format' );

		return match ( $dates ) {
			/* translators: %s: how long ago, such as "2 hours". */
			'relative' => sprintf( __( '%s ago', 'sugarcommerce' ), human_time_diff( $time ) ),
			'date'     => (string) wp_date( $date, $time ),
			default    => (string) wp_date( $date . ', ' . get_option( 'time_format' ), $time ),
		};
	}
}
