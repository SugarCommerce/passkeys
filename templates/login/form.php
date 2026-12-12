<?php
/**
 * The Passkey Login block and [{context}_login] shortcode, for a visitor:
 * the username and password form with the passkey button under it, or the
 * passkey button alone.
 *
 * Override by copying to yourtheme/{plugin-slug}/login/form.php. Keep the
 * field names: the form posts to wp-login.php.
 *
 * @package SugarCommerce\Passkeys
 * @version 1.0.0
 *
 * @var string $id       A prefix for this form's element ids, unique on the page.
 * @var bool   $password Whether the username and password fields show.
 * @var string $action   Where the form posts: wp-login.php.
 * @var string $redirect Where a visitor lands, signed in.
 * @var string $button   The passkey button (login/button.php), or '' when nobody has a passkey yet.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="sc-passkeys-form">
	<?php if ( $password ) : ?>
		<form class="sc-passkeys-form__form" method="post" action="<?php echo esc_url( $action ); ?>">
			<p class="sc-passkeys-form__field">
				<label for="<?php echo esc_attr( $id ); ?>-user"><?php esc_html_e( 'Username or Email Address', 'sugarcommerce' ); ?></label>
				<input type="text" name="log" id="<?php echo esc_attr( $id ); ?>-user" autocomplete="username" autocapitalize="off" required>
			</p>
			<p class="sc-passkeys-form__field">
				<label for="<?php echo esc_attr( $id ); ?>-pass"><?php esc_html_e( 'Password', 'sugarcommerce' ); ?></label>
				<input type="password" name="pwd" id="<?php echo esc_attr( $id ); ?>-pass" autocomplete="current-password" spellcheck="false" required>
			</p>
			<p class="sc-passkeys-form__remember">
				<label><input type="checkbox" name="rememberme" id="<?php echo esc_attr( $id ); ?>-remember" value="forever"> <?php esc_html_e( 'Remember Me', 'sugarcommerce' ); ?></label>
			</p>
			<p class="sc-passkeys-form__submit">
				<button type="submit" class="wp-element-button"><?php esc_html_e( 'Log In', 'sugarcommerce' ); ?></button>
				<input type="hidden" name="redirect_to" value="<?php echo esc_url( $redirect ); ?>">
			</p>
			<?php echo $button; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- login/button.php, escaped there. ?>
			<p class="sc-passkeys-form__lost">
				<a href="<?php echo esc_url( wp_lostpassword_url( $redirect ) ); ?>"><?php esc_html_e( 'Lost your password?', 'sugarcommerce' ); ?></a>
			</p>
		</form>
	<?php else : ?>
		<?php echo $button; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- login/button.php, escaped there. ?>
	<?php endif; ?>
</div>
