/**
 * The login form's passkey button and autofill.
 *
 * Reads its settings from `[data-passkeys-login]` (Screens\Login), on
 * wp-login.php or a shop's form: which fields to read are in it. Shown
 * only where the browser can use passkeys. Where it can also offer them in
 * autofill, the username box is marked `webauthn` and a quiet request waits
 * for the person to pick one; the button asks outright, cancelling the
 * quiet one first, since a browser allows one request at a time.
 *
 * @module login
 */
( function () {
	'use strict';

	const api = window.SugarCommercePasskeys;
	const box = document.querySelector( '[data-passkeys-login]' );

	if ( ! api || ! box || ! api.supported() ) {
		return;
	}

	const config  = JSON.parse( box.dataset.passkeysLogin );
	const words   = config.words || {};
	const client  = api.client( config );
	const form    = box.closest( 'form' );
	const button  = box.querySelector( '.sc-passkeys-login__button' );
	const error   = box.querySelector( '.sc-passkeys-login__error' );
	const label   = button.textContent;
	let quiet     = null;

	// wp-login.php's login_form fires above "Remember me" and the submit
	// button: the passkey belongs after them, as the other way in. A shop's
	// form prints it where it goes.
	if ( form && config.atEnd ) {
		form.append( box );
	}

	box.hidden = false;

	/**
	 * The form's own redirect and "Remember me", so a passkey lands where the password would.
	 *
	 * @returns {{ remember: boolean, redirectTo: string }}
	 */
	function formOptions() {
		const remember = form && config.remember && form.querySelector( config.remember );
		const redirect = form && config.redirect && form.querySelector( config.redirect );

		return {
			remember: !! ( remember && remember.checked ),
			redirectTo: ( redirect && redirect.value ) || config.fallback || '',
		};
	}

	/**
	 * Show a refusal, or clear it.
	 *
	 * @param {string} message The sentence; '' to hide.
	 */
	function say( message ) {
		error.hidden = ! message;
		error.querySelector( 'p' ).textContent = message;
	}

	/**
	 * Go where the server says, now that there is a session.
	 *
	 * @param {{ redirect_to: string }} result The sign-in.
	 */
	function arrive( result ) {
		button.disabled    = true;
		button.textContent = words.signed_in || label;
		window.location.assign( result.redirect_to );
	}

	/**
	 * A failure: nothing for a dismissed prompt, the sentence otherwise.
	 *
	 * @param {Error & { code?: string }} failure What was thrown.
	 */
	function failed( failure ) {
		if ( failure.code !== 'cancelled' ) {
			say( failure.message || words.generic );
		}
	}

	/**
	 * Wait quietly for a passkey picked from autofill. Started again after
	 * each attempt, as each challenge is good for one try.
	 */
	async function listen() {
		if ( ! ( await api.autofillAvailable() ) ) {
			return;
		}

		const username = form && config.username && form.querySelector( config.username );

		if ( username && ! /\bwebauthn\b/.test( username.autocomplete ) ) {
			username.autocomplete = ( username.autocomplete || 'username' ) + ' webauthn';
		}

		quiet = new AbortController();

		try {
			arrive( await client.signIn( Object.assign( formOptions(), { autofill: true, signal: quiet.signal } ) ) );
		} catch ( failure ) {
			if ( failure.code !== 'cancelled' ) {
				failed( failure );
				listen();
			}
		}
	}

	button.addEventListener( 'click', async () => {
		if ( quiet ) {
			quiet.abort();
			quiet = null;
		}

		say( '' );
		button.disabled    = true;
		button.textContent = words.working || label;

		try {
			arrive( await client.signIn( formOptions() ) );
		} catch ( failure ) {
			button.disabled    = false;
			button.textContent = label;
			failed( failure );
			listen();
		}
	} );

	listen();
}() );
