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
 * @version 1.0.0
 *
 * @var string                $id       The section's element id, unique on the page.
 * @var string                $config   What profile.js starts from, as JSON; '' in the editor.
 * @var bool                  $preview  Whether it is the editor's sample.
 * @var bool                  $account  Whether passkeys only and recovery codes are shown.
 * @var array<string, string> $columns  The list's headings.
 * @var array<int, array{name: string, kept_in: string, created: string, used: string}> $samples
 *                                      The editor's made-up passkeys.
 * @var int                   $max_name The longest name a passkey can have.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="sc-passkeys-profile sc-passkeys-manage" id="<?php echo esc_attr( $id ); ?>"<?php echo $preview ? '' : ' data-passkeys-profile="' . esc_attr( $config ) . '"'; ?>>
	<p class="sc-passkeys-manage__intro">
		<?php esc_html_e( 'Sign in with your face, fingerprint, device PIN or a security key instead of a password. Each passkey stays on your device or in your password manager; this site only keeps a public key.', 'sugarcommerce' ); ?>
	</p>

	<div class="sc-passkeys-profile__add sc-passkeys-manage__add"<?php echo $preview ? '' : ' hidden'; ?>>
		<p class="sc-passkeys-manage__field">
			<label for="<?php echo esc_attr( $id . '-name' ); ?>"><?php esc_html_e( 'New Passkey Name', 'sugarcommerce' ); ?></label>
			<input type="text" id="<?php echo esc_attr( $id . '-name' ); ?>" class="sc-passkeys-profile__name" maxlength="<?php echo (int) $max_name; ?>" aria-describedby="<?php echo esc_attr( $id . '-name-help' ); ?>" autocomplete="off" spellcheck="false">
			<span class="sc-passkeys-manage__help" id="<?php echo esc_attr( $id . '-name-help' ); ?>"><?php esc_html_e( 'Optional. Leave it blank to name it after your device or password manager.', 'sugarcommerce' ); ?></span>
		</p>
		<p>
			<button type="button" class="wp-element-button sc-passkeys-button sc-passkeys-profile__add-button"><?php esc_html_e( 'Add Passkey', 'sugarcommerce' ); ?></button>
		</p>
	</div>
	<p class="sc-passkeys-profile__unsupported" hidden><?php esc_html_e( 'This browser cannot make passkeys. Try a current version of Safari, Chrome, Edge or Firefox.', 'sugarcommerce' ); ?></p>

	<div class="sc-passkeys-profile__notice" role="status" aria-live="polite"></div>

	<table class="sc-passkeys-profile__list sc-passkeys-manage__list">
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
					<td class="column-primary"><strong><?php echo esc_html( $sample['name'] ); ?></strong></td>
					<td data-colname="<?php echo esc_attr( $columns['kept_in'] ); ?>"><?php echo esc_html( $sample['kept_in'] ); ?></td>
					<td data-colname="<?php echo esc_attr( $columns['created'] ); ?>"><?php echo esc_html( $sample['created'] ); ?></td>
					<td data-colname="<?php echo esc_attr( $columns['used'] ); ?>"><?php echo esc_html( $sample['used'] ); ?></td>
					<td data-colname="<?php echo esc_attr( $columns['manage'] ); ?>" class="sc-passkeys-profile__actions">
						<button type="button" class="wp-element-button sc-passkeys-button is-small" disabled><?php esc_html_e( 'Rename', 'sugarcommerce' ); ?></button>
						<button type="button" class="wp-element-button sc-passkeys-button is-small is-destructive" disabled><?php esc_html_e( 'Revoke', 'sugarcommerce' ); ?></button>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<?php if ( $account ) : ?>
		<?php // Passkeys only and recovery codes, drawn by profile.js from `account`. ?>
		<div class="sc-passkeys-profile__account"></div>
	<?php endif; ?>

	<noscript><p><?php esc_html_e( 'Managing passkeys needs JavaScript. Please turn it on and load the page again.', 'sugarcommerce' ); ?></p></noscript>
</div>
