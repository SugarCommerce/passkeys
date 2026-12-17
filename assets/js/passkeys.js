/**
 * Passkeys in the browser: the WebAuthn calls and the REST round trips,
 * nothing else. The screens that use it are in login.js and profile.js.
 *
 * Uses the browser's own JSON converters
 * (PublicKeyCredential.parseCreationOptionsFromJSON and toJSON) where it
 * has them, and does the same by hand where it does not: Safari before 18,
 * Chrome before 129, and password managers whose passkeys carry no
 * toJSON(). No library either way.
 *
 *     const passkeys = SugarCommercePasskeys.client( { root: '/wp-json/myplugin/v1/', nonce } );
 *     await passkeys.add( 'MacBook' );
 *     const { redirect_to } = await passkeys.signIn( { remember: true } );
 *     const stop = passkeys.offer( { button, onSignedIn, onFailed } ); // The button, and the browser's suggestions.
 *
 * Errors are thrown as PasskeyError with a `code`: the server's error code,
 * or `cancelled` when the person dismissed the prompt, `unsupported`,
 * `blocked` when the browser showed no prompt at all, or `distrusted` when
 * it said that was because of the site's certificate.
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
		unexpected: 'This site did not answer as expected. Try again, or sign in another way.',
		blocked: 'Your browser did not show a passkey prompt.',
		distrusted: 'Your browser does not trust this site\'s security certificate, so it will not use a passkey here.',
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
			!! navigator.credentials &&
			typeof navigator.credentials.create === 'function' &&
			typeof navigator.credentials.get === 'function'
		);
	}

	/**
	 * Base64url text as bytes.
	 *
	 * @param {string} text Base64url, padded or not.
	 * @returns {Uint8Array}
	 */
	function bytes( text ) {
		const base64 = text.replace( /-/g, '+' ).replace( /_/g, '/' ).replace( /=+$/, '' );
		const binary = atob( base64 + '==='.slice( ( base64.length + 3 ) % 4 ) );

		return Uint8Array.from( binary, ( character ) => character.charCodeAt( 0 ) );
	}

	/**
	 * Bytes as base64url text, unpadded.
	 *
	 * @param {ArrayBuffer|ArrayBufferView} buffer The bytes.
	 * @returns {string}
	 */
	function encoded( buffer ) {
		const view = buffer instanceof ArrayBuffer ? new Uint8Array( buffer ) : new Uint8Array( buffer.buffer, buffer.byteOffset, buffer.byteLength );
		let binary = '';

		view.forEach( ( byte ) => {
			binary += String.fromCharCode( byte );
		} );

		return btoa( binary ).replace( /\+/g, '-' ).replace( /\//g, '_' ).replace( /=+$/, '' );
	}

	/**
	 * Passkey descriptors (allowCredentials, excludeCredentials), their IDs as bytes.
	 *
	 * @param {Array<{ id: string }>} [list] As the server sent them.
	 * @returns {Array<object>}
	 */
	function described( list ) {
		return ( list || [] ).map( ( passkey ) => Object.assign( {}, passkey, { id: bytes( passkey.id ) } ) );
	}

	/**
	 * The server's creation options as the browser takes them.
	 *
	 * @param {object} json PublicKeyCredentialCreationOptionsJSON.
	 * @returns {PublicKeyCredentialCreationOptions}
	 */
	function creationOptions( json ) {
		if ( typeof PublicKeyCredential.parseCreationOptionsFromJSON === 'function' ) {
			return PublicKeyCredential.parseCreationOptionsFromJSON( json );
		}

		return Object.assign( {}, json, {
			challenge: bytes( json.challenge ),
			user: Object.assign( {}, json.user, { id: bytes( json.user.id ) } ),
			excludeCredentials: described( json.excludeCredentials ),
		} );
	}

	/**
	 * The server's request options as the browser takes them.
	 *
	 * @param {object} json PublicKeyCredentialRequestOptionsJSON.
	 * @returns {PublicKeyCredentialRequestOptions}
	 */
	function requestOptions( json ) {
		if ( typeof PublicKeyCredential.parseRequestOptionsFromJSON === 'function' ) {
			return PublicKeyCredential.parseRequestOptionsFromJSON( json );
		}

		return Object.assign( {}, json, {
			challenge: bytes( json.challenge ),
			allowCredentials: described( json.allowCredentials ),
		} );
	}

	/**
	 * What the browser answered, as the JSON the server reads
	 * (RegistrationResponseJSON or AuthenticationResponseJSON): the
	 * browser's own toJSON(), or the same built by hand.
	 *
	 * @param {PublicKeyCredential} credential From navigator.credentials.
	 * @returns {object}
	 */
	function asJSON( credential ) {
		if ( typeof credential.toJSON === 'function' ) {
			try {
				return credential.toJSON();
			} catch ( error ) {
				// Built by hand, below.
			}
		}

		const answer   = credential.response;
		const id       = encoded( credential.rawId );
		const response = { clientDataJSON: encoded( answer.clientDataJSON ) };

		if ( answer.attestationObject ) {
			response.attestationObject = encoded( answer.attestationObject );
			response.transports        = typeof answer.getTransports === 'function' ? answer.getTransports() : [];
		} else {
			response.authenticatorData = encoded( answer.authenticatorData );
			response.signature         = encoded( answer.signature );

			if ( answer.userHandle && answer.userHandle.byteLength ) {
				response.userHandle = encoded( answer.userHandle );
			}
		}

		return {
			id,
			rawId: id,
			type: credential.type,
			response,
			authenticatorAttachment: credential.authenticatorAttachment || undefined,
			clientExtensionResults: typeof credential.getClientExtensionResults === 'function' ? credential.getClientExtensionResults() : {},
		};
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
	 * Whether the browser refused because it does not trust the site's
	 * certificate. Chrome and the browsers built on it say so in the error's
	 * message, which is English whatever the browser's language ("WebAuthn is
	 * not supported on sites with TLS certificate errors."); a browser that
	 * does not say gets the general sentence.
	 *
	 * @param {Error} error What the browser threw.
	 * @returns {boolean}
	 */
	function distrusted( error ) {
		return /certificate/i.test( String( ( error && error.message ) || '' ) );
	}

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
			// The browser's own words, for whoever opens the console: the
			// sentence on the page names only what the browser names.
			console.warn( 'Passkeys: the browser refused the prompt. ' + name + ': ' + error.message );

			return distrusted( error )
				? new PasskeyError( 'distrusted', words.distrusted || words.blocked )
				: new PasskeyError( 'blocked', words.blocked );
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
	 * @param {{ root: string, nonce?: string, headers?: Record<string, string>, words?: Record<string, string> }} config
	 *        The REST namespace URL, a wp_rest nonce when signed in, headers of the plugin's own to send
	 *        with every request, and the sentences to show (Scripts::words()).
	 */
	function client( config ) {
		const words = Object.assign( {}, DEFAULT_WORDS, config.words || {} );
		let prepared = null;

		/**
		 * A route's address. With plain permalinks the route is itself a
		 * query argument (`?rest_route=`), and another plugin may have put
		 * arguments of its own on the root (`?lang=`): the path goes where
		 * the route is, and everything else stays an argument.
		 *
		 * @param {string} path    Under the namespace.
		 * @param {object} [query] Query arguments; empty ones are left out.
		 * @returns {string}
		 */
		function address( path, query ) {
			const url   = new URL( config.root, window.location.href );
			const route = url.searchParams.get( 'rest_route' );

			if ( route !== null ) {
				url.searchParams.set( 'rest_route', route.replace( /\/?$/, '/' ) + path );
			} else {
				url.pathname = url.pathname.replace( /\/?$/, '/' ) + path;
			}

			Object.entries( query || {} ).forEach( ( [ name, value ] ) => {
				if ( value ) {
					url.searchParams.set( name, value );
				}
			} );

			return url.toString();
		}

		/**
		 * One request.
		 *
		 * @param {string} method  HTTP method.
		 * @param {string} path    Under the namespace.
		 * @param {object} [body]  JSON body.
		 * @param {object} [query] Query arguments.
		 * @returns {Promise<any>}
		 */
		async function request( method, path, body, query ) {
			const headers = { Accept: 'application/json' };

			// PATCH and DELETE go as POST saying which they are, as WordPress's
			// own scripts send them: some servers and firewalls refuse the verbs.
			const override = method === 'PATCH' || method === 'DELETE';

			if ( override ) {
				headers[ 'X-HTTP-Method-Override' ] = method;
			}

			if ( body !== undefined ) {
				headers[ 'Content-Type' ] = 'application/json';
			}

			if ( config.nonce ) {
				headers[ 'X-WP-Nonce' ] = config.nonce;
			}

			// Headers of the plugin's own, such as a nonce its routes check.
			Object.assign( headers, config.headers || {} );

			const response = await fetch( address( path, query ), {
				method: override ? 'POST' : method,
				headers,
				credentials: 'same-origin',
				body: body === undefined ? undefined : JSON.stringify( body ),
			} );

			// `undefined` is what no JSON can be: the answer was not JSON at all.
			const data = await response.json().catch( () => undefined );

			if ( ! response.ok ) {
				throw new PasskeyError( ( data && data.code ) || 'http_' + response.status, ( data && data.message ) || words.generic );
			}

			// Something else answered in the site's place -- another plugin's
			// page printed over the answer, a firewall's -- so nothing here
			// says what happened, and nothing is acted on.
			if ( data === undefined ) {
				throw new PasskeyError( 'unexpected', words.unexpected || words.generic );
			}

			return data;
		}

		// With `invite: { login, key }` in the config, add() makes the invited
		// account's first passkey, and signs them in, instead.
		const invite = config.invite ? { login: config.invite.login, key: config.invite.key } : undefined;
		const paths  = invite ? { options: 'invite/options', create: 'invite' } : { options: 'passkeys/options', create: 'passkeys' };

		const passkeys = {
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
						publicKey: creationOptions( options ),
					} );
				} catch ( error ) {
					throw fromBrowser( error, words, started );
				}

				return request( 'POST', paths.create, Object.assign( { credential: asJSON( credential ), name }, invite ) );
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
			 * @param {{ remember?: boolean, redirectTo?: string, autofill?: boolean, signal?: AbortSignal, extra?: object|function(): Promise<object> }} [options]
			 *        `autofill` waits quietly for the person to pick a passkey from the username box's suggestions;
			 *        `extra` is more to send with the sign-in, or a function giving it once a passkey is picked.
			 * @returns {Promise<{ signed_in: boolean, redirect_to: string }>}
			 */
			async signIn( options = {} ) {
				if ( ! supported() ) {
					throw new PasskeyError( 'unsupported', words.unsupported );
				}

				const publicKey = requestOptions( await request( 'POST', 'sign-in/options' ) );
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

				// More for the plugin's own route -- a bot check's token, say --
				// asked for once a passkey has been picked, so it is fresh.
				const extra = typeof options.extra === 'function' ? await options.extra() : options.extra;

				try {
					return await request( 'POST', 'sign-in', Object.assign( {}, extra || {}, {
						credential: asJSON( credential ),
						remember: !! options.remember,
						redirect_to: options.redirectTo || '',
					} ) );
				} catch ( error ) {
					// A passkey this site does not know is left alone in the
					// password manager: it may be another site's at the same
					// address -- a staging copy, an app beside this one -- and
					// telling the browser to drop it would take it from there.
					// One removed here is dropped then, from the profile.

					// A passkey was picked and the site turned it down: the
					// person acted, so a quiet autofill wait may start again.
					error.picked = true;

					throw error;
				}
			},

			/**
			 * Offer signing in with a passkey in one form: from its button and,
			 * where the browser can, from the suggestions of a box marked
			 * `autocomplete="username webauthn"`.
			 *
			 * One request at a time, which is all a browser allows: a press of
			 * the button takes the quiet one's place, and the quiet one starts
			 * again if the press comes to nothing. A passkey picked from the
			 * suggestions and turned down starts it again twice at most, as a
			 * password manager that picks by itself would otherwise ask for ever.
			 *
			 * Show the button only where supported() says so; nothing is
			 * offered anywhere else.
			 *
			 * @param {{ button: HTMLButtonElement, onSignedIn: function(object): void, onFailed: function(PasskeyError): void, onStart?: function(): void, extra?: object|function(): Promise<object>, remember?: boolean, redirectTo?: string }} options
			 *        `onSignedIn` is given the sign-in's answer, `onFailed` what was thrown, and `onStart` is called
			 *        as the button is pressed; the rest is signIn()'s.
			 * @returns {function(): void} Stops offering: for a form that goes away before anybody signed in.
			 */
			offer( { button, onSignedIn, onFailed, onStart = () => {}, ...options } ) {
				let quiet   = null;
				let asking  = false;
				let stopped = ! supported();
				let tries   = 3;

				const listen = async () => {
					if ( stopped || ! ( await autofillAvailable() ) || stopped || asking || quiet ) {
						return;
					}

					const wait = new AbortController();
					let answer;

					quiet = wait;

					try {
						answer = await passkeys.signIn( { ...options, autofill: true, signal: wait.signal } );
					} catch ( error ) {
						if ( quiet === wait ) {
							quiet = null;
						}

						// Only a passkey that was picked: the browser declining
						// or the network failing is not something anybody did.
						if ( error.picked && ! stopped ) {
							onFailed( error );

							if ( --tries > 0 ) {
								listen();
							}
						}

						return;
					}

					onSignedIn( answer );
				};

				const ask = async () => {
					let answer;

					if ( quiet ) {
						quiet.abort();
						quiet = null;
					}

					asking          = true;
					button.disabled = true;
					onStart();

					try {
						answer = await passkeys.signIn( options );
					} catch ( error ) {
						asking          = false;
						button.disabled = false;

						if ( ! stopped ) {
							onFailed( error );
							listen();
						}

						return;
					}

					onSignedIn( answer );
				};

				button.addEventListener( 'click', ask );
				listen();

				return () => {
					stopped = true;
					button.removeEventListener( 'click', ask );
					button.disabled = false;

					if ( quiet ) {
						quiet.abort();
						quiet = null;
					}
				};
			},

			/**
			 * The passkeys on an account.
			 *
			 * @param {number} [user] Another account, for an administrator.
			 * @returns {Promise<object[]>}
			 */
			list( user = 0 ) {
				return request( 'GET', 'passkeys', undefined, { user } );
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
				return request( 'DELETE', 'passkeys/' + id, undefined, { user } );
			},

			/**
			 * Whether passwords still work for an account, and its recovery
			 * codes left.
			 *
			 * @param {number} [user] Another account, for an administrator.
			 * @returns {Promise<object>}
			 */
			account( user = 0 ) {
				return request( 'GET', 'account', undefined, { user } );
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
						publicKey: requestOptions( options ),
					} );
				} catch ( error ) {
					throw fromBrowser( error, words, started );
				}

				return request( 'POST', 'account/confirm', { credential: asJSON( credential ) } );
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

		return passkeys;
	}

	window.SugarCommercePasskeys = { client, supported, autofillAvailable, requestOptions, asJSON, PasskeyError };
}() );
