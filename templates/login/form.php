<?php
/**
 * The Passkey Login block and [{context}_login] shortcode, for a visitor:
 * core's login form (wp_login_form()) with the passkey button under it, or
 * the passkey button alone.
 *
 * Override by copying to yourtheme/{plugin-slug}/login/form.php. The form's
 * own fields are core's: change them with the `login_form_defaults` filter.
 *
 * @package SugarCommerce\Passkeys
 * @version 1.0.0
 *
 * @var bool   $password Whether it is the username and password form.
 * @var string $form     The form, or the passkey button alone.
 * @var string $redirect Where a visitor lands, signed in.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="sc-passkeys-form">
	<?php echo $form; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core's wp_login_form() or login/button.php, each escaped there. ?>
	<?php if ( $password ) : ?>
		<p class="sc-passkeys-form__lost">
			<a href="<?php echo esc_url( wp_lostpassword_url( $redirect ) ); ?>"><?php esc_html_e( 'Lost your password?', 'sugarcommerce' ); ?></a>
		</p>
	<?php endif; ?>
</div>
