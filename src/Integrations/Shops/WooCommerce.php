<?php
/**
 * Passkeys on WooCommerce's login forms and My Account.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Integrations\Shops;

/**
 * The button on My Account's and the checkout's login forms
 * (`woocommerce_login_form_end`), and a Passkeys tab in My Account
 * (`/my-account/passkeys/`), after Account details. With the tab turned
 * off (`{context}_woocommerce_account_tab`), the section goes under
 * Account details instead (`woocommerce_after_edit_account_form`).
 *
 * The tab is a WooCommerce endpoint: an address WordPress learns from its
 * rewrite rules, which are rebuilt once, the first time the tab is there.
 *
 * @since 1.0.0
 */
final class WooCommerce extends Shop {

	/**
	 * The tab's address under My Account, and its key in WooCommerce's menu.
	 *
	 * @since 1.0.0
	 */
	public const string ENDPOINT = 'passkeys';

	/**
	 * Hook in.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'woocommerce_login_form_end', array( $this, 'login_button' ) );

		if ( ! $this->tab() ) {
			add_action( 'woocommerce_after_edit_account_form', array( $this, 'account' ) );

			return;
		}

		add_filter( 'woocommerce_get_query_vars', array( $this, 'query_vars' ) );
		add_filter( 'woocommerce_account_menu_items', array( $this, 'menu_items' ) );
		add_filter( 'woocommerce_endpoint_' . self::ENDPOINT . '_title', array( $this, 'title' ) );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( $this, 'account' ) );
		// After WooCommerce adds its endpoints, on init.
		add_action( 'init', array( $this, 'learn_address' ), 99 );
	}

	/**
	 * Whether passkeys get a tab of their own in My Account.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function tab(): bool {
		/**
		 * Filter whether passkeys get a tab of their own in WooCommerce's My
		 * Account. False puts them under Account details instead.
		 *
		 * @param bool $tab True by default.
		 *
		 * @since 1.0.0
		 */
		return (bool) apply_filters( $this->context . '_woocommerce_account_tab', true );
	}

	/**
	 * WooCommerce's account addresses, with the tab's.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, string> $vars Query var => address, as WooCommerce keeps them.
	 *
	 * @return array<string, string>
	 */
	public function query_vars( array $vars ): array {
		$vars[ self::ENDPOINT ] = self::ENDPOINT;

		return $vars;
	}

	/**
	 * My Account's menu, with Passkeys after Account details -- or, where a
	 * shop has taken that out, before Log out.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, string> $items Key => label.
	 *
	 * @return array<string, string>
	 */
	public function menu_items( array $items ): array {
		$label = __( 'Passkeys', 'sugarcommerce' );
		$after = isset( $items['edit-account'] ) ? 'edit-account' : null;
		$menu  = array();

		foreach ( $items as $key => $item ) {
			if ( null === $after && 'customer-logout' === $key ) {
				$menu[ self::ENDPOINT ] = $label;
			}

			$menu[ $key ] = $item;

			if ( $after === $key ) {
				$menu[ self::ENDPOINT ] = $label;
			}
		}

		$menu[ self::ENDPOINT ] ??= $label;

		return $menu;
	}

	/**
	 * The tab's page title.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function title(): string {
		return __( 'Passkeys', 'sugarcommerce' );
	}

	/**
	 * Rebuild the rewrite rules once, so `/my-account/passkeys/` is found:
	 * the first time the tab is there with WooCommerce running, and again
	 * only if the address changes. Remembered in `{context}_woocommerce_endpoint`.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function learn_address(): void {
		$option = $this->context . '_woocommerce_endpoint';

		if ( ! function_exists( 'WC' ) || self::ENDPOINT === get_option( $option ) ) {
			return;
		}

		flush_rewrite_rules( false );
		update_option( $option, self::ENDPOINT, false );
	}

	/**
	 * WooCommerce's login form fields.
	 *
	 * @since 1.0.0
	 *
	 * @return array{username: string, redirect: string, class: string}
	 */
	protected function fields(): array {
		return array(
			'username' => '#username',
			'redirect' => 'input[name="redirect"]',
			'class'    => 'woocommerce-button button',
		);
	}

	/**
	 * The account section's filter calls WooCommerce `woocommerce`.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	protected function name(): string {
		return 'woocommerce';
	}

	/**
	 * WooCommerce's account table, which it stacks into cards on a phone,
	 * and its buttons -- with the theme's button look on a block theme, as
	 * WooCommerce's own templates have.
	 *
	 * @since 1.0.0
	 *
	 * @return array{table_class: string, button_class: string}
	 */
	protected function look(): array {
		$theme = function_exists( 'wc_wp_theme_get_element_class_name' ) ? (string) wc_wp_theme_get_element_class_name( 'button' ) : '';

		return array(
			'table_class'  => 'woocommerce-table shop_table shop_table_responsive',
			'button_class' => trim( 'woocommerce-Button button ' . $theme ),
		);
	}
}
