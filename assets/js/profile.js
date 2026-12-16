/**
 * The profile screen's Passkeys section: add, rename, remove.
 *
 * Reads its settings, and the passkeys to start with, from each
 * `[data-passkeys-profile]` (Screens\Profile, or Screens\Manage on the front
 * of the site), so the list is there without a request. Every change goes
 * through the REST routes and the list is drawn again from what they answer.
 *
 * On the front (`front`), buttons and notices take the theme's classes
 * instead of the admin's, and a section shown inside another site's frame
 * does nothing: a click there could be someone else's trick.
 *
 * @module profile
 */
( function () {
	'use strict';

	const api = window.SugarCommercePasskeys;

	if ( ! api ) {
		return;
	}

	/**
	 * Whether the page is inside a frame from another site.
	 *
	 * @returns {boolean}
	 */
	function framed() {
		try {
			return window.top !== window.self && window.top.location.origin !== window.location.origin;
		} catch {
			// Reading another site's address throws: that is the answer.
			return true;
		}
	}

	document.querySelectorAll( '[data-passkeys-profile]' ).forEach( section );

	/**
	 * One Passkeys section.
	 *
	 * @param {HTMLElement} root The section.
	 */
	function section( root ) {
		const config   = JSON.parse( root.dataset.passkeysProfile );
		const words    = config.words || {};
		const front    = Boolean( config.front );
		const css      = front
			? { button: ( ( config.classes && config.classes.button ) || 'wp-element-button' ) + ' sc-passkeys-button', primary: 'is-primary', delete: 'is-destructive', small: 'is-small', secondary: 'is-secondary', text: 'sc-passkeys-input' }
			: { button: 'button', primary: 'button-primary', delete: 'delete', small: 'button-small', secondary: 'button-secondary', text: 'regular-text' };
		const client   = api.client( config );
		const body     = root.querySelector( '.sc-passkeys-profile__list tbody' );
		const notice   = root.querySelector( '.sc-passkeys-profile__notice' );
		const adder    = root.querySelector( '.sc-passkeys-profile__add' );
		const nameBox  = root.querySelector( '.sc-passkeys-profile__name' );
		const addBtn   = root.querySelector( '.sc-passkeys-profile__add-button' );
		const dates    = new Intl.DateTimeFormat( document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' } );
		const headings = Array.from( root.querySelectorAll( '.sc-passkeys-profile__list thead th' ), ( th ) => th.textContent.trim() );
		const block    = root.querySelector( '.sc-passkeys-profile__account' );
		const style    = config.dates || 'datetime';
		const days     = new Intl.DateTimeFormat( document.documentElement.lang || undefined, { dateStyle: 'medium' } );
		const relative = new Intl.RelativeTimeFormat( document.documentElement.lang || undefined, { numeric: 'auto' } );
		const icons    = front && config.buttons === 'icons' ? config.icons || {} : null;
		const marks    = front ? config.notices || {} : {};
		const onlyId   = ( root.id || 'sc-passkeys' ) + '-only';
		let passkeys   = config.passkeys || [];
		let account    = config.account || null;

		/**
		 * An element.
		 *
		 * @param {string} tag        The tag.
		 * @param {object} [props]    Properties to set.
		 * @param {Array<Node|string>} [children] Its contents.
		 * @returns {HTMLElement}
		 */
		function el( tag, props = {}, children = [] ) {
			const node = Object.assign( document.createElement( tag ), props );
			node.append( ...children );

			return node;
		}

		/**
		 * A stored UTC time, in the reader's own: as `dates` asks --
		 * `relative` ("2 days ago", the date once it is a month old), `date`
		 * or `datetime` -- with the full date and time as its tooltip.
		 *
		 * @param {string} utc `Y-m-d H:i:s`, or ''.
		 * @returns {Node}
		 */
		function when( utc ) {
			const date = utc ? new Date( utc.replace( ' ', 'T' ) + 'Z' ) : null;

			if ( ! date || Number.isNaN( date.getTime() ) ) {
				return document.createTextNode( words.never );
			}

			const full = dates.format( date );
			let text   = full;

			if ( style === 'date' ) {
				text = days.format( date );
			} else if ( style === 'relative' ) {
				text = ago( date );
			}

			return el( 'time', { dateTime: date.toISOString(), title: full, textContent: text } );
		}

		/**
		 * How long ago, in the reader's language; the date past a month.
		 *
		 * @param {Date} date The moment.
		 * @returns {string}
		 */
		function ago( date ) {
			const seconds = Math.round( ( date.getTime() - Date.now() ) / 1000 );
			const past    = Math.abs( seconds );

			if ( past < 45 ) {
				return relative.format( 0, 'second' );
			}

			if ( past < 3600 ) {
				return relative.format( Math.round( seconds / 60 ), 'minute' );
			}

			if ( past < 86400 ) {
				return relative.format( Math.round( seconds / 3600 ), 'hour' );
			}

			if ( past < 30 * 86400 ) {
				return relative.format( Math.round( seconds / 86400 ), 'day' );
			}

			return days.format( date );
		}

		/**
		 * An icon, drawn from the shapes the server sends (Screens\Manage::ICONS).
		 *
		 * @param {string} name Its key.
		 * @returns {SVGElement}
		 */
		function icon( name ) {
			const ns  = 'http://www.w3.org/2000/svg';
			const svg = document.createElementNS( ns, 'svg' );

			Object.entries( { viewBox: '0 0 24 24', width: '24', height: '24', fill: 'none', stroke: 'currentColor', 'stroke-width': '1.5', 'aria-hidden': 'true', focusable: 'false' } )
				.forEach( ( [ key, value ] ) => svg.setAttribute( key, value ) );

			( icons[ name ] || [] ).forEach( ( shape ) => {
				const path = document.createElementNS( ns, 'path' );
				path.setAttribute( 'd', shape.d );

				if ( shape.fill ) {
					path.setAttribute( 'fill', 'currentColor' );
				}

				svg.append( path );
			} );

			return svg;
		}

		/**
		 * A row's button: an icon, labelled for screen readers and as a
		 * tooltip, where the section asks for icons; otherwise its words.
		 *
		 * @param {string}   name    The icon's key.
		 * @param {string}   text    What it does.
		 * @param {string}   label   Its full label, naming the passkey.
		 * @param {Function} onClick What it does.
		 * @param {string}   [extra] More classes for the text button.
		 * @returns {HTMLButtonElement}
		 */
		function action( name, text, label, onClick, extra = '' ) {
			if ( ! icons ) {
				const node = button( text, onClick, ( extra + ( front ? ' ' + css.small : '' ) ).trim() );
				node.setAttribute( 'aria-label', label );

				return node;
			}

			const node = el( 'button', { type: 'button', className: 'sc-passkeys-icon-button' + ( extra === css.delete ? ' is-destructive' : '' ), title: label } );
			node.setAttribute( 'aria-label', label );
			node.append( icon( name ) );
			node.addEventListener( 'click', onClick );

			return node;
		}

		/**
		 * Say something above the list: a notice, and for a stale session a
		 * link to sign in again.
		 *
		 * @param {string}  message The sentence; '' to clear.
		 * @param {string}  [type]  `success`, `error` or `info`: the element's
		 *                          `is-{type}`, and the plugin's icon for it.
		 * @param {string}  [code]  The error code, if any.
		 */
		function say( message, type = 'success', code = '' ) {
			notice.replaceChildren();

			if ( ! message ) {
				return;
			}

			const line = el( 'p', {}, [ message ] );

			if ( /_reauth$/.test( code ) ) {
				line.append( ' ', el( 'a', { href: config.reauth, textContent: words.reauth } ) );
			}

			// A change that asks for a passkey first: confirm from a click, then try again.
			if ( /_passkey_confirm$/.test( code ) ) {
				line.append(
					' ',
					button( words.confirm, async () => {
						try {
							await client.confirm();
							say( words.confirmed );
						} catch ( failure ) {
							failed( failure );
						}
					}, css.small )
				);
			}

			const box = el( 'div', { className: front ? 'sc-passkeys-notice is-' + type : 'notice inline notice-' + type } );

			// The plugin's own icon for this kind (Owners\Screen `notice_icons`), its markup.
			if ( marks[ type ] ) {
				const art     = document.createElement( 'template' );
				art.innerHTML = marks[ type ];
				box.append( art.content );
			}

			box.append( line );
			notice.append( box );
		}

		/**
		 * A failure, unless it was a dismissed prompt.
		 *
		 * @param {Error & { code?: string }} failure What was thrown.
		 */
		function failed( failure ) {
			// Closing the prompt is a choice, said quietly; anything else is an error.
			say( failure.message || words.generic, failure.code === 'cancelled' ? 'info' : 'error', failure.code );
		}

		/**
		 * A cell, named for its column so a narrow screen can label it.
		 *
		 * @param {number}             column   Its place in the headings.
		 * @param {object}             props    Properties to set.
		 * @param {Array<Node|string>} [children] Its contents.
		 * @returns {HTMLTableCellElement}
		 */
		function cell( column, props, children = [] ) {
			const node = el( 'td', props, children );
			// A shop's responsive table (WooCommerce's) labels each cell from this.
			node.dataset.title = headings[ column ] || '';

			// WordPress's phone layout writes this over the cell, so never on
			// the name: there the row's own toggle stands for the heading.
			if ( ! node.classList.contains( 'column-primary' ) ) {
				node.dataset.colname = node.dataset.title;
			}

			return node;
		}

		/**
		 * One row, or the editor for its name.
		 *
		 * @param {object}  passkey The passkey.
		 * @param {boolean} editing Whether its name is being changed.
		 * @returns {HTMLTableRowElement}
		 */
		function row( passkey, editing ) {
			const kind = passkey.provider || ( passkey.synced ? words.synced : words.device );
			let name;
			let actions;

			if ( editing ) {
				const input = el( 'input', { type: 'text', className: css.text, value: passkey.name, maxLength: 100 } );
				input.setAttribute( 'aria-label', words.rename );

				const save = action( 'save', words.save, words.save, () => run( () => client.rename( passkey.id, input.value, config.user ), words.renamed ), css.primary );
				input.addEventListener( 'keydown', ( event ) => {
					if ( event.key === 'Enter' ) {
						event.preventDefault();
						save.click();
					} else if ( event.key === 'Escape' ) {
						draw();
					}
				} );

				const cancel = action( 'cancel', words.cancel, words.cancel, () => draw() );

				name    = [ input ];
				actions = [ save, ' ', cancel ];
				queueMicrotask( () => input.focus() );
			} else {
				const rename = action( 'rename', words.rename, words.rename + ' "' + passkey.name + '"', () => draw( passkey.id ) );
				const remove = action( 'revoke', words.revoke, words.revoke + ' "' + passkey.name + '"', () => {
					if ( window.confirm( words.revoke_ask ) ) {
						run( async () => {
							await client.remove( passkey.id, config.user );
							forget( passkey );
						}, words.revoked );
					}
				}, css.delete );

				name = [ el( 'strong', { textContent: passkey.name } ) ];

				// Where it lives, under its name -- unless the name already
				// says so, as it does when the owner left it blank.
				if ( kind.trim().toLowerCase() !== passkey.name.trim().toLowerCase() ) {
					name.push( el( 'span', { className: 'sc-passkeys-profile__kind', textContent: kind } ) );
				}

				actions = [ rename, ' ', remove ];
			}

			// On a narrow screen core shows the first column only, with a button
			// to open the rest (common.js), each labelled from its heading. The
			// front has no common.js: its cells stack, labelled by the stylesheet.
			if ( ! front ) {
				name.push( el( 'button', { type: 'button', className: 'toggle-row' }, [
					el( 'span', { className: 'screen-reader-text', textContent: words.details } ),
				] ) );
			}

			return el( 'tr', {}, [
				cell( 0, { className: 'column-primary' }, name ),
				cell( 1, {}, [ when( passkey.created_at ) ] ),
				cell( 2, {}, [ when( passkey.last_used_at ) ] ),
				cell( 3, { className: 'sc-passkeys-profile__actions' }, actions ),
			] );
		}

		/**
		 * Draw the list.
		 *
		 * @param {number} [editing] The passkey whose name is being changed.
		 */
		function draw( editing = 0 ) {
			body.replaceChildren(
				...( passkeys.length
					? passkeys.map( ( passkey ) => row( passkey, passkey.id === editing ) )
					: [ el( 'tr', { className: 'no-items' }, [ el( 'td', { colSpan: 4, textContent: words.none } ) ] ) ] )
			);
		}

		/**
		 * A button.
		 *
		 * @param {string}   text    Its label.
		 * @param {Function} onClick What it does.
		 * @param {string}   [extra] More classes.
		 * @returns {HTMLButtonElement}
		 */
		function button( text, onClick, extra = '' ) {
			const node = el( 'button', { type: 'button', className: ( css.button + ' ' + extra ).trim(), textContent: text } );
			node.addEventListener( 'click', onClick );

			return node;
		}

		/**
		 * How many recovery codes are left, in words.
		 *
		 * @param {number} count How many.
		 * @returns {string}
		 */
		function codesLeft( count ) {
			if ( count === 0 ) {
				return words.codes_none;
			}

			return count === 1 ? words.codes_one : words.codes_many.replace( '%d', String( count ) );
		}

		/**
		 * Passkeys only: a switch for the account's owner, a status and a way
		 * out for an administrator.
		 *
		 * @returns {HTMLElement[]}
		 */
		function onlyPart() {
			const nodes = [ el( 'h3', { textContent: words.only_title } ) ];

			if ( ! config.own ) {
				if ( account.required ) {
					nodes.push( el( 'p', { textContent: words.other_required } ) );
				} else if ( account.chosen ) {
					nodes.push(
						el( 'p', { textContent: words.other_on } ),
						el( 'p', {}, [ button( words.other_allow, () => change( () => client.passkeysOnly( false, config.user ), words.only_off ) ) ] )
					);
				}

				return nodes.length > 1 ? nodes : [];
			}

			const box = el( 'input', { type: 'checkbox', id: onlyId, checked: account.required || account.chosen } );
			box.disabled = account.required || ( ! account.chosen && ! account.ready );
			box.addEventListener( 'change', () => {
				change( () => client.passkeysOnly( box.checked ), box.checked ? words.only_on : words.only_off, () => {
					box.checked = ! box.checked;
				} );
			} );

			let note = words.only_help;

			if ( account.required ) {
				note = words.only_required;
			} else if ( ! account.chosen && ! account.ready ) {
				note = words.only_not_ready;
			}

			nodes.push(
				el( 'label', { htmlFor: onlyId }, [ box, ' ', words.only_label ] ),
				el( 'p', { className: 'description', textContent: note } )
			);

			if ( ( account.required || account.chosen ) && passkeys.length === 0 ) {
				nodes.push( el( 'p', { className: 'description', textContent: words.only_no_passkey } ) );
			}

			return nodes;
		}

		/**
		 * Recovery codes: how many are left, and new ones, shown once.
		 *
		 * @param {string[]} [fresh] Codes just made, to show.
		 * @returns {HTMLElement[]}
		 */
		function codesPart( fresh = [] ) {
			const nodes = [
				el( 'h3', { textContent: words.codes_title } ),
				el( 'p', { className: 'description', textContent: words.codes_help } ),
				el( 'p', { textContent: codesLeft( account.recovery_codes ) } ),
			];

			if ( ! config.own ) {
				return nodes;
			}

			if ( fresh.length ) {
				const text     = fresh.join( '\n' );
				const copy     = button( words.copy, async () => {
					await navigator.clipboard.writeText( text );
					copy.textContent = words.copied;
				} );
				const download = button( words.download, () => {
					const link = el( 'a', {
						href: URL.createObjectURL( new Blob( [ text + '\n' ], { type: 'text/plain' } ) ),
						download: location.hostname + '-recovery-codes.txt',
					} );
					link.click();
					URL.revokeObjectURL( link.href );
				} );

				nodes.push(
					el( 'div', { className: 'sc-passkeys-profile__codes' }, [
						el( 'ol', {}, fresh.map( ( code ) => el( 'li', {}, [ el( 'code', { textContent: code } ) ] ) ) ),
						el( 'p', { className: 'description', textContent: words.codes_shown } ),
						el( 'p', {}, [ copy, ' ', download ] ),
					] )
				);
			}

			// Codes are made by someone holding one of the account's passkeys.
			if ( passkeys.length === 0 ) {
				nodes.push( el( 'p', { className: 'description', textContent: words.codes_first } ) );

				return nodes;
			}

			const make = button( account.recovery_codes > 0 ? words.codes_remake : words.codes_make, async () => {
				if ( account.recovery_codes > 0 && ! window.confirm( words.codes_confirm ) ) {
					return;
				}

				say( '' );

				try {
					const made = await client.recoveryCodes();
					account    = made.account;
					drawAccount( made.codes );
					say( words.codes_made );
				} catch ( failure ) {
					failed( failure );
				}
			}, css.secondary );

			nodes.push( el( 'p', {}, [ make ] ) );

			return nodes;
		}

		/**
		 * Keep the name the owner's password manager shows for their passkeys
		 * in step with the site (a changed email or display name). Browsers
		 * without the signals skip it.
		 *
		 * Never the list of passkeys the site accepts: a browser told that list
		 * hides every other passkey it holds for the account, and a copy of the
		 * site at the same address would hide the ones made on the real one.
		 */
		function signal() {
			const signals = config.signals;

			if ( ! signals || ! signals.userId || ! window.PublicKeyCredential ) {
				return;
			}

			PublicKeyCredential.signalCurrentUserDetails?.( {
				rpId: signals.rpId,
				userId: signals.userId,
				name: signals.name,
				displayName: signals.displayName,
			} )?.catch( () => {} );
		}

		/**
		 * Tell the owner's password manager that a passkey just removed here is
		 * gone, so it stops offering it. Said only of one this site has itself
		 * removed, at the owner's word.
		 *
		 * @param {{ credential_id: string }} passkey The passkey removed.
		 */
		function forget( passkey ) {
			const signals = config.signals;

			if ( ! signals || ! signals.rpId || ! window.PublicKeyCredential ) {
				return;
			}

			PublicKeyCredential.signalUnknownCredential?.( {
				rpId: signals.rpId,
				credentialId: passkey.credential_id,
			} )?.catch( () => {} );
		}

		/**
		 * Draw passkeys only and recovery codes, where the site lets passwords
		 * be turned off at all.
		 *
		 * @param {string[]} [fresh] Recovery codes just made, to show.
		 */
		function drawAccount( fresh = [] ) {
			if ( ! block || ! account ) {
				return;
			}

			block.replaceChildren();

			// Compact keeps this part folded away: nothing to show, nothing to unfold.
			const fold = block.closest( 'details' );

			if ( fold ) {
				fold.hidden = ! account.may_choose && ! account.required;
			}

			if ( ! account.may_choose && ! account.required ) {
				return;
			}

			const parts = [ onlyPart(), codesPart( fresh ) ].filter( ( part ) => part.length );

			// The front: each part under its heading, in the theme's own type.
			if ( front ) {
				block.append( ...parts.map( ( part ) => el( 'div', { className: 'sc-passkeys-manage__part' }, part ) ) );

				return;
			}

			block.append( el( 'table', { className: 'form-table', role: 'presentation' }, [ el( 'tbody', {}, parts.map( settingRow ) ) ] ) );
		}

		/**
		 * One part as a row of core's settings table: its heading on the left,
		 * the rest on the right, like every other setting on the profile.
		 *
		 * @param {HTMLElement[]} part The heading, then what goes under it.
		 * @returns {HTMLTableRowElement}
		 */
		function settingRow( [ heading, ...rest ] ) {
			return el( 'tr', {}, [
				el( 'th', { scope: 'row', textContent: heading.textContent } ),
				el( 'td', {}, rest ),
			] );
		}

		/**
		 * Change the account, then draw it again.
		 *
		 * @param {() => Promise<object>} request  The change; answers with the account.
		 * @param {string}                success  What to say when it worked.
		 * @param {Function}              [undo]   Put the control back when it did not.
		 */
		async function change( request, success, undo ) {
			say( '' );

			try {
				account = await request();
				drawAccount();
				say( success );
			} catch ( failure ) {
				if ( undo ) {
					undo();
				}

				failed( failure );
			}
		}

		/**
		 * Make a change, then fetch and draw the list again.
		 *
		 * @param {() => Promise<unknown>} change  The change.
		 * @param {string}                 success What to say when it worked.
		 */
		async function run( change, success ) {
			say( '' );

			try {
				await change();
				passkeys = await client.list( config.user );
				draw();

				// A passkey more or fewer changes whether passwords can be turned off.
				if ( account ) {
					account = await client.account( config.user );
					drawAccount();
				}

				say( success );
			} catch ( failure ) {
				failed( failure );
			}
		}

		if ( front && framed() ) {
			say( words.framed, 'error' );

			return;
		}

		if ( adder ) {
			if ( api.supported() ) {
				adder.hidden = false;
				client.prepare();

				addBtn.addEventListener( 'click', async () => {
					addBtn.disabled = true;
					say( words.adding );

					// Compact has no name box: the passkey is named after where it lives.
					await run( () => client.add( nameBox ? nameBox.value : '' ), words.added );

					if ( nameBox ) {
						nameBox.value = '';
					}

					addBtn.disabled = false;
					client.prepare();
				} );

				nameBox?.addEventListener( 'keydown', ( event ) => {
					// Enter would submit the whole profile form.
					if ( event.key === 'Enter' ) {
						event.preventDefault();
						addBtn.click();
					}
				} );
			} else {
				root.querySelector( '.sc-passkeys-profile__unsupported' ).hidden = false;
			}
		}

		draw();
		drawAccount();
		signal();
	}
}() );
