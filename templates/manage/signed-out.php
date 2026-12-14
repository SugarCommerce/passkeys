<?php
/**
 * The Manage Passkeys block and [{context}_manage] shortcode, for a
 * visitor: a way to sign in and come back here.
 *
 * Override by copying to yourtheme/{plugin-slug}/manage/signed-out.php.
 *
 * @package SugarCommerce\Passkeys
 * @version 1.0.0
 *
 * @var string $login_url Signs in and comes back here.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="sc-passkeys-manage sc-passkeys-manage--signed-out">
	<p>
		<?php esc_html_e( 'Sign in to manage your passkeys.', 'sugarcommerce' ); ?>
		<a href="<?php echo esc_url( $login_url ); ?>"><?php esc_html_e( 'Log in', 'sugarcommerce' ); ?></a>
	</p>
</div>
