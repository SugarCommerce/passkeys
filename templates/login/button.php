<?php
/**
 * The passkey button: on wp-login.php, a shop's login form and the Passkey
 * Login block. Hidden until the script finds the browser can use passkeys.
 *
 * Override by copying to yourtheme/{plugin-slug}/login/button.php.
 *
 * @package SugarCommerce\Passkeys
 * @version 1.1.0
 *
 * @var array<string, mixed> $config What the script reads: the REST root, words and the form's fields.
 * @var string               $class  The button's classes.
 * @var bool                 $divider Whether an "or" line goes above it, after a password form.
 * @var bool                 $shown   Shown already: in the editor's preview, where no script runs.
 * @var string               $icon    The plugin's icon before the words, an SVG; '' for none.
 */

defined( 'ABSPATH' ) || exit;

use SugarCommerce\Templates\Loader;
?>
<div class="sc-passkeys-login" data-passkeys-login="<?php echo Loader::attribute_json( $config ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON escaped for an attribute. ?>"<?php echo $shown ? '' : ' hidden'; ?>>
	<?php if ( $divider ) : ?>
		<div class="sc-passkeys-login__or"><span><?php esc_html_e( 'or', 'sugarcommerce' ); ?></span></div>
	<?php endif; ?>
	<?php // One line: a space between the icon and the words would show. ?>
	<button type="button" class="<?php echo esc_attr( $class ); ?> sc-passkeys-login__button"><?php if ( '' !== $icon ) : ?><span class="sc-passkeys-login__icon" aria-hidden="true"><?php echo $icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The plugin's own SVG file, read as it is. ?></span><?php endif; ?><span class="sc-passkeys-login__label"><?php esc_html_e( 'Sign in with a passkey', 'sugarcommerce' ); ?></span></button>
	<div class="sc-passkeys-login__error notice notice-error" role="alert" hidden><p></p></div>
</div>
