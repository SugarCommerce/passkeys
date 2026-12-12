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
	 * A browser exception as a PasskeyError.
	 *
	 * @param {unknown}                error What navigator.credentials threw.
	 * @param {Record<string, string>} words The sentences to use.
	 * @returns {PasskeyError}
	 */
	function fromBrowser( error, words ) {
		if ( error instanceof PasskeyError ) {
			return error;
		}

		const name = error && error.name;

		// The person closed the prompt, or it timed out: not an error to show.
		if ( name === 'NotAllowedError' || name === 'AbortError' ) {
			return new PasskeyError( 'cancelled', '' );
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

				const options = await request( 'POST', 'passkeys/options' );
				let credential;

				try {
					credential = await navigator.credentials.create( {
						publicKey: PublicKeyCredential.parseCreationOptionsFromJSON( options ),
					} );
				} catch ( error ) {
					throw fromBrowser( error, words );
				}

				return request( 'POST', 'passkeys', { credential: credential.toJSON(), name } );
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

				try {
					credential = await navigator.credentials.get( {
						publicKey,
						mediation: options.autofill ? 'conditional' : 'optional',
						signal: options.signal,
					} );
				} catch ( error ) {
					throw fromBrowser( error, words );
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
