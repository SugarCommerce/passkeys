/**
 * The passkey invite page's button: make the invited account's first
 * passkey on this device, then go where the server says, signed in.
 *
 * Reads its settings from `[data-passkeys-invite]` (Screens\Invite).
 *
 * @module invite
 */
( function () {
	'use strict';

	const api  = window.SugarCommercePasskeys;
	const form = document.querySelector( '[data-passkeys-invite]' );

	if ( ! api || ! form ) {
		return;
	}

	const config = JSON.parse( form.dataset.passkeysInvite );
	const words  = config.words || {};
	const button = form.querySelector( '.sc-passkeys-invite__button' );
	const error  = form.querySelector( '.sc-passkeys-login__error' );
	const label  = button.textContent;

	if ( ! api.supported() ) {
		form.querySelector( '.sc-passkeys-invite__unsupported' ).hidden = false;
		return;
	}

	const client = api.client( config );

	button.hidden = false;
	client.prepare();

	button.addEventListener( 'click', async () => {
		error.hidden       = true;
		button.disabled    = true;
		button.textContent = words.working || label;

		try {
			const made = await client.add();

			button.textContent = words.signed_in || label;
			window.location.assign( made.redirect_to );
		} catch ( failure ) {
			button.disabled    = false;
			button.textContent = label;

			if ( failure.code !== 'cancelled' ) {
				error.querySelector( 'p' ).textContent = failure.message || words.generic;
				error.hidden = false;
			}

			client.prepare();
		}
	} );
}() );
