/**
 * The passkey button and autofill, on every login form that has one.
 *
 * Each `[data-passkeys-login]` box (login/button.php) carries its own
 * settings: which of its form's fields to read, and where to land. Boxes on
 * the page are set up at once; boxes a page adds later -- EDD's checkout
 * loads its login form after the page -- as they arrive. Shown only where
 * the browser can use passkeys.
 *
 * Where the browser can also offer passkeys in autofill, the first form's
 * username box is marked `webauthn` and a quiet request waits for the
 * person to pick one. A button asks outright, cancelling the quiet request
 * first: a browser allows one request at a time.
 *
 * @module login
 */
( function () {
	'use strict';

	const api = window.SugarCommercePasskeys;

	if ( ! api || ! api.supported() ) {
		return;
	}

	/**
	 * The quiet autofill request waiting, if any: one for the whole page.
	 *
	 * @type {AbortController|null}
	 */
	let quiet = null;

	/**
	 * The box whose form autofill listens on, once one has started it.
	 *
	 * @type {HTMLElement|null}
	 */
	let listening = null;

	/**
	 * Set up one box: its button, its error line and, for the first with a
	 * username field, autofill.
	 *
	 * @param {HTMLElement} box The `[data-passkeys-login]` element.
	 */
	function mount( box ) {
		if ( box.dataset.passkeysMounted ) {
			return;
		}

		box.dataset.passkeysMounted = '1';

		const config = JSON.parse( box.dataset.passkeysLogin );
		const words  = config.words || {};
		const client = api.client( config );
		const form   = box.closest( 'form' );
		const button = box.querySelector( '.sc-passkeys-login__button' );
		const error  = box.querySelector( '.sc-passkeys-login__error' );
		// The words alone change, so an icon before them stays (a theme's copy
		// of the template without the span changes the whole button).
		const text   = button.querySelector( '.sc-passkeys-login__label' ) || button;
		const label  = text.textContent;

		// wp-login.php's login_form fires above "Remember me" and the submit
		// button: the passkey belongs after them, as the other way in. Other
		// forms print it where it goes.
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
			button.disabled  = true;
			text.textContent = words.signed_in || label;
			window.location.assign( result.redirect_to || window.location.href );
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
		 * Wait quietly for a passkey picked from autofill. Started again only
		 * after the person picked one and the site turned it down -- a new
		 * challenge for their next try. Anything else (the browser declining,
		 * the network, too many tries) ends the wait without a word: nobody
		 * did anything, and asking again at once would only loop. The button
		 * still works.
		 */
		async function listen() {
			const username = form && config.username && form.querySelector( config.username );

			if ( ! username || ! ( await api.autofillAvailable() ) ) {
				return;
			}

			if ( ! /\bwebauthn\b/.test( username.autocomplete ) ) {
				username.autocomplete = ( username.autocomplete || 'username' ) + ' webauthn';
			}

			quiet = new AbortController();

			try {
				arrive( await client.signIn( Object.assign( formOptions(), { autofill: true, signal: quiet.signal } ) ) );
			} catch ( failure ) {
				if ( failure.picked ) {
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
			button.disabled  = true;
			text.textContent = words.working || label;

			try {
				arrive( await client.signIn( formOptions() ) );
			} catch ( failure ) {
				button.disabled  = false;
				text.textContent = label;
				failed( failure );

				if ( listening === box ) {
					listen();
				}
			}
		} );

		if ( ! listening && form && config.username && form.querySelector( config.username ) ) {
			listening = box;
			listen();
		}
	}

	/**
	 * Set up every box inside an element, the element included.
	 *
	 * @param {ParentNode} root Where to look.
	 */
	function mountAll( root ) {
		if ( root instanceof HTMLElement && root.matches( '[data-passkeys-login]' ) ) {
			mount( root );
		}

		root.querySelectorAll( '[data-passkeys-login]' ).forEach( mount );
	}

	mountAll( document );

	new MutationObserver( ( changes ) => {
		changes.forEach( ( change ) => {
			change.addedNodes.forEach( ( node ) => {
				if ( node instanceof HTMLElement ) {
					mountAll( node );
				}
			} );
		} );
	} ).observe( document.body, { childList: true, subtree: true } );
}() );
