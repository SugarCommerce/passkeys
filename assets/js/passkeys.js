/**
 * Passkeys in the browser: the WebAuthn calls and the REST round trips,
 * nothing else. The screens that use it are in login.js and profile.js.
 *
 * Uses the browser's own JSON converters
 * (PublicKeyCredential.parseCreationOptionsFromJSON and toJSON), so there
 * is no base64 handling here and no library. A browser without them is
 * reported as unsupported and offered nothing.
 *
 *     const passkeys = SugarCommercePasskeys.client( { root: '/wp-json/myplugin/v1/', nonce } );
 *     await passkeys.add( 'MacBook' );
 *     const { redirect_to } = await passkeys.signIn( { remember: true } );
 *
 * Errors are thrown as PasskeyError with a `code`: the server's error code,
 * or `cancelled` when the person dismissed the prompt, or `unsupported`.
 * signIn() also sets `picked` when a passkey was chosen and the site
 * refused it.
 *
 * @module passkeys
 */
( function () {
	'use strict';

	/**
	 * English, for a page that hands over no words of its own.
	 */
	const DEFAULT_WORDS = {
		unsupported: 'This browser cannot use passkeys.',
		exists: 'This device already has a passkey for your account.',
		browser: 'The browser could not use a passkey. Please try again.',
		generic: 'Something went wrong. Please try again.',
		blocked: 'Your browser did not show a passkey prompt.',
		cancelled: 'No passkey was used.',
	};

	/**
	 * A refusal, from the server or the browser.
	 */
	class PasskeyError extends Error {
		/**
		 * @param {string} code    A stable code.
		 * @param {string} message For the person.
		 */
		constructor( code, message ) {
			super( message );
			this.name = 'PasskeyError';
			this.code = code;
		}
	}

	/**
	 * Whether this browser can make and use passkeys here.
	 *
	 * @returns {boolean}
	 */
	function supported() {
		return (
			window.isSecureContext &&
			typeof window.PublicKeyCredential === 'function' &&
			typeof PublicKeyCredential.parseCreationOptionsFromJSON === 'function' &&
			typeof PublicKeyCredential.parseRequestOptionsFromJSON === 'function'
		);
	}

	/**
	 * Whether the login form can offer passkeys in its autofill.
	 *
	 * @returns {Promise<boolean>}
	 */
	async function autofillAvailable() {
		return (
			supported() &&
			typeof PublicKeyCredential.isConditionalMediationAvailable === 'function' &&
			PublicKeyCredential.isConditionalMediationAvailable()
		);
	}

	/**
	 * A refusal faster than this, in milliseconds, came from the browser, not a person.
	 */
	const QUICK = 1000;

	/**
	 * How long fetched creation options are used for, in milliseconds: well
	 * inside the challenge's ten minutes.
	 */
	const FRESH = 4 * 60 * 1000;

	/**
	 * Turn what the browser threw into a PasskeyError.
	 *
	 * @param {Error}  error     What the browser threw.
	 * @param {object} words     The sentences.
	 * @param {number} [started] performance.now() when the prompt was asked for.
	 * @returns {PasskeyError}
	 */
	function fromBrowser( error, words, started = 0 ) {
		if ( error instanceof PasskeyError ) {
			return error;
		}

		const name = error && error.name;

		// Refused before a person could have answered: no prompt was shown. A
		// certificate the browser does not trust, a prompt the browser would not
		// open without a fresh click, or a password manager that declined.
		if ( name === 'NotAllowedError' && started && performance.now() - started < QUICK ) {
			return new PasskeyError( 'blocked', words.blocked );
		}

		// The person closed the prompt, or it timed out.
		if ( name === 'NotAllowedError' || name === 'AbortError' ) {
			return new PasskeyError( 'cancelled', words.cancelled );
		}

		if ( name === 'InvalidStateError' ) {
			return new PasskeyError( 'exists', words.exists );
		}

		return new PasskeyError( 'browser', words.browser );
	}

	/**
	 * A client for one plugin's routes.
	 *
	 * @param {{ root: string, nonce?: string, words?: Record<string, string> }} config
	 *        The REST namespace URL, a wp_rest nonce when signed in, and the sentences to show (Scripts::words()).
	 */
	function client( config ) {
		const root  = config.root.replace( /\/?$/, '/' );
		const words = Object.assign( {}, DEFAULT_WORDS, config.words || {} );
		let prepared = null;

		/**
		 * One request.
		 *
		 * @param {string} method HTTP method.
		 * @param {string} path   Under the namespace.
		 * @param {object} [body] JSON body.
		 * @returns {Promise<any>}
		 */
		async function request( method, path, body ) {
			const headers = { Accept: 'application/json' };

			if ( body !== undefined ) {
				headers[ 'Content-Type' ] = 'application/json';
			}

			if ( config.nonce ) {
				headers[ 'X-WP-Nonce' ] = config.nonce;
			}

			const response = await fetch( root + path, {
				method,
				headers,
				credentials: 'same-origin',
				body: body === undefined ? undefined : JSON.stringify( body ),
			} );

			const data = await response.json().catch( () => ( {} ) );

			if ( ! response.ok ) {
				throw new PasskeyError( data.code || 'http_' + response.status, data.message || words.generic );
			}

			return data;
		}

		// With `invite: { login, key }` in the config, add() makes the invited
		// account's first passkey, and signs them in, instead.
		const invite = config.invite ? { login: config.invite.login, key: config.invite.key } : undefined;
		const paths  = invite ? { options: 'invite/options', create: 'invite' } : { options: 'passkeys/options', create: 'passkeys' };

		return {
			/**
			 * Add a passkey to the signed-in account.
			 *
			 * @param {string} [name] What to call it.
			 * @returns {Promise<object>} The passkey, as the server lists it.
			 */
			async add( name = '' ) {
				if ( ! supported() ) {
					throw new PasskeyError( 'unsupported', words.unsupported );
				}

				// Options fetched ahead (prepare()) let the prompt open straight from
				// the click: Safari will not open one once a request has come between.
				const ready   = prepared && performance.now() - prepared.at < FRESH ? await prepared.options : null;
				const options = ready ?? await request( 'POST', paths.options, invite );
				const started = performance.now();
				let credential;

				prepared = null;

				try {
					credential = await navigator.credentials.create( {
						publicKey: PublicKeyCredential.parseCreationOptionsFromJSON( options ),
					} );
				} catch ( error ) {
					throw fromBrowser( error, words, started );
				}

				return request( 'POST', paths.create, Object.assign( { credential: credential.toJSON(), name }, invite ) );
			},

			/**
			 * Fetch the options for adding a passkey ahead of the click, so the
			 * browser's prompt opens from the click itself.
			 *
			 * @returns {Promise<void>}
			 */
			async prepare() {
				if ( ! supported() ) {
					return;
				}

				// Kept as a promise, so a click before it lands waits for it, not a second request.
				const options = request( 'POST', paths.options, invite ).catch( () => null ); // On failure add() fetches them, and says why.

				prepared = { options, at: performance.now() };
				await options;
			},

			/**
			 * Sign in with a passkey.
			 *
			 * @param {{ remember?: boolean, redirectTo?: string, autofill?: boolean, signal?: AbortSignal }} [options]
			 *        `autofill` waits quietly for the person to pick a passkey from the username box's suggestions.
			 * @returns {Promise<{ signed_in: boolean, redirect_to: string }>}
			 */
			async signIn( options = {} ) {
				if ( ! supported() ) {
					throw new PasskeyError( 'unsupported', words.unsupported );
				}

				const publicKey = PublicKeyCredential.parseRequestOptionsFromJSON( await request( 'POST', 'sign-in/options' ) );
				let credential;

				// Autofill waits for the person by design, so only a button press is timed.
				const started = options.autofill ? 0 : performance.now();

				try {
					credential = await navigator.credentials.get( {
						publicKey,
						mediation: options.autofill ? 'conditional' : 'optional',
						signal: options.signal,
					} );
				} catch ( error ) {
					throw fromBrowser( error, words, started );
				}

				try {
					return await request( 'POST', 'sign-in', {
						credential: credential.toJSON(),
						remember: !! options.remember,
						redirect_to: options.redirectTo || '',
					} );
				} catch ( error ) {
					// A passkey this site no longer knows -- removed here, or the
					// site's data reset -- is still offered by the password
					// manager. Tell it to let go, where the browser can (WebAuthn
					// Level 3); nothing is sent anywhere, and it is only a hint.
					if ( error.code && error.code.endsWith( '_passkey_wrong_credential' ) ) {
						PublicKeyCredential.signalUnknownCredential?.( {
							rpId: publicKey.rpId || location.hostname,
							credentialId: credential.id,
						} ).catch( () => {} );
					}

					// A passkey was picked and the site turned it down: the
					// person acted, so a quiet autofill wait may start again.
					error.picked = true;

					throw error;
				}
			},

			/**
			 * The passkeys on an account.
			 *
			 * @param {number} [user] Another account, for an administrator.
			 * @returns {Promise<object[]>}
			 */
			list( user = 0 ) {
				return request( 'GET', 'passkeys' + ( user ? '?user=' + user : '' ) );
			},

			/**
			 * Rename one.
			 *
			 * @param {number} id   The passkey.
			 * @param {string} name The new name.
			 * @param {number} [user] Another account, for an administrator.
			 * @returns {Promise<object>}
			 */
			rename( id, name, user = 0 ) {
				return request( 'PATCH', 'passkeys/' + id, { name, user } );
			},

			/**
			 * Remove one.
			 *
			 * @param {number} id     The passkey.
			 * @param {number} [user] Another account, for an administrator.
			 * @returns {Promise<object>}
			 */
			remove( id, user = 0 ) {
				return request( 'DELETE', 'passkeys/' + id + ( user ? '?user=' + user : '' ) );
			},

			/**
			 * Whether passwords still work for an account, and its recovery
			 * codes left.
			 *
			 * @param {number} [user] Another account, for an administrator.
			 * @returns {Promise<object>}
			 */
			account( user = 0 ) {
				return request( 'GET', 'account' + ( user ? '?user=' + user : '' ) );
			},

			/**
			 * Passkeys only, on or off.
			 *
			 * @param {boolean} on     On or off.
			 * @param {number}  [user] Another account, for an administrator (off only).
			 * @returns {Promise<object>} The account.
			 */
			passkeysOnly( on, user = 0 ) {
				return request( 'PATCH', 'account', { passkeys_only: !! on, user } );
			},

			/**
			 * Confirm the signed-in account's session with one of its passkeys,
			 * before a change that asks for it (`{context}_passkey_confirm`).
			 * Call it from a click: the browser opens the prompt only then.
			 *
			 * @returns {Promise<object>}
			 */
			async confirm() {
				if ( ! supported() ) {
					throw new PasskeyError( 'unsupported', words.unsupported );
				}

				const options = await request( 'POST', 'account/confirm/options' );
				const started = performance.now();
				let credential;

				try {
					credential = await navigator.credentials.get( {
						publicKey: PublicKeyCredential.parseRequestOptionsFromJSON( options ),
					} );
				} catch ( error ) {
					throw fromBrowser( error, words, started );
				}

				return request( 'POST', 'account/confirm', { credential: credential.toJSON() } );
			},

			/**
			 * New recovery codes for the signed-in account, replacing its old ones.
			 *
			 * @returns {Promise<{ codes: string[], account: object }>}
			 */
			recoveryCodes() {
				return request( 'POST', 'account/recovery-codes' );
			},
		};
	}

	window.SugarCommercePasskeys = { client, supported, autofillAvailable, PasskeyError };
}() );
