<?php
/**
 * The Passkey Login block and shortcode, for someone already signed in.
 *
 * Override by copying to yourtheme/{plugin-slug}/login/signed-in.php.
 *
 * @package SugarCommerce\Passkeys
 * @version 1.0.0
 *
 * @var WP_User $user       Who is signed in.
 * @var string  $logout_url Signs out and comes back here.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="sc-passkeys-form sc-passkeys-form--signed-in">
	<p>
		<?php
		/* translators: %s: the person's display name. */
		echo esc_html( sprintf( __( 'You are signed in as %s.', 'sugarcommerce' ), $user->display_name ) );
		?>
		<a href="<?php echo esc_url( $logout_url ); ?>"><?php esc_html_e( 'Log out', 'sugarcommerce' ); ?></a>
	</p>
</div>
