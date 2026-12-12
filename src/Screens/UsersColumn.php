<?php
/**
 * A "Sign-in" column on the Users list.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Screens;

use SugarCommerce\Passkeys\Passkeys;
use WP_User;

/**
 * How each account signs in, at a glance: "Password", "Password or
 * passkey (2)" or "Passkey only (2)". Hidden like any column from Screen
 * Options. The page's passkeys are counted in one query when the list
 * first asks, not one an account.
 *
 * @since 1.0.0
 */
final class UsersColumn {

	/**
	 * The column's key.
	 *
	 * @var string
	 */
	private string $key;

	/**
	 * Passkeys by account, for the page being drawn.
	 *
	 * @var array<int, int>|null
	 */
	private ?array $counts = null;

	/**
	 * A column.
	 *
	 * @since 1.0.0
	 *
	 * @param Passkeys $passkeys The engine.
	 * @param string   $context  The engine's context, for the column's key.
	 */
	public function __construct( private readonly Passkeys $passkeys, string $context ) {
		$this->key = $context . '_sign_in';
	}

	/**
	 * Hook in.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function hooks(): void {
		add_filter( 'manage_users_columns', array( $this, 'column' ) );
		add_filter( 'manage_users_custom_column', array( $this, 'cell' ), 10, 3 );
		add_action( 'pre_user_query', array( $this, 'forget' ) );
		add_filter( 'user_row_actions', array( $this, 'invite_link' ), 10, 2 );
		add_action( 'admin_post_' . $this->key . '_invite', array( $this, 'invite' ) );
		add_action( 'admin_notices', array( $this, 'invited' ) );
	}

	/**
	 * "Send passkey invite" under an account with no passkey yet.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, string> $actions The row's links.
	 * @param WP_User               $user    The account.
	 *
	 * @return array<string, string>
	 */
	public function invite_link( mixed $actions, mixed $user ): array {
		$actions = (array) $actions;

		if ( ! $user instanceof WP_User || ! current_user_can( 'edit_user', $user->ID ) || ( $this->counts()[ $user->ID ] ?? 0 ) > 0 || '' === $user->user_email ) {
			return $actions;
		}

		$args = array(
			'action' => $this->key . '_invite',
			'user'   => $user->ID,
		);
		$url  = wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), $this->key . '_invite_' . $user->ID );

		$actions[ $this->key . '_invite' ] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Send passkey invite', 'sugarcommerce' ) . '</a>';

		return $actions;
	}

	/**
	 * Send an invite, then back to the list.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function invite(): void {
		$user_id = absint( $_GET['user'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked next.

		check_admin_referer( $this->key . '_invite_' . $user_id );

		$user = get_userdata( $user_id );

		if ( ! $user instanceof WP_User || ! current_user_can( 'edit_user', $user_id ) ) {
			wp_die( esc_html__( 'You cannot invite this account.', 'sugarcommerce' ), 403 );
		}

		$sent = $this->passkeys->send_invite( $user );

		wp_safe_redirect( add_query_arg( $this->key . '_invited', $sent ? $user_id : 'failed', admin_url( 'users.php' ) ) );
		exit;
	}

	/**
	 * Say whether the invite went.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function invited(): void {
		$sent = isset( $_GET[ $this->key . '_invited' ] ) ? sanitize_key( wp_unslash( (string) $_GET[ $this->key . '_invited' ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only says what happened.
		$user = 'failed' !== $sent ? get_userdata( (int) $sent ) : false;

		if ( '' === $sent || 'users' !== ( get_current_screen()->id ?? '' ) ) {
			return;
		}

		if ( $user instanceof WP_User ) {
			/* translators: %s: the person's email address. */
			$text = sprintf( __( 'Passkey invite sent to %s. The link works once, for a few days.', 'sugarcommerce' ), $user->user_email );

			wp_admin_notice(
				esc_html( $text ),
				array(
					'type'        => 'success',
					'dismissible' => true,
				)
			);
		} else {
			wp_admin_notice( esc_html__( 'The invite could not be sent. Check that this site can send email.', 'sugarcommerce' ), array( 'type' => 'error' ) );
		}
	}

	/**
	 * Add the column, before the post count.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, string> $columns The columns.
	 *
	 * @return array<string, string>
	 */
	public function column( array $columns ): array {
		$added = array();

		foreach ( $columns as $key => $label ) {
			if ( 'posts' === $key ) {
				$added[ $this->key ] = __( 'Sign-in', 'sugarcommerce' );
			}

			$added[ $key ] = $label;
		}

		return $added + array( $this->key => __( 'Sign-in', 'sugarcommerce' ) );
	}

	/**
	 * One account's cell.
	 *
	 * @since 1.0.0
	 *
	 * @param string     $output  What is there already.
	 * @param string     $column  The column.
	 * @param int|string $user_id The account.
	 *
	 * @return string
	 */
	public function cell( mixed $output, mixed $column, mixed $user_id ): string {
		$user = get_userdata( (int) $user_id );

		if ( $this->key !== $column || ! $user instanceof WP_User ) {
			return (string) $output;
		}

		$count = $this->counts()[ $user->ID ] ?? 0;

		if ( 0 === $count ) {
			return esc_html__( 'Password', 'sugarcommerce' );
		}

		$text = $this->passkeys->passkeys_only_once_added( $user )
			/* translators: %d: how many passkeys. */
			? sprintf( _n( 'Passkey only (%d)', 'Passkeys only (%d)', $count, 'sugarcommerce' ), $count )
			/* translators: %d: how many passkeys. */
			: sprintf( _n( 'Password or passkey (%d)', 'Password or passkeys (%d)', $count, 'sugarcommerce' ), $count );

		return esc_html( $text );
	}

	/**
	 * A new list of accounts: count again when it is drawn.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function forget(): void {
		$this->counts = null;
	}

	/**
	 * Passkeys for every account on the page, counted once.
	 *
	 * @return array<int, int>
	 */
	private function counts(): array {
		if ( null === $this->counts ) {
			global $wp_list_table;

			$ids = array();

			if ( is_object( $wp_list_table ) && isset( $wp_list_table->items ) && is_array( $wp_list_table->items ) ) {
				$ids = array_map( static fn( mixed $user ): int => $user instanceof WP_User ? $user->ID : (int) $user, array_values( $wp_list_table->items ) );
			}

			$this->counts = $this->passkeys->counts( $ids );
		}

		return $this->counts;
	}
}
