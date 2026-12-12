/**
 * The profile screen's Passkeys section: add, rename, remove.
 *
 * Reads its settings, and the passkeys to start with, from
 * `[data-passkeys-profile]` (Screens\Profile), so the list is there without
 * a request. Every change goes through the REST routes and the list is
 * drawn again from what they answer.
 *
 * @module profile
 */
( function () {
	'use strict';

	const api  = window.SugarCommercePasskeys;
	const root = document.querySelector( '[data-passkeys-profile]' );

	if ( ! api || ! root ) {
		return;
	}

	const config   = JSON.parse( root.dataset.passkeysProfile );
	const words    = config.words || {};
	const client   = api.client( config );
	const body     = root.querySelector( '.sc-passkeys-profile__list tbody' );
	const notice   = root.querySelector( '.sc-passkeys-profile__notice' );
	const adder    = root.querySelector( '.sc-passkeys-profile__add' );
	const nameBox  = root.querySelector( '#sc-passkey-name' );
	const addBtn   = root.querySelector( '.sc-passkeys-profile__add-button' );
	const dates    = new Intl.DateTimeFormat( document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' } );
	const headings = Array.from( root.querySelectorAll( '.sc-passkeys-profile__list thead th' ), ( th ) => th.textContent.trim() );
	let passkeys   = config.passkeys || [];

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
	 * A stored UTC time, in the reader's own.
	 *
	 * @param {string} utc `Y-m-d H:i:s`, or ''.
	 * @returns {string}
	 */
	function when( utc ) {
		const date = utc ? new Date( utc.replace( ' ', 'T' ) + 'Z' ) : null;

		return date && ! Number.isNaN( date.getTime() ) ? dates.format( date ) : words.never;
	}

	/**
	 * Say something above the list: a notice, and for a stale session a
	 * link to sign in again.
	 *
	 * @param {string}  message The sentence; '' to clear.
	 * @param {string}  [type]  `success` or `error`.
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

		notice.append( el( 'div', { className: 'notice inline notice-' + type }, [ line ] ) );
	}

	/**
	 * A failure, unless it was a dismissed prompt.
	 *
	 * @param {Error & { code?: string }} failure What was thrown.
	 */
	function failed( failure ) {
		if ( failure.code !== 'cancelled' ) {
			say( failure.message || words.generic, 'error', failure.code );
		}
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
		node.dataset.colname = headings[ column ] || '';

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
			const input = el( 'input', { type: 'text', className: 'regular-text', value: passkey.name, maxLength: 100 } );
			input.setAttribute( 'aria-label', words.rename );

			const save = el( 'button', { type: 'button', className: 'button button-primary', textContent: words.save } );
			save.addEventListener( 'click', () => run( () => client.rename( passkey.id, input.value, config.user ), words.renamed ) );
			input.addEventListener( 'keydown', ( event ) => {
				if ( event.key === 'Enter' ) {
					event.preventDefault();
					save.click();
				} else if ( event.key === 'Escape' ) {
					draw();
				}
			} );

			const cancel = el( 'button', { type: 'button', className: 'button', textContent: words.cancel } );
			cancel.addEventListener( 'click', () => draw() );

			name    = [ input ];
			actions = [ save, ' ', cancel ];
			queueMicrotask( () => input.focus() );
		} else {
			const rename = el( 'button', { type: 'button', className: 'button', textContent: words.rename } );
			rename.setAttribute( 'aria-label', words.rename + ' "' + passkey.name + '"' );
			rename.addEventListener( 'click', () => draw( passkey.id ) );

			const remove = el( 'button', { type: 'button', className: 'button delete', textContent: words.remove } );
			remove.setAttribute( 'aria-label', words.remove + ' "' + passkey.name + '"' );
			remove.addEventListener( 'click', () => {
				if ( window.confirm( words.confirm ) ) {
					run( () => client.remove( passkey.id, config.user ), words.removed );
				}
			} );

			name    = [ el( 'strong', { textContent: passkey.name } ) ];
			actions = [ rename, ' ', remove ];
		}

		// On a narrow screen core shows the first column only, with a button
		// to open the rest (common.js), each labelled from its heading.
		const toggle = el( 'button', { type: 'button', className: 'toggle-row' }, [
			el( 'span', { className: 'screen-reader-text', textContent: words.details } ),
		] );

		return el( 'tr', {}, [
			el( 'td', { className: 'column-primary' }, [ ...name, toggle ] ),
			cell( 1, { textContent: kind } ),
			cell( 2, { textContent: when( passkey.created_at ) } ),
			cell( 3, { textContent: when( passkey.last_used_at ) } ),
			cell( 4, { className: 'sc-passkeys-profile__actions' }, actions ),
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
				: [ el( 'tr', { className: 'no-items' }, [ el( 'td', { colSpan: 5, textContent: words.none } ) ] ) ] )
		);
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
			say( success );
		} catch ( failure ) {
			failed( failure );
		}
	}

	if ( adder ) {
		if ( api.supported() ) {
			adder.hidden = false;

			addBtn.addEventListener( 'click', async () => {
				addBtn.disabled = true;
				say( words.adding );

				await run( () => client.add( nameBox.value ), words.added );

				nameBox.value   = '';
				addBtn.disabled = false;
			} );

			nameBox.addEventListener( 'keydown', ( event ) => {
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
}() );
