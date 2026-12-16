<?php
/**
 * An owner's Passkeys section, on a page of the plugin's own.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.1.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Owners;

use SugarCommerce\Passkeys\Screens\Manage;
use SugarCommerce\Passkeys\Screens\Scripts;
use SugarCommerce\Passkeys\Screens\Templates;

/**
 * The front-end Passkeys section (manage/passkeys.php, drawn by profile.js)
 * for an owner type: add, rename and revoke, through Owners\Routes. The
 * plugin says who is signed in -- the section is only ever drawn for the
 * owner the page is for -- and where its routes are.
 *
 *     echo ( new Screen( $engine, 'myshop' ) )->html( $customer_id, [
 *         'root'    => rest_url( 'myshop/v1/account/' ),
 *         'headers' => [ 'X-MyShop-Nonce' => wp_create_nonce( 'myshop_passkeys_' . $customer_id ) ],
 *     ] );
 *
 * @since 1.1.0
 */
final class Screen {

	/**
	 * The kinds of notice the section says: done, not done, and anything
	 * else (a prompt closed).
	 *
	 * @var string[]
	 */
	public const array NOTICE_KINDS = array( 'success', 'error', 'info' );

	/**
	 * Sections drawn on this page, for unique element ids.
	 *
	 * @var int
	 */
	private static int $drawn = 0;

	/**
	 * Make one.
	 *
	 * @since 1.1.0
	 *
	 * @param Engine $engine  The engine.
	 * @param string $context The plugin's prefix, for the template's folder and the scripts' handles.
	 */
	public function __construct(
		private readonly Engine $engine,
		private readonly string $context,
	) {}

	/**
	 * The section, with its script and styles enqueued.
	 *
	 * @since 1.1.0
	 *
	 * @param int                  $owner_id The owner signed in.
	 * @param array<string, mixed> $args {
	 *     @type string                $root         The routes' address, ending at their base (`…/myshop/v1/account/`). Required.
	 *     @type string                $nonce        A `wp_rest` nonce, for a page someone signed in to WordPress may see; ''.
	 *     @type array<string, string> $headers      More headers for every request: the plugin's own nonce.
	 *     @type string                $reauth       Where "sign in again" goes, for a refusal coded `…_reauth`.
	 *     @type array<string, string> $words        Sentences to use in place of the library's (Scripts::words()).
	 *     @type bool                  $compact      No description or name box; the add button under the list. True.
	 *     @type bool                  $description  The paragraph at the top, when not compact. True.
	 *     @type string                $dates        One of Manage::DATES. `relative`.
	 *     @type string                $buttons      One of Manage::BUTTONS. `icons`.
	 *     @type string                $table_class  The list's classes, in place of the library's.
	 *     @type string                $button_class The buttons' classes, in place of `wp-element-button`.
	 *     @type array<string, string> $labels       The name box's label, its help and the add button (Manage::labels()), any of them.
	 *     @type array<string, string> $columns      The list's headings (Manage::columns()), any of them.
	 *     @type array<string, string> $notice_icons Markup put at the start of a notice of each kind (`success`,
	 *                                               `error`, `info`), so it carries the plugin's own icon; none.
	 * }
	 *
	 * @return string Empty for no owner.
	 */
	public function html( int $owner_id, array $args ): string {
		if ( $owner_id < 1 ) {
			return '';
		}

		$args = $args + array(
			'root'         => '',
			'nonce'        => '',
			'headers'      => array(),
			'reauth'       => '',
			'words'        => array(),
			'compact'      => true,
			'description'  => true,
			'dates'        => 'relative',
			'buttons'      => 'icons',
			'table_class'  => '',
			'button_class' => '',
			'labels'       => array(),
			'columns'      => array(),
			'notice_icons' => array(),
		);

		$compact = (bool) $args['compact'];
		$buttons = in_array( $args['buttons'], Manage::BUTTONS, true ) ? (string) $args['buttons'] : 'icons';
		$button  = self::classes( (string) $args['button_class'] );
		$table   = self::classes( (string) $args['table_class'] );

		Scripts::manage( $this->context );

		$config = array(
			'root'     => esc_url_raw( (string) $args['root'] ),
			'nonce'    => (string) $args['nonce'],
			'headers'  => array_map( 'strval', (array) $args['headers'] ),
			'user'     => 0,
			'own'      => true,
			'passkeys' => array_map( static fn( $passkey ): array => array_diff_key( $passkey->to_array(), array( 'owner_id' => true ) ), $this->engine->for_owner( $owner_id ) ),
			'account'  => null,
			'signals'  => $this->engine->signals( $owner_id ),
			'reauth'   => esc_url_raw( (string) $args['reauth'] ),
			'words'    => array_merge( Scripts::words(), array_map( 'strval', (array) $args['words'] ) ),
			'front'    => true,
			'dates'    => in_array( $args['dates'], Manage::DATES, true ) ? (string) $args['dates'] : 'relative',
			'buttons'  => $buttons,
			'icons'    => Manage::ICONS,
			'classes'  => array( 'button' => $button ),
			'notices'  => self::notice_icons( (array) $args['notice_icons'] ),
		);

		return Templates::loader( $this->context )->html(
			'manage/passkeys',
			array(
				'id'          => str_replace( '_', '-', $this->context ) . '-' . $this->engine->type() . '-passkeys-' . ( ++self::$drawn ),
				'config'      => (string) wp_json_encode( $config ),
				'preview'     => false,
				'account'     => false,
				'description' => (bool) $args['description'] && ! $compact,
				'compact'     => $compact,
				'icons'       => 'icons' === $buttons,
				'table_class' => '' !== $table ? $table : 'sc-passkeys-manage__list',
				'button'      => ( '' !== $button ? $button : 'wp-element-button' ) . ' sc-passkeys-button',
				'columns'     => self::words( Manage::columns(), (array) $args['columns'] ),
				'labels'      => self::words( Manage::labels(), (array) $args['labels'] ),
				'samples'     => array(),
				'max_name'    => Engine::MAX_NAME,
			)
		);
	}

	/**
	 * The library's words, with a plugin's in place of any it names.
	 *
	 * @param array<string, string> $words  The library's.
	 * @param array<mixed>          $theirs The plugin's.
	 *
	 * @return array<string, string>
	 */
	private static function words( array $words, array $theirs ): array {
		foreach ( array_intersect_key( $theirs, $words ) as $key => $word ) {
			if ( is_string( $word ) && '' !== $word ) {
				$words[ $key ] = $word;
			}
		}

		return $words;
	}

	/**
	 * The plugin's icon for each kind of notice it names, as markup. The
	 * plugin made it, so it is passed as it is; an unknown kind or an empty
	 * string is left out.
	 *
	 * @param array<mixed> $icons Kind => markup.
	 *
	 * @return array<string, string>
	 */
	private static function notice_icons( array $icons ): array {
		$kept = array();

		foreach ( array_intersect_key( $icons, array_flip( self::NOTICE_KINDS ) ) as $kind => $markup ) {
			if ( is_string( $markup ) && '' !== trim( $markup ) ) {
				$kept[ $kind ] = $markup;
			}
		}

		return $kept;
	}

	/**
	 * Class names, each one checked.
	 *
	 * @param string $classes Space-separated.
	 *
	 * @return string
	 */
	private static function classes( string $classes ): string {
		$names = array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', $classes ) ?: array() ) );

		return implode( ' ', array_unique( $names ) );
	}
}
