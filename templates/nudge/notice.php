<?php
/**
 * The admin notice asking someone with no passkey to add one.
 *
 * Override by copying to yourtheme/{plugin-slug}/nudge/notice.php.
 *
 * @package SugarCommerce\Passkeys
 * @version 1.0.0
 *
 * @var string $kind      `suggest`, or `required` when their role signs in with passkeys only.
 * @var string $add_url   Their profile's Passkeys section.
 * @var string $later_url "Not now": puts the notice off.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="notice <?php echo 'required' === $kind ? 'notice-warning' : 'notice-info'; ?> sc-passkeys-nudge">
	<p>
		<?php if ( 'required' === $kind ) : ?>
			<strong><?php esc_html_e( 'Your account signs in with a passkey.', 'sugarcommerce' ); ?></strong>
			<?php esc_html_e( 'Add one now: until you do, your password still works.', 'sugarcommerce' ); ?>
		<?php else : ?>
			<strong><?php esc_html_e( 'Sign in faster with a passkey.', 'sugarcommerce' ); ?></strong>
			<?php esc_html_e( 'Use Face ID, Touch ID, Windows Hello, your phone or a security key instead of typing a password.', 'sugarcommerce' ); ?>
		<?php endif; ?>
	</p>
	<p>
		<a class="button button-primary" href="<?php echo esc_url( $add_url ); ?>"><?php esc_html_e( 'Add a passkey', 'sugarcommerce' ); ?></a>
		<a class="button-link" href="<?php echo esc_url( $later_url ); ?>"><?php esc_html_e( 'Not now', 'sugarcommerce' ); ?></a>
	</p>
</div>
