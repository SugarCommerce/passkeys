<?php
/**
 * The Manage Passkeys block and [{context}_manage] shortcode, for someone
 * signed in: add a passkey, the list with rename and revoke, then
 * passkeys only and recovery codes (drawn by profile.js).
 *
 * Override by copying to yourtheme/{plugin-slug}/manage/passkeys.php. Keep
 * the `sc-passkeys-profile__*` classes and `data-passkeys-profile`:
 * profile.js finds its parts by them.
 *
 * @package SugarCommerce\Passkeys
 * @version 1.1.0
 *
 * @var string                $id          The section's element id, unique on the page.
 * @var string                $config      What profile.js starts from, as JSON; '' in the editor.
 * @var bool                  $preview     Whether it is the editor's sample.
 * @var bool                  $account     Whether passkeys only and recovery codes are shown.
 * @var bool                  $description Whether the paragraph at the top is shown.
 * @var bool                  $compact     No name box, the add button under the list, and
 *                                         passwords and recovery codes folded away.
 * @var bool                  $icons       Whether rename and revoke are icons (or text).
 * @var string                $table_class The list's classes: the theme's look, or a shop's.
 * @var string                $button      The buttons' classes.
 * @var array<string, string> $columns     The list's headings.
 * @var array<string, string> $labels      The name box's label (`name`), its help (`help`) and the add button (`add`).
 * @var array<int, array{name: string, kind: string, created: string, created_full: string, used: string, used_full: string}> $samples
 *                                         The editor's made-up passkeys.
 * @var int                   $max_name    The longest name a passkey can have.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="sc-passkeys-profile sc-passkeys-manage" id="<?php echo esc_attr( $id ); ?>"<?php echo $preview ? '' : ' data-passkeys-profile="' . esc_attr( $config ) . '"'; ?>>
	<?php if ( $description ) : ?>
		<p class="sc-passkeys-manage__intro">
			<?php esc_html_e( 'Sign in with your face, fingerprint, device PIN or a security key instead of a password. Each passkey stays on your device or in your password manager; this site only keeps a public key.', 'sugarcommerce' ); ?>
		</p>
	<?php endif; ?>

	<?php ob_start(); ?>
	<div class="sc-passkeys-profile__add sc-passkeys-manage__add"<?php echo $preview ? '' : ' hidden'; ?>>
		<?php if ( ! $compact ) : ?>
			<p class="sc-passkeys-manage__field">
				<label for="<?php echo esc_attr( $id . '-name' ); ?>"><?php echo esc_html( $labels['name'] ); ?></label>
				<input type="text" id="<?php echo esc_attr( $id . '-name' ); ?>" class="sc-passkeys-profile__name" maxlength="<?php echo (int) $max_name; ?>" aria-describedby="<?php echo esc_attr( $id . '-name-help' ); ?>" autocomplete="off" spellcheck="false">
				<span class="sc-passkeys-manage__help" id="<?php echo esc_attr( $id . '-name-help' ); ?>"><?php echo esc_html( $labels['help'] ); ?></span>
			</p>
		<?php endif; ?>
		<p>
			<button type="button" class="<?php echo esc_attr( $button ); ?> sc-passkeys-profile__add-button"><?php echo esc_html( $labels['add'] ); ?></button>
		</p>
	</div>
	<p class="sc-passkeys-profile__unsupported" hidden><?php esc_html_e( 'This browser cannot make passkeys. Try a current version of Safari, Chrome, Edge or Firefox.', 'sugarcommerce' ); ?></p>
	<?php $adder = (string) ob_get_clean(); ?>

	<?php
	// Compact: the list first, then the button that adds to it.
	if ( ! $compact ) {
		echo $adder; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
	}
	?>

	<div class="sc-passkeys-profile__notice" role="status" aria-live="polite"></div>

	<table class="sc-passkeys-profile__list <?php echo esc_attr( $table_class ); ?>">
		<thead>
			<tr>
				<?php foreach ( $columns as $key => $heading ) : ?>
					<th scope="col" class="<?php echo esc_attr( 'name' === $key ? 'column-primary' : ( 'manage' === $key ? 'sc-passkeys-profile__actions' : '' ) ); ?>"><?php echo esc_html( $heading ); ?></th>
				<?php endforeach; ?>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $samples as $sample ) : ?>
				<tr>
					<td class="column-primary" data-title="<?php echo esc_attr( $columns['name'] ); ?>">
						<strong><?php echo esc_html( $sample['name'] ); ?></strong>
						<?php if ( '' !== $sample['kind'] ) : ?>
							<span class="sc-passkeys-profile__kind"><?php echo esc_html( $sample['kind'] ); ?></span>
						<?php endif; ?>
					</td>
					<td data-colname="<?php echo esc_attr( $columns['created'] ); ?>" data-title="<?php echo esc_attr( $columns['created'] ); ?>"><span title="<?php echo esc_attr( $sample['created_full'] ); ?>"><?php echo esc_html( $sample['created'] ); ?></span></td>
					<td data-colname="<?php echo esc_attr( $columns['used'] ); ?>" data-title="<?php echo esc_attr( $columns['used'] ); ?>"><span title="<?php echo esc_attr( $sample['used_full'] ); ?>"><?php echo esc_html( $sample['used'] ); ?></span></td>
					<td data-colname="<?php echo esc_attr( $columns['manage'] ); ?>" data-title="<?php echo esc_attr( $columns['manage'] ); ?>" class="sc-passkeys-profile__actions">
						<?php if ( $icons ) : ?>
							<button type="button" class="sc-passkeys-icon-button" aria-label="<?php esc_attr_e( 'Rename', 'sugarcommerce' ); ?>" title="<?php esc_attr_e( 'Rename', 'sugarcommerce' ); ?>" disabled><?php echo \SugarCommerce\Passkeys\Screens\Manage::icon( 'rename' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup, its one value escaped there. ?></button>
							<button type="button" class="sc-passkeys-icon-button is-destructive" aria-label="<?php esc_attr_e( 'Revoke', 'sugarcommerce' ); ?>" title="<?php esc_attr_e( 'Revoke', 'sugarcommerce' ); ?>" disabled><?php echo \SugarCommerce\Passkeys\Screens\Manage::icon( 'revoke' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup, its one value escaped there. ?></button>
						<?php else : ?>
							<button type="button" class="<?php echo esc_attr( $button ); ?> is-small" disabled><?php esc_html_e( 'Rename', 'sugarcommerce' ); ?></button>
							<button type="button" class="<?php echo esc_attr( $button ); ?> is-small is-destructive" disabled><?php esc_html_e( 'Revoke', 'sugarcommerce' ); ?></button>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<?php
	if ( $compact ) {
		echo $adder; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
	}
	?>

	<?php if ( $account && $compact ) : ?>
		<?php // Folded away; profile.js hides it when the site has nothing to show here. ?>
		<details class="sc-passkeys-manage__more">
			<summary><?php esc_html_e( 'Passwords and recovery codes', 'sugarcommerce' ); ?></summary>
			<div class="sc-passkeys-profile__account"></div>
		</details>
	<?php elseif ( $account ) : ?>
		<?php // Passkeys only and recovery codes, drawn by profile.js from `account`. ?>
		<div class="sc-passkeys-profile__account"></div>
	<?php endif; ?>

	<noscript><p><?php esc_html_e( 'Managing passkeys needs JavaScript. Please turn it on and load the page again.', 'sugarcommerce' ); ?></p></noscript>
</div>
