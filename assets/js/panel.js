/**
 * @package
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */
( function () {
	'use strict';

	let panelRevision = 0;
	let ninjaHeader;
	const PANEL_ID = 'clicksyncr-for-mailerlite';
	const cfg = window.syncrPanel_ml || { restUrl: '', nonce: '', i18n: {} };
	const t = ( key, fallback ) => ( cfg.i18n && cfg.i18n[ key ] ) || fallback;

	function testMessage( result ) {
		if ( result.skipped ) {
			return (
				result.message ||
				t( 'advTestSkipped', 'Skipped. Nothing was sent.' )
			);
		}
		if ( result.success ) {
			return t(
				'advTestOk',
				'Added. Check the provider for this address.'
			);
		}
		return (
			t( 'advTestFailed', 'Not added.' ) +
			( result.message ? ' ' + result.message : '' )
		);
	}

	function boot( root ) {
		const meta =
			root.querySelector( '[id="' + PANEL_ID + '-panel"]' ) || root;
		if ( ! root || ! meta || root.dataset.syncrBooted === '1' ) {
			return;
		}
		if (
			window.syncrBuilderPanel_ml &&
			! window.syncrBuilderPanel_ml.prepare( root )
		) {
			return;
		}
		root.dataset.syncrBooted = '1';

		const byId = ( suffix ) =>
			root.id === PANEL_ID
				? document.getElementById( PANEL_ID + '-' + suffix )
				: root.querySelector(
						'[id="' + PANEL_ID + '-' + suffix + '"]'
					);
		const el = ( tag, attrs, text ) => {
			const node = document.createElement( tag );
			Object.keys( attrs || {} ).forEach( ( k ) =>
				node.setAttribute( k, attrs[ k ] )
			);
			if ( text !== undefined ) {
				node.textContent = text;
			}
			return node;
		};
		const say = ( node, text, isError ) => {
			if ( ! node ) {
				return;
			}
			node.textContent = text || '';
			node.classList.toggle( 'syncr-feedback--error', !! isError );
		};

		const settle = ( control ) => {
			if ( control.tagName === 'SELECT' ) {
				Array.from( control.options ).forEach( ( o ) => {
					o.defaultSelected = o.selected;
				} );
			} else if (
				control.type === 'checkbox' ||
				control.type === 'radio'
			) {
				control.defaultChecked = control.checked;
			}
		};
		const formId = parseInt( meta.dataset.syncrForm || '0', 10 );
		const builder = meta.dataset.syncrBuilder || '';
		let kinds = {
			email: [ 'email' ],
			number: [ 'number', 'range' ],
			date: [ 'date' ],
			not_text: [ 'checkbox', 'acceptance' ],
		};
		try {
			kinds = Object.assign(
				kinds,
				JSON.parse( meta.dataset.syncrKinds || '{}' )
			);
		} catch {}

		async function api( path, body ) {
			const revision = body.refresh_panel
				? ++panelRevision
				: panelRevision;
			const resp = await fetch( cfg.restUrl + path, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': cfg.nonce,
				},
				body: JSON.stringify(
					Object.assign( { form_id: formId, builder }, body || {} )
				),
			} );
			const answer = await resp.json();
			if ( body.refresh_panel && revision !== panelRevision ) {
				return null;
			}
			if (
				answer &&
				answer.success &&
				answer.panel &&
				builder === 'ninjaforms'
			) {
				panelRevision++;
				if ( path !== '/advanced/form-reset' ) {
					try {
						window.syncrBuilderPanel_ml.rendered(
							root,
							answer.panel
						);
					} catch {}
				}
			}
			return answer;
		}

		const formFields = Array.from(
			( byId( 'field-options' ) || { options: [] } ).options
		).map( ( o ) => {
			let options = null;
			try {
				options = o.dataset.options
					? JSON.parse( o.dataset.options )
					: null;
			} catch {
				options = null;
			}
			return {
				id: o.value,
				label: o.textContent,
				kind: o.dataset.kind || '',
				options: Array.isArray( options ) ? options : null,
			};
		} );

		let tip = null;
		let tipTrigger = null;
		let consumeEscape = false;
		const closeTip = () => {
			if ( tipTrigger ) {
				tipTrigger.removeAttribute( 'aria-describedby' );
			}
			if ( tip ) {
				tip.remove();
			}
			tip = null;
			tipTrigger = null;
		};
		const openTip = ( trigger ) => {
			closeTip();
			tipTrigger = trigger;
			tip = el( 'span', {
				class: 'syncr-destination-tip',
				role: 'tooltip',
				id: PANEL_ID + '-destination-tip',
			} );
			if ( trigger.hasAttribute( 'data-syncr-key-tip' ) ) {
				tip.append(
					document.createTextNode(
						trigger.getAttribute( 'data-syncr-key-tip' )
					)
				);
			} else {
				tip.append(
					document.createTextNode( t( 'destination_tip', '' ) + ' ' )
				);
				tip.appendChild(
					el(
						'a',
						{
							href: t( 'pro_url', 'https://clicksyncr.com' ),
							target: '_blank',
							rel: 'noopener noreferrer',
						},
						t( 'see_pro', 'See Pro' )
					)
				);
			}
			trigger.setAttribute( 'aria-describedby', tip.id );
			root.appendChild( tip );
			const anchor = trigger.getBoundingClientRect();
			const box = tip.getBoundingClientRect();
			const boundary = root.getBoundingClientRect();
			tip.style.left =
				Math.max(
					8,
					Math.min(
						anchor.left - boundary.left,
						boundary.width - box.width - 8
					)
				) + 'px';
			const top =
				anchor.bottom + box.height + 8 > window.innerHeight
					? anchor.top - box.height - 8
					: anchor.bottom + 8;
			tip.style.top = Math.max( 8, top - boundary.top ) + 'px';
		};
		[ 'mouseover', 'focusin', 'click' ].forEach( ( name ) =>
			root.addEventListener( name, ( event ) => {
				const trigger = event.target.closest(
					'[data-syncr-destination-tip],[data-syncr-key-tip]'
				);
				if ( trigger ) {
					if ( name === 'click' ) {
						event.preventDefault();
					}
					if ( trigger !== tipTrigger ) {
						openTip( trigger );
					}
				} else if (
					name !== 'mouseover' &&
					tip &&
					! tip.contains( event.target )
				) {
					closeTip();
				}
			} )
		);
		document.addEventListener( 'click', ( event ) => {
			if (
				tip &&
				! tip.contains( event.target ) &&
				! tipTrigger.contains( event.target )
			) {
				closeTip();
			}
		} );
		const leaveTip = ( event ) => {
			const next = event.relatedTarget;
			if ( ! tip || ! tipTrigger ) {
				return;
			}
			if (
				next &&
				( tip.contains( next ) || tipTrigger.contains( next ) )
			) {
				return;
			}
			closeTip();
		};
		root.addEventListener( 'mouseout', ( event ) => {
			if (
				tipTrigger &&
				( tipTrigger.contains( event.target ) ||
					( tip && tip.contains( event.target ) ) )
			) {
				leaveTip( event );
			}
		} );
		root.addEventListener( 'focusout', ( event ) => {
			if (
				tipTrigger &&
				( tipTrigger.contains( event.target ) ||
					( tip && tip.contains( event.target ) ) )
			) {
				leaveTip( event );
			}
		} );
		window.addEventListener( 'scroll', closeTip, true );
		window.addEventListener( 'resize', closeTip );
		document.addEventListener(
			'keydown',
			( event ) => {
				if (
					event.key !== 'Escape' ||
					( ! consumeEscape &&
						( ! tip || ! tip.getClientRects().length ) )
				) {
					return;
				}
				event.preventDefault();
				event.stopPropagation();
				consumeEscape = true;
				closeTip();
			},
			true
		);
		document.addEventListener(
			'keyup',
			( event ) => {
				if ( event.key !== 'Escape' || ! consumeEscape ) {
					return;
				}
				event.preventDefault();
				event.stopPropagation();
				consumeEscape = false;
			},
			true
		);
		root.addEventListener( 'keydown', ( event ) => {
			const trigger = event.target.closest(
				'[data-syncr-destination-tip],[data-syncr-key-tip]'
			);
			if ( trigger && ( event.key === 'Enter' || event.key === ' ' ) ) {
				event.preventDefault();
				openTip( trigger );
			}
		} );
		const keyInput = byId( 'connection' );
		const baseInput = byId( 'connection-base' );
		const baseRow = byId( 'connection-base-row' );
		const updateBase = () => {
			if ( baseRow && keyInput ) {
				baseRow.hidden = ! keyInput.value
					.toLowerCase()
					.startsWith( baseRow.dataset.keyPrefix || '' );
			}
		};
		if ( keyInput ) {
			keyInput.addEventListener( 'input', updateBase );
		}
		updateBase();
		const connectBtn = byId( 'connection-connect' );
		const connectFeedback = byId( 'connection-feedback' );
		const KEY_MASK = '••••••••••••••••';
		const isMask = ( v ) => v.indexOf( '•' ) !== -1;
		const masked = ( key ) =>
			key.slice( 0, 8 ) + KEY_MASK + key.slice( -4 );
		if ( connectBtn && keyInput ) {
			const state = ( connected ) => {
				connectBtn.classList.toggle( 'syncr-btn-connected', connected );
				connectBtn.textContent = connected
					? t( 'synced', 'Synced' )
					: t( 'connect', 'Connect' );
			};

			const revealBtn = byId( 'connection-reveal' );
			let shown = false;
			const shownState = ( on ) => {
				shown = on;
				if ( ! revealBtn ) {
					return;
				}
				revealBtn.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
				revealBtn.setAttribute(
					'aria-label',
					on
						? t( 'hide_key', 'Hide the key' )
						: t( 'show_key', 'Show the key' )
				);
				const icon = revealBtn.querySelector( '.dashicons' );
				if ( icon ) {
					icon.classList.toggle( 'dashicons-visibility', ! on );
					icon.classList.toggle( 'dashicons-hidden', on );
				}
			};
			if ( revealBtn ) {
				revealBtn.addEventListener( 'click', async () => {
					if ( revealBtn.hasAttribute( 'data-syncr-key-tip' ) ) {
						return;
					}
					if ( shown ) {
						keyInput.value = masked( keyInput.value );
						shownState( false );
						return;
					}
					if ( ! isMask( keyInput.value || '' ) ) {
						return;
					}
					revealBtn.disabled = true;
					try {
						const resp = await api( '/reveal-key', {} );
						if (
							! resp.success ||
							! resp.data ||
							! resp.data.key
						) {
							throw new Error(
								resp.message || t( 'failed', 'Could not load.' )
							);
						}
						keyInput.value = resp.data.key;
						shownState( true );
					} catch ( err ) {
						say( connectFeedback, err.message, true );
					}
					revealBtn.disabled = false;
				} );
			}
			const connect = async () => {
				const key = ( keyInput.value || '' ).trim();
				if ( ! key ) {
					say(
						connectFeedback,
						t( 'enter_key', 'Enter an API key.' ),
						true
					);
					keyInput.focus();
					return;
				}
				if ( isMask( key ) ) {
					return;
				}
				connectBtn.disabled = true;
				say( connectFeedback, t( 'connecting', 'Connecting…' ) );
				try {
					const credential = { api_key: key };
					if ( baseInput && baseRow && ! baseRow.hidden ) {
						credential.api_base_url = baseInput.value.trim();
					}
					const resp = await api( '/save-api-key', credential );
					if ( ! resp.success ) {
						throw new Error(
							resp.message ||
								t( 'failed', 'That key was not accepted.' )
						);
					}
					keyInput.value = masked( key );
					keyInput.dataset.hasKey = '1';
					if ( revealBtn ) {
						revealBtn.hidden = false;
					}
					shownState( false );
					state( true );
					headerSaved( !! ( resp.group_id || '' ) );
					say(
						connectFeedback,
						t( 'connected', 'Connected. Choose where people go.' )
					);
					await loadDestinations( resp.group_id || '' );
				} catch ( err ) {
					state( false );
					say( connectFeedback, err.message, true );
				}
				connectBtn.disabled = false;
			};
			connectBtn.addEventListener( 'click', connect );
			[ keyInput, baseInput ].filter( Boolean ).forEach( ( field ) =>
				field.addEventListener( 'keydown', ( event ) => {
					if (
						event.key !== 'Enter' ||
						isMask( keyInput.value || '' )
					) {
						return;
					}
					event.preventDefault();
					if ( ! connectBtn.disabled ) {
						connect();
					}
				} )
			);
			const foundBtn = root.querySelector( '[data-syncr-found-key]' );
			if ( foundBtn ) {
				foundBtn.addEventListener( 'click', async () => {
					foundBtn.disabled = true;
					const r = await api( '/advanced/found-key', {} );
					if ( ! r || ! r.success || ! r.key ) {
						foundBtn.disabled = false;
						say(
							connectFeedback,
							( r && r.message ) ||
								t( 'failed', 'That key was not accepted.' ),
							true
						);
						return;
					}
					keyInput.value = r.key;
					keyInput.dispatchEvent(
						new Event( 'input', { bubbles: true } )
					);
					const line = foundBtn.closest( '.syncr-found-key' );
					if ( line ) {
						line.remove();
					}
					await connect();
				} );
			}
			keyInput.addEventListener( 'input', () => {
				if ( ! isMask( keyInput.value || '' ) ) {
					state( false );
					shownState( false );
				}
			} );
			keyInput.addEventListener( 'paste', () =>
				setTimeout( () => {
					updateBase();
					if (
						( keyInput.value || '' ).trim().length >= 30 &&
						( ! baseRow ||
							baseRow.hidden ||
							baseInput.value.trim() )
					) {
						connect();
					}
				}, 50 )
			);
		}

		const tiles = byId( 'destination' );
		const refreshBtn = byId( 'destination-refresh' );
		const destFeedback = byId( 'destination-feedback' ) || connectFeedback;
		const tilesLocked = !! tiles && tiles.dataset.syncrLocked === '1';
		const destinationValue = () => {
			if ( ! tiles ) {
				return '';
			}
			const selected = tiles.querySelector(
				'[data-syncr-primary],input[type=radio]:checked'
			);
			return selected ? selected.value : tiles.dataset.syncrValue || '';
		};
		function syncPrimary() {
			if ( ! tiles ) {
				return;
			}
			const primary = destinationValue();
			const names = [];
			let paused = false;
			tiles.dataset.syncrValue = primary;
			Array.from( tiles.querySelectorAll( '.syncr-tile' ) ).forEach(
				( tile ) => {
					const isPrimary = tile.dataset.syncrDestination === primary;
					const box = tile.querySelector( 'input[type=checkbox]' );
					tile.classList.toggle( 'syncr-tile--primary', isPrimary );
					const extra = tile.querySelector(
						'.syncr-destination-extra'
					);
					if ( extra ) {
						extra.hidden = isPrimary;
					}
					if ( box && isPrimary && ! tilesLocked ) {
						box.checked = false;
					}
					const caption = tile.querySelector( '.syncr-main-caption' );
					if ( caption ) {
						caption.textContent = isPrimary
							? t(
									'main_caption',
									'Main list: every contact goes here'
								)
							: t( 'send_here', 'Send each contact here' );
					}
					const saved =
						tilesLocked && box && box.checked && ! isPrimary;
					const note = tile.querySelector(
						'.syncr-destination-paused'
					);
					if ( note ) {
						note.hidden = ! saved;
					}
					paused = paused || saved;
					if (
						isPrimary ||
						( ! tilesLocked && box && box.checked )
					) {
						names.push( tile.dataset.syncrLabel );
					}
				}
			);
			let status = byId( 'destination-status' );
			if ( ! status ) {
				status = el( 'p', {
					id: PANEL_ID + '-destination-status',
					role: 'status',
					class: 'syncr-destination-status',
				} );
				tiles.after( status );
			}
			status.textContent = names.length
				? t( 'dest_status', 'Each contact goes to:' ) +
					' ' +
					names.join( ', ' ) +
					( paused
						? ' ' +
							t(
								'saved_paused',
								'Saved extra lists and rules are paused until you renew.'
							)
						: '' )
				: '';
		}
		function renderTiles( list, keep ) {
			const ticked = new Set(
				Array.from(
					tiles.querySelectorAll( 'input[type=checkbox]:checked' )
				).map( ( b ) => b.value )
			);
			tiles.textContent = '';
			tiles.classList.toggle( 'syncr-tiles--single', list.length === 1 );
			if ( ! list.some( ( g ) => String( g.id ) === keep ) ) {
				keep = list.length ? String( list[ 0 ].id ) : '';
			}
			if ( ! tilesLocked ) {
				tiles.appendChild(
					el( 'input', {
						type: 'hidden',
						name: tiles.dataset.syncrExtras.replace( /\[\]$/, '' ),
						value: '',
					} )
				);
			}
			list.forEach( ( g, index ) => {
				const id = String( g.id );
				const tile = el( 'div', {
					class: 'syncr-tile',
					'data-syncr-destination': id,
					'data-syncr-label': g.label,
				} );
				const label = el( 'label' );
				const choice = el( 'input', {
					type: 'radio',
					name: tiles.dataset.syncrName,
					value: id,
				} );
				choice.checked = id === keep;
				label.append(
					choice,
					document.createTextNode( ' ' + g.label )
				);
				tile.appendChild( label );
				tile.appendChild(
					el( 'span', { class: 'syncr-main-caption' } )
				);
				const attrs = { class: 'syncr-destination-extra' };
				if ( tilesLocked ) {
					Object.assign( attrs, {
						role: 'button',
						tabindex: '0',
						'data-syncr-destination-tip': '',
					} );
				}
				const extra = el( 'label', attrs );
				extra.hidden = id === keep;
				const boxAttrs = { type: 'checkbox', value: id };
				if ( tilesLocked ) {
					Object.assign( boxAttrs, {
						tabindex: '-1',
						'aria-disabled': 'true',
						disabled: 'disabled',
					} );
				} else {
					boxAttrs.name =
						builder === 'wpforms'
							? tiles.dataset.syncrExtras.replace(
									/\[\]$/,
									'[' + index + ']'
								)
							: tiles.dataset.syncrExtras;
				}
				const box = el( 'input', boxAttrs );
				box.checked = ticked.has( id ) && id !== keep;
				extra.append(
					box,
					document.createTextNode(
						' ' + t( 'also_here', 'Also add here' )
					)
				);
				if ( tilesLocked ) {
					extra.appendChild(
						el( 'span', { class: 'syncr-pro-chip' }, 'PRO' )
					);
				}
				tile.appendChild( extra );
				const note = el(
					'span',
					{ class: 'syncr-destination-paused' },
					t(
						'saved_extra',
						'Saved. Renew your license to send here too.'
					)
				);
				note.hidden = ! tilesLocked || ! box.checked;
				tile.appendChild( note );
				tiles.appendChild( tile );
				settle( choice );
				settle( box );
			} );
			tiles.dataset.syncrValue = keep;
			syncPrimary();
		}
		if ( tiles ) {
			tiles.addEventListener( 'change', ( event ) => {
				if ( event.target.type === 'radio' ) {
					syncPrimary();
					loadFields();
				} else if (
					! tilesLocked &&
					event.target.type === 'checkbox'
				) {
					syncPrimary();
				}
			} );
			syncPrimary();
		}
		if ( refreshBtn ) {
			refreshBtn.addEventListener( 'click', async () => {
				refreshBtn.disabled = true;
				try {
					await api( '/advanced/refresh', {} );
				} catch {
					say( destFeedback, t( 'failed', 'Could not load.' ), true );
				}
				await loadDestinations( destinationValue() );
			} );
		}

		async function loadDestinations( keep ) {
			if ( ! tiles ) {
				return;
			}
			if ( refreshBtn ) {
				refreshBtn.disabled = true;
			}
			try {
				const resp = await api( '/groups', {} );
				if ( ! resp.success || ! Array.isArray( resp.data ) ) {
					throw new Error(
						resp.message || t( 'failed', 'Could not load.' )
					);
				}
				renderTiles(
					resp.data.map( ( g ) => ( { id: g.id, label: g.label } ) ),
					keep || destinationValue()
				);
				const empty = byId( 'destination-empty' );
				if ( empty ) {
					empty.hidden = resp.data.length > 0;
				}
				say(
					destFeedback,
					resp.data.length ? '' : t( 'destinations_0', '' )
				);
				if ( destinationValue() ) {
					await loadFields();
				}
				root.dispatchEvent(
					new Event( 'syncr:settled', { bubbles: true } )
				);
			} catch ( err ) {
				say( destFeedback, err.message, true );
			}
			if ( refreshBtn ) {
				refreshBtn.disabled = false;
			}
		}

		const mapping = byId( 'mapping' );
		const savedMap = mapping
			? JSON.parse( mapping.dataset.syncrMap || '[]' )
			: [];
		const mapName = mapping ? mapping.dataset.syncrName || '' : '';
		const KIND_COMPAT = {
			number: kinds.number,
			integer: kinds.number,
			int: kinds.number,
			float: kinds.number,
			decimal: kinds.number,
			numeric: kinds.number,
			date: kinds.date,
			datetime: kinds.date,
		};

		function compatible( providerType, providerId ) {
			if ( providerId === 'email' ) {
				return formFields.filter(
					( f ) => kinds.email.indexOf( f.kind ) !== -1
				);
			}
			const allowed = KIND_COMPAT[ ( providerType || '' ).toLowerCase() ];
			if ( ! allowed ) {
				return formFields.filter(
					( f ) => kinds.not_text.indexOf( f.kind ) === -1
				);
			}
			return formFields.filter(
				( f ) => f.kind === '' || allowed.indexOf( f.kind ) !== -1
			);
		}

		function currentMap() {
			if ( ! mapping ) {
				return savedMap;
			}
			const rows = Array.from(
				mapping.querySelectorAll( '.syncr-map-row' )
			);
			if ( ! rows.length ) {
				return savedMap;
			}
			return rows
				.map( ( row ) => ( {
					provider: row.querySelector( 'input[type=hidden]' ).value,
					form: row.querySelector( 'select' ).value,
				} ) )
				.filter( ( m ) => m.form || m.provider === 'email' );
		}

		async function loadFields() {
			const liveKey = byId( 'connection' ) || keyInput;
			if (
				! mapping ||
				! destinationValue() ||
				( liveKey && liveKey.dataset.hasKey !== '1' )
			) {
				return;
			}
			const before = currentMap();
			try {
				const resp = await api( '/fields', {
					group_id: destinationValue(),
				} );
				if ( ! resp.success || ! Array.isArray( resp.data ) ) {
					throw new Error(
						resp.message || t( 'failed', 'Could not load.' )
					);
				}
				renderMapping( resp.data, before );
				root.dispatchEvent(
					new Event( 'syncr:settled', { bubbles: true } )
				);
			} catch ( err ) {
				say( destFeedback, err.message, true );
			}
		}

		function renderMapping( providerFields, saved ) {
			const section = mapping.closest( '.syncr-section' ) || root;
			const contributed = Array.from(
				section.querySelectorAll( '.syncr-tile--contributed' )
			);
			mapping.textContent = '';
			const grid = el( 'div', {
				class: 'syncr-tiles syncr-tiles--mapping',
			} );
			mapping.appendChild( grid );

			providerFields.forEach( ( field, index ) => {
				const required = field.id === 'email';
				const tile = el( 'div', { class: 'syncr-tile syncr-map-row' } );
				const select = el( 'select', {
					name: mapName + '[' + index + '][form]',
					id: PANEL_ID + '-map-' + field.id,
				} );
				const label = el(
					'label',
					{ for: select.id },
					field.label || field.id
				);
				label.appendChild(
					el(
						'span',
						{ class: 'syncr-tile__meta' },
						field.id + ' · ' + ( field.type || 'text' )
					)
				);
				if ( required ) {
					label.appendChild(
						el(
							'span',
							{ class: 'syncr-tile__required' },
							t( 'required', 'Required' )
						)
					);
				}

				select.appendChild(
					el(
						'option',
						{ value: '' },
						required
							? t( 'select_field', 'Select a form field' )
							: t( 'choose', 'Choose…' )
					)
				);
				const options = compatible( field.type, field.id );
				const own = options.filter( ( f ) => f.kind !== 'context' );
				const context = options.filter( ( f ) => f.kind === 'context' );
				own.forEach( ( f ) =>
					select.appendChild(
						el( 'option', { value: f.id }, f.label )
					)
				);
				if ( context.length ) {
					const og = el( 'optgroup', {
						label: t( 'context_group', 'Signup context' ),
					} );
					context.forEach( ( f ) =>
						og.appendChild(
							el( 'option', { value: f.id }, f.label )
						)
					);
					select.appendChild( og );
				}
				if ( ! own.length ) {
					const kind = ( field.type || '' ).toLowerCase();
					let hint = '';
					if ( required ) {
						hint = t(
							'need_email',
							'Add an email field to the form'
						);
					} else if ( kind === 'date' ) {
						hint = t( 'need_date', 'Add a date field to the form' );
					} else if ( KIND_COMPAT[ kind ] ) {
						hint = t(
							'need_number',
							'Add a number field to the form'
						);
					}
					if ( hint ) {
						const none = el(
							'option',
							{ value: '', disabled: 'disabled' },
							hint
						);
						select.appendChild( none );
					}
					if (
						! context.length &&
						! (
							saved.find( ( m ) => m.provider === field.id ) || {}
						).form
					) {
						if ( hint ) {
							select.firstChild.textContent = hint;
						}
						if ( hint ) {
							select.removeChild( select.lastChild );
						}
						select.disabled = true;
					}
				}
				const savedRow = saved.find( ( m ) => m.provider === field.id );
				if ( savedRow && savedRow.form ) {
					if (
						Array.from( select.options ).some(
							( o ) => o.value === savedRow.form
						)
					) {
						select.value = savedRow.form;
					} else {
						const gone = el(
							'option',
							{ value: '', 'data-syncr-missing': savedRow.form },
							t( 'missing', '%s is not on this form' ).replace(
								'%s',
								'[' + savedRow.form + ']'
							)
						);
						select.insertBefore( gone, select.firstChild );
						select.value = '';
						tile.classList.add( 'syncr-tile--missing' );
					}
				} else if ( ! saved.length && required && own.length ) {
					select.value = own[ 0 ].id;
				}
				settle( select );

				tile.appendChild( label );
				tile.appendChild( select );
				tile.appendChild(
					el( 'input', {
						type: 'hidden',
						name: mapName + '[' + index + '][provider]',
						value: field.id,
					} )
				);
				grid.appendChild( tile );
			} );
			contributed.forEach( ( tile ) => grid.appendChild( tile ) );
			section
				.querySelectorAll( '.syncr-tiles--extra' )
				.forEach( ( wrap ) => {
					if ( ! wrap.children.length ) {
						wrap.remove();
					}
				} );
			readback();
		}

		const rulesBox = byId( 'destination_rules' );
		if ( rulesBox ) {
			const rulesName = rulesBox.dataset.syncrName || '';
			let groupsMap = {};
			try {
				groupsMap = JSON.parse( rulesBox.dataset.syncrGroups || '{}' );
			} catch {
				groupsMap = {};
			}
			let savedRules = [];
			try {
				savedRules = JSON.parse( rulesBox.dataset.syncrRules || '[]' );
			} catch {
				savedRules = [];
			}
			const ruleTargets = ( () => {
				try {
					return JSON.parse( rulesBox.dataset.syncrTargets || '[]' );
				} catch {
					return [];
				}
			} )();
			const choiceFields = () =>
				formFields.filter( ( f ) => f.options && f.options.length );
			const table = el( 'div', { class: 'syncr-rules__table' } );
			const empty = el(
				'p',
				{ class: 'syncr-rules__empty description' },
				t(
					'rule_none',
					'No rules yet. Everyone joins the groups above.'
				)
			);
			const actions = el( 'div', {
				class: 'syncr-actions syncr-actions--end',
			} );
			const add = el(
				'button',
				{ type: 'button', class: 'button syncr-rules__add' },
				t( 'rule_add', 'Add rule' )
			);
			actions.appendChild( add );
			const ruleNote = el( 'p', {
				class: 'syncr-rules__note description',
				role: 'status',
			} );
			ruleNote.hidden = true;
			const noRules = el( 'input', { type: 'hidden', value: '' } );
			const RULE_LIMIT = 50;
			const liveGroups = () => {
				const out = {};
				if ( tiles ) {
					tiles
						.querySelectorAll( '[data-syncr-destination]' )
						.forEach( ( tile ) => {
							const id = tile.getAttribute(
								'data-syncr-destination'
							);
							const label =
								tile.getAttribute( 'data-syncr-label' ) ||
								(
									( tile.querySelector( 'label' ) || {} )
										.textContent || ''
								).trim();
							if ( id ) {
								out[ id ] = label || id;
							}
						} );
				}
				return Object.keys( out ).length ? out : groupsMap;
			};
			rulesBox.appendChild( table );
			rulesBox.appendChild( empty );
			rulesBox.appendChild( ruleNote );
			rulesBox.appendChild( actions );
			rulesBox.appendChild( noRules );
			const head = () => {
				const h = el( 'div', {
					class: 'syncr-rules__head',
					'aria-hidden': 'true',
				} );
				[
					'#',
					t( 'rule_when', 'When this field' ),
					t( 'rule_is', 'is this value' ),
					t( 'rule_add_to', 'add subscriber to' ),
					'',
				].forEach( ( text ) =>
					h.appendChild( el( 'span', {}, text ) )
				);
				return h;
			};
			const rows = () =>
				Array.from( table.querySelectorAll( '.syncr-rules__row' ) );
			const renumber = () => {
				rows().forEach( ( row, i ) => {
					row.querySelector( '.syncr-rules__num' ).textContent =
						String( i + 1 ).padStart( 2, '0' );
					row.querySelectorAll( '[data-part]' ).forEach( ( c ) => {
						c.name =
							rulesName + '[' + i + '][' + c.dataset.part + ']';
					} );
				} );
				const any = rows().length > 0;
				empty.hidden = any;
				noRules.name = rulesName;
				noRules.disabled = any;
				const full = rows().length >= RULE_LIMIT;
				add.disabled = full;
				let partial = 0;
				rows().forEach( ( row ) => {
					const open = Array.from(
						row.querySelectorAll( '[data-part]' )
					).some( ( c ) => ! c.value );
					row.classList.toggle(
						'syncr-rules__row--incomplete',
						open
					);
					if ( open ) {
						partial += 1;
					}
				} );
				let ruleText = '';
				if ( partial ) {
					ruleText = t(
						'rule_incomplete',
						'A rule needs a field, a value and a group. Incomplete rules are not saved.'
					);
				}
				if ( full ) {
					ruleText = t(
						'rule_limit',
						'You have reached the limit of 50 rules.'
					);
				}
				ruleNote.textContent = ruleText;
				ruleNote.hidden = ! ruleNote.textContent;
				const existing = table.querySelector( '.syncr-rules__head' );
				if ( any && ! existing ) {
					table.insertBefore( head(), table.firstChild );
				}
				if ( ! any && existing ) {
					existing.remove();
				}
			};
			const valueOptions = ( select, fieldId, chosen, initial ) => {
				select.textContent = '';
				select.appendChild(
					el(
						'option',
						{ value: '' },
						t( 'rule_choose_value', 'Choose a value' )
					)
				);
				const field = choiceFields().find( ( f ) => f.id === fieldId );
				( field ? field.options : [] ).forEach( ( opt ) =>
					select.appendChild(
						el(
							'option',
							{ value: opt.value },
							opt.label || opt.value
						)
					)
				);
				if (
					chosen &&
					! Array.from( select.options ).some(
						( o ) => o.value === chosen
					)
				) {
					select.appendChild(
						el( 'option', { value: chosen }, chosen )
					);
				}
				select.value = chosen || '';
				if ( initial ) {
					settle( select );
				}
			};
			const cell = ( label, control ) => {
				const c = el( 'div', {
					class: 'syncr-rules__cell',
					'data-syncr-column': label,
				} );
				c.appendChild( control );
				return c;
			};
			const row = ( rule, initial ) => {
				const line = el( 'div', { class: 'syncr-rules__row' } );
				const fieldSel = el( 'select', {
					'data-part': 'field',
					'aria-label': t( 'rule_when', 'When this field' ),
				} );
				fieldSel.appendChild(
					el(
						'option',
						{ value: '' },
						t( 'rule_choose_field', 'Choose a field' )
					)
				);
				choiceFields().forEach( ( f ) =>
					fieldSel.appendChild(
						el( 'option', { value: f.id }, '[' + f.id + ']' )
					)
				);
				if (
					rule.field &&
					! Array.from( fieldSel.options ).some(
						( o ) => o.value === rule.field
					)
				) {
					fieldSel.appendChild(
						el(
							'option',
							{ value: rule.field },
							'[' +
								rule.field +
								'] ' +
								t( 'rule_missing', '(not on this form)' )
						)
					);
				}
				fieldSel.value = rule.field || '';
				const valueSel = el( 'select', {
					'data-part': 'value',
					'aria-label': t( 'rule_is', 'is this value' ),
				} );
				valueOptions(
					valueSel,
					rule.field || '',
					rule.value || '',
					initial
				);
				const groupSel = el( 'select', {
					'data-part': 'group',
					'aria-label': t( 'rule_add_to', 'add subscriber to' ),
				} );
				const fillGroups = ( chosen ) => {
					const live = liveGroups();
					groupSel.textContent = '';
					groupSel.appendChild(
						el(
							'option',
							{ value: '' },
							t( 'rule_choose_group', 'Choose a group' )
						)
					);
					Object.keys( live ).forEach( ( id ) =>
						groupSel.appendChild(
							el( 'option', { value: id }, live[ id ] )
						)
					);
					const byGroup = {};
					ruleTargets.forEach( ( tg ) => {
						( byGroup[
							tg.group || t( 'rule_targets', 'Other' )
						] ||= [] ).push( tg );
					} );
					Object.keys( byGroup ).forEach( ( label ) => {
						const og = el( 'optgroup', { label } );
						byGroup[ label ].forEach( ( tg ) =>
							og.appendChild(
								el(
									'option',
									{ value: tg.value },
									tg.label || tg.value
								)
							)
						);
						groupSel.appendChild( og );
					} );
					if (
						chosen &&
						! Array.from( groupSel.options ).some(
							( o ) => o.value === chosen
						)
					) {
						groupSel.appendChild(
							el( 'option', { value: chosen }, chosen )
						);
					}
					groupSel.value = chosen || '';
					groupSel.dataset.syncrGroupCount = String(
						Object.keys( live ).length
					);
				};
				fillGroups( rule.group || '' );
				const refill = () => {
					if (
						groupSel.dataset.syncrGroupCount !==
						String( Object.keys( liveGroups() ).length )
					) {
						fillGroups( groupSel.value );
					}
				};
				groupSel.addEventListener( 'mousedown', refill );
				groupSel.addEventListener( 'focus', refill );
				const remove = el( 'button', {
					type: 'button',
					class: 'button-link syncr-rules__remove',
					title: t( 'rule_remove', 'Remove rule' ),
				} );
				remove.appendChild(
					el( 'span', {
						class: 'dashicons dashicons-trash',
						'aria-hidden': 'true',
					} )
				);
				remove.appendChild(
					el(
						'span',
						{ class: 'screen-reader-text' },
						t( 'rule_remove', 'Remove rule' )
					)
				);
				fieldSel.addEventListener( 'change', () =>
					valueOptions( valueSel, fieldSel.value, '', false )
				);
				remove.addEventListener( 'click', () => {
					line.remove();
					renumber();
				} );
				line.appendChild(
					el( 'strong', { class: 'syncr-rules__num' }, '' )
				);
				line.appendChild(
					cell( t( 'rule_when', 'When this field' ), fieldSel )
				);
				line.appendChild(
					cell( t( 'rule_is', 'is this value' ), valueSel )
				);
				line.appendChild(
					cell( t( 'rule_add_to', 'add subscriber to' ), groupSel )
				);
				line.appendChild( remove );
				if ( initial ) {
					settle( fieldSel );
					settle( groupSel );
				}
				table.appendChild( line );
				renumber();
			};
			savedRules.forEach( ( r ) => row( r, true ) );
			if ( ! choiceFields().length ) {
				add.hidden = true;
				empty.textContent = t(
					'rule_no_fields',
					'This form has no choice fields (a drop-down, checkboxes or radio buttons), so nothing here can decide where they go.'
				);
			}
			add.addEventListener( 'click', () => {
				if ( rows().length < RULE_LIMIT ) {
					row( { field: '', value: '', group: '' }, false );
				}
			} );
			table.addEventListener( 'change', renumber );
			renumber();
		}

		const dependents = Array.from(
			root.querySelectorAll( '[data-syncr-show]' )
		);
		function controlValue( name ) {
			const nodes = Array.from(
				root.querySelectorAll( '[name="' + name + '"]' )
			);
			if ( ! nodes.length ) {
				return null;
			}
			const node = nodes[ 0 ];
			if ( node.type === 'checkbox' ) {
				return node.checked ? node.value || '1' : '';
			}
			if ( node.type === 'radio' ) {
				const on = nodes.find( ( n ) => n.checked );
				return on ? on.value : '';
			}
			return node.value || '';
		}
		function applyDependents() {
			dependents.forEach( ( row ) => {
				let conditions = [];
				try {
					conditions = JSON.parse( row.dataset.syncrShow || '[]' );
				} catch {
					return;
				}
				let show = true;
				conditions.forEach( ( c ) => {
					const v = controlValue( c.name );
					if ( v === null ) {
						return;
					}
					if ( 'is' in c && v !== c.is ) {
						show = false;
					}
					if ( 'not' in c && v === c.not ) {
						show = false;
					}
				} );
				row.hidden = ! show;
			} );
		}
		if ( dependents.length ) {
			applyDependents();
			root.addEventListener( 'change', applyDependents );
		}

		const readbackEl = root.querySelector( '.syncr-readback' );
		function readback() {
			if ( ! readbackEl || ! mapping ) {
				return;
			}
			const selects = Array.from(
				mapping.querySelectorAll( '.syncr-map-row select' )
			);
			if ( ! selects.length ) {
				return;
			}
			const mapped = selects.filter( ( s ) => s.value ).length;
			const missing = selects.filter(
				( s ) =>
					! s.value &&
					s.selectedOptions[ 0 ] &&
					s.selectedOptions[ 0 ].dataset.syncrMissing
			).length;
			let text = t( 'mapped', '%1$d of %2$d fields mapped.' )
				.replace( '%1$d', String( mapped ) )
				.replace( '%2$d', String( selects.length ) );
			if ( missing ) {
				text +=
					' ' +
					t(
						'missing_count',
						'%d mapped to fields that are no longer on this form; save to clear them.'
					).replace( '%d', String( missing ) );
			}
			const required = selects.filter(
				( s ) =>
					! s.value &&
					s
						.closest( '.syncr-map-row' )
						.querySelector( '.syncr-tile__required' )
			).length;
			if ( required ) {
				text +=
					' ' +
					t(
						'required_unmapped',
						'Nothing is sent from this form until the required field is matched to a form field.'
					);
			}
			readbackEl.textContent = text;
			readbackEl.classList.toggle(
				'syncr-readback--warn',
				missing > 0 || required > 0
			);
		}
		root.addEventListener( 'change', ( event ) => {
			const tile =
				event.target.closest &&
				event.target.closest( '.syncr-tile--missing' );
			if ( tile && event.target.value ) {
				tile.classList.remove( 'syncr-tile--missing' );
			}
			readback();
		} );
		readback();

		const adv = ( part ) => byId( 'adv-' + part );
		const advSay = ( node, text, ok ) => {
			if ( ! node ) {
				return;
			}
			node.textContent = text;
			node.className = 'syncr-adv__ok';
			if ( ok === false ) {
				node.className = 'syncr-adv__bad';
			}
			if ( ok === null ) {
				node.className = 'syncr-adv__note';
			}
		};
		const saveToggle = ( box, send, done ) => {
			box.syncrWant = box.checked;
			if ( box.syncrBusy ) {
				return;
			}
			box.syncrBusy = true;
			box.setAttribute( 'aria-busy', 'true' );
			( async () => {
				let sent;
				let r;
				do {
					sent = box.syncrWant;
					try {
						r = await send( sent );
					} catch {
						r = null;
					}
				} while ( sent !== box.syncrWant );
				box.syncrBusy = false;
				box.removeAttribute( 'aria-busy' );
				done( r, sent );
			} )();
		};
		const debugToggle = adv( 'debug' );
		const debugState = adv( 'debug-state' );
		if ( debugToggle ) {
			debugToggle.addEventListener( 'change', () =>
				saveToggle(
					debugToggle,
					( on ) => api( '/advanced/settings', { debug_log: on } ),
					( r, sent ) => {
						if ( ! r || ! r.success ) {
							debugToggle.checked = ! sent;
							return;
						}
						debugToggle.checked = !! r.logging;
						if ( debugState ) {
							debugState.textContent = r.logging
								? cfg.i18n.advLogOn ||
									'On for 14 days, then off by itself.'
								: cfg.i18n.advLogOff || 'Off.';
						}
						if ( r.logging ) {
							loadLog();
						}
					}
				)
			);
		}
		const logBox = adv( 'log' );
		const logMeta = adv( 'log-meta' );
		const logAuto = adv( 'log-auto' );
		let logSource = 'own';
		let logTimer = null;
		async function loadLog() {
			if ( ! logBox ) {
				return;
			}
			const r = await api( '/advanced/log', { source: logSource } );
			if ( ! r || ! r.success ) {
				logBox.textContent =
					cfg.i18n.advLogFailed || 'Could not read the log.';
				return;
			}
			if ( ! r.exists ) {
				logBox.textContent =
					logSource === 'site'
						? cfg.i18n.advNoSiteLog ||
							'This site keeps no PHP error log. Set WP_DEBUG_LOG in wp-config.php while you test, then look here again.'
						: cfg.i18n.advNoLog ||
							'No log yet. Switch the debug log on and sync a form.';
			} else if ( ! r.lines.length ) {
				logBox.textContent = r.filtered
					? t( 'no_matching_log', 'No matching ClickSyncr entries.' )
					: cfg.i18n.advLogEmpty || 'The log is empty.';
			} else {
				logBox.textContent = r.lines.join( '\n' );
				logBox.scrollTop = logBox.scrollHeight;
			}
			if ( logMeta ) {
				logMeta.textContent = r.exists
					? r.path +
						' · ' +
						Math.round( r.size / 1024 ) +
						' KB · ' +
						r.lines.length +
						' ' +
						( cfg.i18n.advLines || 'lines shown' )
					: '';
			}
			if ( logMeta && r.filtered ) {
				logMeta.textContent +=
					' · ' + t( 'filtered_log', 'ClickSyncr entries only' );
			}
		}
		Array.from( root.querySelectorAll( '[data-syncr-log]' ) ).forEach(
			( btn ) => {
				btn.addEventListener( 'click', () => {
					Array.from(
						root.querySelectorAll( '[data-syncr-log]' )
					).forEach( ( b ) => {
						b.classList.toggle( 'is-active', b === btn );
						b.setAttribute(
							'aria-pressed',
							b === btn ? 'true' : 'false'
						);
					} );
					logSource = btn.dataset.syncrLog;
					loadLog();
				} );
			}
		);
		if ( adv( 'log-open' ) ) {
			adv( 'log-open' ).addEventListener( 'click', loadLog );
		}
		if ( adv( 'log-clear' ) ) {
			adv( 'log-clear' ).addEventListener( 'click', async () => {
				if (
					! window.confirm(
						t( 'advClearConfirm', 'Clear the plugin log?' )
					)
				) {
					return;
				}
				const r = await api( '/advanced/log-clear', {} );
				if ( ! r || ! r.success ) {
					if ( logBox ) {
						logBox.textContent = t(
							'advClearFailed',
							'Could not clear the log.'
						);
					}
					return;
				}
				loadLog();
			} );
		}
		if ( adv( 'log-download' ) ) {
			adv( 'log-download' ).addEventListener( 'click', () => {
				window.open(
					cfg.restUrl +
						'/advanced/log-download?_wpnonce=' +
						encodeURIComponent( cfg.nonce ) +
						'&builder=' +
						encodeURIComponent( builder ) +
						'&form_id=' +
						encodeURIComponent( formId ),
					'_blank'
				);
			} );
		}
		let logPolling = false;
		const pollLog = async () => {
			logTimer = null;
			if (
				logPolling ||
				! logAuto.checked ||
				! root.isConnected ||
				document.visibilityState === 'hidden'
			) {
				return;
			}
			logPolling = true;
			try {
				await loadLog();
			} finally {
				logPolling = false;
			}
			if ( logAuto.checked && root.isConnected && ! logTimer ) {
				logTimer = setTimeout( pollLog, 5000 );
			}
		};
		if ( logAuto ) {
			logAuto.addEventListener( 'change', () => {
				if ( logTimer ) {
					clearTimeout( logTimer );
					logTimer = null;
				}
				if ( logAuto.checked ) {
					pollLog();
				}
			} );
		}
		if ( logAuto ) {
			window.addEventListener( 'pagehide', () => {
				if ( logTimer ) {
					clearTimeout( logTimer );
					logTimer = null;
				}
			} );
		}
		if ( logAuto ) {
			document.addEventListener( 'visibilitychange', () => {
				if (
					document.visibilityState === 'visible' &&
					logAuto.checked &&
					! logTimer
				) {
					pollLog();
				}
			} );
		}

		const reportBox = adv( 'report' );
		const reportCopy = adv( 'report-copy' );
		if ( adv( 'report-build' ) ) {
			adv( 'report-build' ).addEventListener( 'click', async () => {
				advSay(
					adv( 'report-feedback' ),
					cfg.i18n.advBuilding || 'Building…',
					true
				);
				const r = await api( '/advanced/report', {} );
				if ( ! r || ! r.success ) {
					advSay(
						adv( 'report-feedback' ),
						cfg.i18n.advReportFailed ||
							'Could not build the report.',
						false
					);
					return;
				}
				reportBox.value = r.report;
				if ( reportCopy ) {
					reportCopy.disabled = false;
				}
				advSay( adv( 'report-feedback' ), '', true );
			} );
		}
		if ( reportCopy ) {
			reportCopy.addEventListener( 'click', async () => {
				try {
					await navigator.clipboard.writeText( reportBox.value );
					advSay(
						adv( 'report-feedback' ),
						cfg.i18n.advCopied || 'Copied.',
						true
					);
				} catch {
					reportBox.select();
					advSay(
						adv( 'report-feedback' ),
						cfg.i18n.advSelectCopy ||
							'Selected. Press Ctrl+C or Cmd+C.',
						true
					);
				}
			} );
		}

		if ( adv( 'refresh' ) ) {
			adv( 'refresh' ).addEventListener( 'click', async () => {
				const feedback = adv( 'refresh-feedback' );
				advSay( feedback, '…', true );
				const result = await api( '/advanced/refresh', {} );
				if ( ! result || ! result.success ) {
					advSay( feedback, t( 'advFailed', 'Failed.' ), false );
					return;
				}
				if ( tiles ) {
					await loadDestinations( destinationValue() );
					advSay( feedback, t( 'advRefreshed', 'Refreshed.' ), true );
					return;
				}
				const groups = await api( '/groups', {} );
				if ( ! groups || ! groups.success ) {
					advSay(
						feedback,
						( groups && groups.message ) ||
							t( 'advFailed', 'Failed.' ),
						false
					);
					return;
				}
				const group =
					meta.dataset.syncrGroup ||
					( groups.data && groups.data[ 0 ] && groups.data[ 0 ].id );
				if ( group ) {
					const fields = await api( '/fields', { group_id: group } );
					if ( ! fields || ! fields.success ) {
						advSay(
							feedback,
							( fields && fields.message ) ||
								t( 'advFailed', 'Failed.' ),
							false
						);
						return;
					}
				}
				advSay(
					feedback,
					t(
						'advRefreshedNative',
						'Refreshed. Reload this form to see updated lists and fields.'
					),
					true
				);
			} );
		}

		const liveStats = root.querySelector( '.syncr-adv__stats' );
		if (
			builder === 'ninjaforms' &&
			liveStats &&
			! window.syncrNinjaStatsFetched_ml
		) {
			window.syncrNinjaStatsFetched_ml = true;
			api( '/advanced/stats', {} )
				.then( ( r ) => {
					if ( r && r.success && root.isConnected ) {
						liveStats.outerHTML = r.html;
					} else {
						advSay(
							adv( 'stats-feedback' ),
							cfg.i18n.advFailed || 'Failed.',
							false
						);
					}
				} )
				.catch( () =>
					advSay(
						adv( 'stats-feedback' ),
						cfg.i18n.advFailed || 'Failed.',
						false
					)
				);
		}
		if ( adv( 'stats-reset' ) ) {
			adv( 'stats-reset' ).addEventListener( 'click', async () => {
				const r = await api( '/advanced/stats-reset', {} );
				advSay(
					adv( 'stats-feedback' ),
					r && r.success
						? cfg.i18n.advReset ||
								'Counters reset. Reload to see zeros.'
						: cfg.i18n.advFailed || 'Failed.',
					!! ( r && r.success )
				);
			} );
		}

		if ( adv( 'current' ) ) {
			adv( 'current' ).addEventListener( 'change', () => {
				const box = adv( 'current' );
				saveToggle(
					box,
					( on ) => api( '/advanced/current', { enabled: on } ),
					( result, sent ) => {
						box.checked =
							result && typeof result.enabled === 'boolean'
								? result.enabled
								: ! sent;
						advSay(
							adv( 'current-feedback' ),
							result && result.success
								? t( 'advSaved', 'Saved.' )
								: t( 'advFailed', 'Failed.' ),
							!! ( result && result.success )
						);
					}
				);
			} );
		}

		if ( adv( 'sharing' ) ) {
			adv( 'sharing' ).addEventListener( 'change', () => {
				const box = adv( 'sharing' );
				saveToggle(
					box,
					( on ) => api( '/advanced/sharing', { enabled: on } ),
					( result, sent ) => {
						box.checked =
							result && typeof result.enabled === 'boolean'
								? result.enabled
								: ! sent;
						advSay(
							adv( 'sharing-feedback' ),
							result && result.success
								? t( 'advSaved', 'Saved.' )
								: t( 'advFailed', 'Failed.' ),
							!! ( result && result.success )
						);
					}
				);
			} );
		}

		function headerSaved( saved ) {
			const pill = root.querySelector( '.syncr-header__status' );
			if ( ! pill ) {
				return;
			}
			const dot = pill.querySelector( '.syncr-header__status-dot' );
			const text = pill.querySelector( '.syncr-header__status-text' );
			if ( dot ) {
				dot.className =
					'syncr-header__status-dot syncr-header__status-dot--' +
					( saved ? 'connected' : 'pending' );
			}
			if ( text ) {
				text.textContent = saved
					? t( 'header_connected', '' )
					: t( 'header_pending', '' );
			}
		}

		if ( builder === 'ninjaforms' ) {
			ninjaHeader = ( ready ) => {
				if ( keyInput && keyInput.dataset.hasKey === '1' ) {
					headerSaved( ready );
				}
			};
			root.syncrPublished = async () => {
				const result = await api( '/advanced/stats', {
					refresh_panel: true,
				} ).catch( () => null );
				if ( result && result.success ) {
					ninjaHeader( result.ready );
				}
			};
		}

		const testBtn = adv( 'test' );
		const headerPending = () =>
			!! root.querySelector( '.syncr-header__status-dot--pending' );
		if (
			( ( testBtn && testBtn.disabled ) || headerPending() ) &&
			typeof PerformanceObserver === 'function'
		) {
			let pending = null;
			let last = 0;
			const watcher = new PerformanceObserver( ( list ) => {
				const saved = list
					.getEntries()
					.some(
						( e ) =>
							[ 'xmlhttprequest', 'fetch' ].indexOf(
								e.initiatorType
							) !== -1 && e.name.indexOf( cfg.restUrl ) !== 0
					);
				if (
					! saved ||
					pending ||
					! destinationValue() ||
					Date.now() - last < 5000
				) {
					return;
				}
				pending = setTimeout( async () => {
					last = Date.now();
					const r = await api( '/advanced/stats', {} ).catch(
						() => null
					);
					pending = null;
					if ( ! r || ! r.ready ) {
						return;
					}
					watcher.disconnect();
					if ( headerPending() ) {
						headerSaved( true );
					}
					if ( ! testBtn || ! testBtn.disabled ) {
						return;
					}
					testBtn.disabled = false;
					const email = adv( 'test-email' );
					if ( email ) {
						email.disabled = false;
					}
					const out = adv( 'test-feedback' );
					if ( out ) {
						out.textContent = '';
					}
				}, 0 );
			} );
			watcher.observe( { type: 'resource' } );
		}
		if ( testBtn ) {
			testBtn.addEventListener( 'click', async () => {
				const email = (
					adv( 'test-email' ) || { value: '' }
				).value.trim();
				const out = adv( 'test-feedback' );
				if ( ! email ) {
					advSay(
						out,
						cfg.i18n.advTestEmail ||
							'Enter an email address first.',
						false
					);
					return;
				}
				testBtn.disabled = true;
				advSay( out, cfg.i18n.advSending || 'Sending…', true );
				const r = await api( '/advanced/test', { email } );
				testBtn.disabled = false;
				if ( ! r ) {
					advSay( out, cfg.i18n.advFailed || 'Failed.', false );
					return;
				}
				let text = testMessage( r );
				if ( r.dropped && r.dropped.length ) {
					text +=
						' ' +
						( cfg.i18n.advDropped || 'Dropped fields:' ) +
						' ' +
						r.dropped.join( ', ' );
				}
				advSay( out, text, r.skipped ? null : !! r.success );

				const echo =
					out && out.parentNode
						? out.parentNode.querySelector( '.syncr-adv__echo' )
						: null;
				if ( echo ) {
					echo.remove();
				}
				if ( r.success && ! r.skipped && out && out.parentNode ) {
					const wrap = el( 'div', { class: 'syncr-adv__echo' } );
					const list = ( title, obj ) => {
						const keys = Object.keys( obj || {} );
						if ( ! keys.length ) {
							return;
						}
						wrap.appendChild( el( 'strong', {}, title ) );
						const dl = el( 'dl', {} );
						keys.forEach( ( k ) => {
							dl.appendChild( el( 'dt', {}, k ) );
							dl.appendChild(
								el( 'dd', {}, String( obj[ k ] ) )
							);
						} );
						wrap.appendChild( dl );
					};
					list( cfg.i18n.advSent || 'Sent', r.sent );
					list(
						cfg.i18n.advStored || 'The provider answered',
						r.stored
					);
					out.parentNode.appendChild( wrap );
				}
			} );
		}

		if ( adv( 'context' ) ) {
			adv( 'context' ).addEventListener( 'change', () => {
				const box = adv( 'context' );
				saveToggle(
					box,
					( on ) =>
						api( '/advanced/settings', { sender_context: on } ),
					( r, sent ) => {
						if ( ! r || ! r.success ) {
							box.checked = ! sent;
							advSay(
								adv( 'context-feedback' ),
								cfg.i18n.advFailed || 'Failed.',
								false
							);
							return;
						}
						advSay(
							adv( 'context-feedback' ),
							cfg.i18n.advSaved || 'Saved.',
							true
						);
					}
				);
			} );
		}

		function renderReset( html ) {
			const parsed = new DOMParser().parseFromString( html, 'text/html' );
			const panel = parsed.querySelector( '[data-syncr-panel]' );
			if (
				! panel ||
				panel.dataset.syncrBuilder !== builder ||
				Number( panel.dataset.syncrForm ) !== formId
			) {
				throw new Error( 'Reset panel identity differs.' );
			}
			const replacement = root.cloneNode( true );
			const prefix = keyInput.name.slice( 0, -'[api_key]'.length );
			panel.querySelectorAll( '*' ).forEach( ( node ) => {
				[ 'name', 'data-syncr-name', 'data-syncr-extras' ].forEach(
					( attr ) => {
						const value = node.getAttribute( attr );
						if ( value && value.startsWith( 'syncr_ml[' ) ) {
							node.setAttribute(
								attr,
								prefix + value.slice( 'syncr_ml'.length )
							);
						}
					}
				);
			} );
			[
				'.syncr-header',
				'[id="' + PANEL_ID + '-rows"]',
				'[id="' + PANEL_ID + '-field-options"]',
			].forEach( ( selector ) => {
				const before = replacement.querySelector( selector );
				const after = panel.querySelector( selector );
				if ( ! before || ! after ) {
					throw new Error( 'Reset panel content is incomplete.' );
				}
				before.replaceWith( after );
			} );
			delete replacement.dataset.syncrBooted;
			root.replaceWith( replacement );
			if ( window.syncrBuilderPanel_ml ) {
				window.syncrBuilderPanel_ml.reset( root, replacement, html );
			}
			boot( replacement );
			return replacement;
		}

		if ( adv( 'form-reset' ) ) {
			adv( 'form-reset' ).addEventListener( 'click', async () => {
				if (
					! window.confirm(
						cfg.i18n.advResetConfirm ||
							'Forget everything saved here for this form?'
					)
				) {
					return;
				}
				const btn = adv( 'form-reset' );
				btn.disabled = true;
				const r = await api( '/advanced/form-reset', {} );
				btn.disabled = false;
				if ( ! r || ! r.success ) {
					advSay(
						adv( 'form-reset-feedback' ),
						( r && r.message ) || cfg.i18n.advFailed || 'Failed.',
						false
					);
					return;
				}
				keyInput.dataset.hasKey = '0';
				const replacement = renderReset( r.panel );
				advSay(
					replacement.querySelector(
						'[id="' + PANEL_ID + '-adv-form-reset-feedback"]'
					),
					cfg.i18n.advResetDone || 'Form settings reset.',
					true
				);
			} );
		}

		Array.from(
			document.querySelectorAll(
				'#submitdiv a[data-syncr-tab="clicksyncr-for-mailerlite-tab"]'
			)
		).forEach( ( a ) => {
			a.addEventListener( 'click', ( e ) => {
				const tab = byId( 'tab' );
				if ( ! tab ) {
					return;
				}
				e.preventDefault();
				tab.click();
				const panel = document.getElementById(
					'clicksyncr-for-mailerlite'
				);
				if ( panel ) {
					panel.scrollIntoView( {
						block: 'start',
						behavior: 'smooth',
					} );
				}
			} );
		} );

		Array.from(
			root.querySelectorAll( '.syncr-section--collapsible' )
		).forEach( ( section ) => {
			const toggle = section.querySelector( '.syncr-section__toggle' );
			if ( ! toggle ) {
				return;
			}
			const key = 'syncr-ml-open-' + section.id;
			const set = ( open ) => {
				section.classList.toggle( 'is-collapsed', ! open );
				toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
				try {
					localStorage.setItem( key, open ? '1' : '0' );
				} catch {}
			};
			let remembered = null;
			try {
				remembered = localStorage.getItem( key );
			} catch {
				remembered = null;
			}
			if ( remembered === '1' ) {
				set( true );
			}
			toggle.addEventListener( 'click', () =>
				set( section.classList.contains( 'is-collapsed' ) )
			);
		} );

		if ( window.syncrBuilderPanel_ml ) {
			window.syncrBuilderPanel_ml.ready( root );
		}
		if ( destinationValue() ) {
			loadFields();
		}
	}

	const start = () =>
		document
			.querySelectorAll(
				'#' + PANEL_ID + ', [data-syncr-panel="' + PANEL_ID + '"]'
			)
			.forEach( ( root ) => boot( root ) );
	start();
	if ( window.MutationObserver ) {
		const watcher = new MutationObserver( start );
		watcher.observe( document.body, { childList: true, subtree: true } );
	}
} )();
