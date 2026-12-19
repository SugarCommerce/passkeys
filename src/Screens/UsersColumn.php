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
use SugarCommerce\Sanitize\Input;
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
	public function __construct( private readonly Passkeys $passkeys, private readonly string $context ) {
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
		add_filter( 'bulk_actions-users', array( $this, 'bulk_action' ) );
		add_action( 'restrict_manage_users', array( $this, 'nonce' ) );
		add_filter( 'handle_bulk_actions-users', array( $this, 'bulk_invite' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'invited' ) );
	}

	/**
	 * "Send passkey invite" in the list's Bulk actions.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, string> $actions The bulk actions.
	 *
	 * @return array<string, string>
	 */
	public function bulk_action( mixed $actions ): array {
		$actions = (array) $actions;

		if ( current_user_can( 'edit_users' ) ) {
			$actions[ $this->context . '_invite' ] = __( 'Send passkey invite', 'sugarcommerce' );
		}

		return $actions;
	}

	/**
	 * The bulk action's own nonce, in the list's form.
	 *
	 * Core checks the list's nonce for its own bulk actions only, and takes
	 * it out of the address before a plugin's is asked. Without one of its
	 * own, a link on any page would send invites as whoever followed it.
	 *
	 * @since 1.0.0
	 *
	 * @param string $which `top` or `bottom`: the form holds both.
	 *
	 * @return void
	 */
	public function nonce( mixed $which ): void {
		if ( 'top' === $which && current_user_can( 'edit_users' ) ) {
			wp_nonce_field( $this->context . '_invite', $this->context . '_nonce', false );
		}
	}

	/**
	 * Send an invite to each account picked that may have one: one this
	 * person may edit, with an email address, no passkey yet and no second
	 * step (Passkeys::invitable()). The request must carry the action's own
	 * nonce (nonce()): core has checked none for it.
	 *
	 * @since 1.0.0
	 *
	 * @param string    $redirect Where the list goes back to.
	 * @param string    $action   The bulk action.
	 * @param int[]     $user_ids The accounts picked.
	 *
	 * @return string
	 */
	public function bulk_invite( mixed $redirect, mixed $action, mixed $user_ids ): string {
		$redirect = (string) $redirect;

		if ( $this->context . '_invite' !== $action ) {
			return $redirect;
		}

		check_admin_referer( $this->context . '_invite', $this->context . '_nonce' );

		$ids    = Input::id_list( (array) $user_ids );
		$counts = $this->passkeys->counts( $ids );
		$tally  = array(
			'sent'    => 0,
			'skipped' => 0,
			'failed'  => 0,
		);

		foreach ( $ids as $id ) {
			$user = get_userdata( $id );

			if ( ! $user instanceof WP_User || ! current_user_can( 'edit_user', $id ) || '' === $user->user_email || ( $counts[ $id ] ?? 0 ) > 0 || ! $this->passkeys->invitable( $user ) ) {
				++$tally['skipped'];
				continue;
			}

			++$tally[ $this->passkeys->send_invite( $user ) ? 'sent' : 'failed' ];
		}

		return add_query_arg( array( $this->context . '_invites' => implode( '-', $tally ) ), remove_query_arg( $this->context . '_invites', $redirect ) );
	}

	/**
	 * Say how the invites went.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function invited(): void {
		$raw = isset( $_GET[ $this->context . '_invites' ] ) ? sanitize_text_field( wp_unslash( (string) $_GET[ $this->context . '_invites' ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only says what happened.

		if ( 1 !== preg_match( '/^(\d+)-(\d+)-(\d+)$/', $raw, $n ) || 'users' !== ( get_current_screen()->id ?? '' ) ) {
			return;
		}

		list( , $sent, $skipped, $failed ) = array_map( 'intval', $n );

		if ( $sent > 0 ) {
			/* translators: %d: how many people were sent an invite. */
			$text = sprintf( _n( 'Passkey invite sent to %d person. Each link works once, for a few days.', 'Passkey invites sent to %d people. Each link works once, for a few days.', $sent, 'sugarcommerce' ), $sent );
			wp_admin_notice(
				esc_html( $text ),
				array(
					'type'        => 'success',
					'dismissible' => true,
				)
			);
		}

		if ( $skipped > 0 ) {
			/* translators: %d: how many accounts were left out. */
			$text = sprintf( _n( '%d account was left out: it already has a passkey, signs in with a second step, or has no email address.', '%d accounts were left out: they already have a passkey, sign in with a second step, or have no email address.', $skipped, 'sugarcommerce' ), $skipped );
			wp_admin_notice(
				esc_html( $text ),
				array(
					'type'        => 'info',
					'dismissible' => true,
				)
			);
		}

		if ( $failed > 0 ) {
			wp_admin_notice( esc_html__( 'Some invites could not be sent. Check that this site can send email.', 'sugarcommerce' ), array( 'type' => 'error' ) );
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
