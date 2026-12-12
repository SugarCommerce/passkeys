/**
 * A passkey as Two Factor's second step.
 *
 * The page carries the request options, made for this account once its
 * password was checked. Asks the browser for a passkey, puts the answer in
 * Two Factor's form and submits it: Two Factor checks its nonce and hands
 * the answer to the provider.
 *
 * @package SugarCommerce\Passkeys
 */
( function () {
	'use strict';

	const box = document.querySelector( '[data-passkeys-two-factor]' );

	if ( ! box ) {
		return;
	}

	const config = JSON.parse( box.dataset.passkeysTwoFactor );
	const form   = box.closest( 'form' );
	const field  = form && form.querySelector( 'input[name="' + config.field + '"]' );
	const button = box.querySelector( '.sc-passkeys-two-factor__button' );
	const status = box.querySelector( '.sc-passkeys-two-factor__status' );

	if ( ! form || ! field || ! button ) {
		return;
	}

	/**
	 * Show a line under the button.
	 *
	 * @param {string}  text  What to say.
	 * @param {boolean} error Whether it went wrong.
	 */
	function say( text, error ) {
		status.textContent = text;
		status.classList.toggle( 'is-error', !! error );
	}

	if ( ! window.PublicKeyCredential || ! PublicKeyCredential.parseRequestOptionsFromJSON ) {
		button.disabled = true;
		say( config.words.unsupported, true );

		return;
	}

	button.addEventListener( 'click', async () => {
		button.disabled = true;
		say( config.words.working, false );

		try {
			const credential = await navigator.credentials.get( {
				publicKey: PublicKeyCredential.parseRequestOptionsFromJSON( config.options ),
			} );

			field.value = JSON.stringify( credential.toJSON() );
			form.submit();
		} catch ( error ) {
			button.disabled = false;
			say( error && error.name === 'NotAllowedError' ? '' : config.words.browser, true );
		}
	} );
}() );
