/** @package */
( function () {
	'use strict';
	const panelId = 'clicksyncr-for-mailerlite';
	const settingPrefix = 'csml_';
	const fieldKey = ( value ) =>
		String( value || '' )
			.replace( /^\{field:(.+)\}$/, '$1' )
			.replace( /^0$/, '' );
	const inputKey = ( value ) =>
		String( value || '' ).replace( /^\{inputs\.([^}]+)\}$/, '$1' );
	const same = ( a, b ) => JSON.stringify( a ) === JSON.stringify( b );

	function hydrate( root, values ) {
		const tiles = root.querySelector(
			'[id="' + panelId + '-destination"]'
		);
		if ( tiles ) {
			tiles.dataset.syncrValue = values.group_id;
			tiles
				.querySelectorAll( 'input[type=radio]' )
				.forEach( ( input ) => {
					input.checked = input.value === values.group_id;
				} );
			const primary = tiles.querySelector( '[data-syncr-primary]' );
			if ( primary ) {
				primary.value = values.group_id;
			}
		}
		const map = root.querySelector( '[data-syncr-map]' );
		if ( map ) {
			map.dataset.syncrMap = JSON.stringify( values.field_map );
		}
		[ 'consent_field', 'status_preference' ].forEach( ( key ) => {
			const control = root.querySelector(
				'[name="' + root.dataset.syncrNamePrefix + '[' + key + ']"]'
			);
			if ( control ) {
				control.value = values[ key ];
			}
		} );
	}

	function bind( root, store ) {
		if ( root.syncrStore ) {
			return;
		}
		root.syncrStore = store;
		const ninja = root.dataset.syncrBridge === 'ninjaforms';
		const keyOf = ninja ? fieldKey : inputKey;
		const map = [];
		if ( ninja ) {
			Object.keys( store.all() ).forEach( ( key ) => {
				if (
					key.indexOf( settingPrefix + 'map_' ) === 0 &&
					( keyOf( store.get( key ) ) ||
						key === settingPrefix + 'map_email' )
				) {
					map.push( {
						provider: key.slice(
							( settingPrefix + 'map_' ).length
						),
						form: keyOf( store.get( key ) ),
					} );
				}
			} );
		} else {
			map.push( {
				provider: 'email',
				form: keyOf( store.get( 'fieldEmailAddress' ) ),
			} );
			Object.entries( store.get( 'merge_fields' ) || {} ).forEach(
				( [ provider, value ] ) => {
					if ( keyOf( value ) ) {
						map.push( { provider, form: keyOf( value ) } );
					}
				}
			);
		}
		hydrate( root, {
			group_id: String(
				store.get( ninja ? settingPrefix + 'group_id' : 'list_id' ) ||
					''
			),
			consent_field: ninja
				? fieldKey( store.get( settingPrefix + 'consent_field' ) )
				: String( store.get( 'consent_field' ) || '' ),
			status_preference: String(
				store.get(
					ninja
						? settingPrefix + 'status_preference'
						: 'status_preference'
				) || 'active'
			),
			field_map: map,
		} );
		const set = ( key, value, normalize ) => {
			const old = store.get( key );
			if (
				normalize
					? normalize( old ) === normalize( value )
					: same( old, value )
			) {
				return;
			}
			store.set( key, value );
		};
		const controls = () =>
			Array.from(
				root.querySelectorAll(
					'input[name],select[name],textarea[name]'
				)
			).filter(
				( e ) => ! e.disabled && ! e.closest( '.syncr-locked-box' )
			);
		const proControls = JSON.parse( root.dataset.syncrProControls || '{}' );
		const proValues = () => {
			const values = {};
			const active = controls();
			Object.entries( proControls ).forEach( ( [ key, type ] ) => {
				const name = root.dataset.syncrNamePrefix + '[' + key + ']';
				const inputs = active.filter(
					( e ) =>
						e.name === name || e.name.indexOf( name + '[' ) === 0
				);
				if ( key === 'pro:conditions' ) {
					const mode = inputs.find(
						( e ) => e.name === name + '[mode]'
					);
					const rows = {};
					inputs.forEach( ( control ) => {
						const parts = Array.from(
							control.name
								.slice( name.length )
								.matchAll( /\[([^\]]*)\]/g ),
							( match ) => match[ 1 ]
						);
						if ( parts.length === 3 && parts[ 0 ] === 'rules' ) {
							rows[ parts[ 1 ] ] = rows[ parts[ 1 ] ] || {};
							rows[ parts[ 1 ] ][ parts[ 2 ] ] = control.value;
						}
					} );
					values[ key ] = {
						mode: mode ? mode.value : 'all',
						rules: Object.values( rows ),
					};
				} else if ( type === 'rules' ) {
					const rows = {};
					inputs.forEach( ( control ) => {
						const parts = Array.from(
							control.name
								.slice( name.length )
								.matchAll( /\[([^\]]*)\]/g ),
							( match ) => match[ 1 ]
						);
						if ( parts.length === 2 ) {
							rows[ parts[ 0 ] ] = rows[ parts[ 0 ] ] || {};
							rows[ parts[ 0 ] ][ parts[ 1 ] ] = control.value;
						}
					} );
					values[ key ] = Object.values( rows );
				} else if ( type === 'checklist' ) {
					values[ key ] = inputs
						.filter( ( e ) => e.checked )
						.map( ( e ) => e.value );
				} else if ( type === 'pair' ) {
					values[ key ] = {};
					inputs.forEach( ( e ) => {
						values[ key ][ e.name.slice( name.length + 1, -1 ) ] =
							e.value;
					} );
				} else if ( inputs.length ) {
					values[ key ] =
						type === 'checkbox'
							? inputs[ 0 ].checked
							: inputs[ 0 ].value;
				}
			} );
			return values;
		};
		root.syncrCapturePro = () => {
			root.syncrProBaseline = proValues();
		};
		const sync = () => {
			const prefix = root.dataset.syncrNamePrefix;
			const active = controls();
			const named = ( key ) =>
				active.filter( ( e ) => e.name === prefix + '[' + key + ']' );
			[ 'group_id', 'consent_field', 'status_preference' ].forEach(
				( key ) => {
					const control = named( key ).find(
						( e ) => e.type !== 'radio' || e.checked
					);
					if ( ! control ) {
						return;
					}
					let nativeKey = key === 'group_id' ? 'list_id' : key;
					if ( ninja ) {
						nativeKey = settingPrefix + key;
					}
					const value =
						ninja && key === 'consent_field' && control.value
							? '{field:' + control.value + '}'
							: control.value;
					set(
						nativeKey,
						value,
						ninja && key === 'consent_field'
							? fieldKey
							: ( v ) => String( v || '' )
					);
				}
			);
			const mapping = {};
			active
				.filter(
					( e ) =>
						e.name.indexOf( prefix + '[field_map][' ) === 0 &&
						e.name.endsWith( '[provider]' )
				)
				.forEach( ( provider ) => {
					const field = active.find(
						( e ) =>
							e.name ===
							provider.name.replace( /\[provider\]$/, '[form]' )
					);
					if ( field ) {
						mapping[ provider.value ] = field.value;
					}
				} );
			if ( ninja ) {
				Object.entries( mapping ).forEach( ( [ provider, field ] ) => {
					const key = settingPrefix + 'map_' + provider;
					if ( ! field ) {
						if (
							provider === 'email' ||
							fieldKey( store.get( key ) )
						) {
							store.set( key, '' );
						}
					} else {
						set(
							key,
							provider === 'email'
								? field
								: '{field:' + field + '}',
							fieldKey
						);
					}
				} );
			} else {
				const fields = Object.assign(
					{},
					store.get( 'merge_fields' ) || {}
				);
				Object.entries( mapping ).forEach( ( [ provider, field ] ) => {
					if ( provider === 'email' ) {
						set(
							'fieldEmailAddress',
							field ? '{inputs.' + field + '}' : '',
							inputKey
						);
					} else if ( ! field ) {
						delete fields[ provider ];
					} else if ( inputKey( fields[ provider ] ) !== field ) {
						fields[ provider ] = '{inputs.' + field + '}';
					}
				} );
				if ( ! same( fields, store.get( 'merge_fields' ) || {} ) ) {
					store.set( 'merge_fields', fields );
				}
			}
			if ( root.syncrProBaseline ) {
				const values = proValues();
				Object.keys( values ).forEach( ( key ) => {
					if ( same( values[ key ], root.syncrProBaseline[ key ] ) ) {
						return;
					}
					const nativeKey = key.replace( /:/g, '__' );
					const type = proControls[ key ];
					const value = values[ key ];
					if ( type === 'checklist' ) {
						const controlsForKey = active.filter(
							( e ) => e.name === prefix + '[' + key + '][]'
						);
						controlsForKey.forEach( ( control ) => {
							const checked = control.checked ? 1 : 0;
							set(
								nativeKey + '__' + control.value,
								ninja ? checked : control.checked
							);
						} );
					} else if ( type === 'pair' ) {
						Object.entries( value ).forEach( ( [ part, item ] ) =>
							set( nativeKey + '__' + part, item )
						);
					} else if ( type === 'field' && ninja ) {
						set(
							nativeKey,
							value ? '{field:' + value + '}' : '',
							fieldKey
						);
					} else {
						const checked = value ? 1 : 0;
						set(
							nativeKey,
							type === 'checkbox' && ninja ? checked : value
						);
					}
				} );
				root.syncrProBaseline = values;
			}
		};
		[ 'change', 'input' ].forEach( ( event ) =>
			root.addEventListener( event, ( e ) => {
				sync();
				if ( ninja ) {
					e.stopPropagation();
				}
			} )
		);
		document.addEventListener( 'syncr:settled', ( e ) => {
			if ( root.contains( e.target ) || e.target.contains( root ) ) {
				sync();
			}
		} );
		root.addEventListener( 'click', ( e ) => {
			if (
				e.target.closest(
					'[data-syncr-make-primary],.syncr-rules__add,.syncr-rules__remove,.syncr-pro-condition-add,.syncr-pro-condition-remove'
				)
			) {
				queueMicrotask( sync );
			}
			if ( ninja ) {
				e.stopPropagation();
			}
		} );
	}

	function prepare( root ) {
		if ( root.dataset.syncrBridge === 'ninjaforms' ) {
			return !! root.syncrStore;
		}
		if ( root.dataset.syncrBridge !== 'fluentforms' ) {
			return true;
		}
		if ( root.syncrStore ) {
			return true;
		}
		let el = root;
		while ( el && ! ( el.__vue__ && el.__vue__.settings ) ) {
			el = el.parentElement;
		}
		if ( ! el ) {
			return false;
		}
		const vm = el.__vue__;
		bind( root, {
			all: () => vm.settings,
			get: ( k ) => vm.settings[ k ],
			set: ( k, v ) => vm.$set( vm.settings, k, v ),
			remove: ( k ) => vm.$delete( vm.settings, k ),
		} );
		return true;
	}
	let hooked = false;
	let drawer;
	function ninjaHook() {
		if ( hooked || ! window.Backbone || ! window.Backbone.Radio ) {
			return;
		}
		hooked = true;
		window.Backbone.Radio.channel( 'app' ).on( 'app:published', () => {
			if ( drawer && drawer.syncrPublished ) {
				return drawer.syncrPublished();
			}
		} );
		window.Backbone.Radio.channel(
			'setting-type-clicksyncr_mailerlite_panel'
		).on( 'render:setting', function ( setting, model, view ) {
			const root = view.el.querySelector(
				'[data-syncr-bridge="ninjaforms"]'
			);
			if ( ! root ) {
				return;
			}
			drawer = root;
			bind( root, {
				all: () => model.attributes,
				get: ( k ) => model.get( k ),
				set: ( k, v ) => model.set( k, v ),
				remove: ( k ) => model.unset( k ),
				setting,
			} );
		} );
	}
	function rendered( root, html ) {
		const setting = root.syncrStore && root.syncrStore.setting;
		if (
			! setting ||
			typeof setting.set !== 'function' ||
			typeof html !== 'string' ||
			! html
		) {
			return;
		}
		try {
			setting.set( 'html', html );
		} catch {}
	}

	window.syncrBuilderPanel_ml = {
		prepare,
		rendered,
		reset: ( before, after, html ) => {
			const store = before.syncrStore;
			if ( ! store ) {
				return;
			}
			if ( before.dataset.syncrBridge === 'ninjaforms' ) {
				drawer = after;
				[
					'api_key',
					'group_id',
					'consent_field',
					'status_preference',
				].forEach( ( key ) => store.set( settingPrefix + key, '' ) );
				Object.keys( store.all() )
					.filter( ( key ) =>
						key.startsWith( settingPrefix + 'map_' )
					)
					.forEach( ( key ) => store.remove( key ) );
			} else {
				[
					'api_key',
					'list_id',
					'consent_field',
					'status_preference',
					'fieldEmailAddress',
				].forEach( ( key ) => store.set( key, '' ) );
				store.set( 'merge_fields', {} );
			}
			bind( after, store );
			rendered( after, html );
		},
		ready: ( root ) => {
			if ( root.syncrCapturePro ) {
				root.syncrCapturePro();
			}
		},
	};
	ninjaHook();
	document.addEventListener( 'DOMContentLoaded', ninjaHook );
} )();
