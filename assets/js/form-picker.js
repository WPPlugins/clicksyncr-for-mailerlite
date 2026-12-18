/** @package */
( function () {
	'use strict';
	document.addEventListener( 'click', function ( event ) {
		const go = event.target.closest( '[data-syncr-form-go]' );
		if ( ! go ) {
			return;
		}
		const picker = go
			.closest( '[data-syncr-notice]' )
			.querySelector( '[data-syncr-form-picker]' );
		const url = new URL( picker.value, window.location.href );
		if (
			url.origin === window.location.origin &&
			url.pathname.includes( '/wp-admin/' )
		) {
			window.location.assign( url.href );
		}
	} );
	const params = new URLSearchParams( window.location.search );
	if (
		params.get( 'clicksyncr_create' ) === 'ml' &&
		params.get( 'page' ) === 'fluent_forms'
	) {
		const create = new MutationObserver( openCreate );
		const timeout = setTimeout( function () {
			create.disconnect();
		}, 20000 );
		function openCreate() {
			const button = document.querySelector(
				'.ff_all_forms_action_row button.el-button--primary'
			);
			if ( ! button ) {
				return;
			}
			create.disconnect();
			clearTimeout( timeout );
			button.click();
		}
		create.observe( document.documentElement, {
			childList: true,
			subtree: true,
		} );
		openCreate();
		return;
	}
	if ( params.get( 'clicksyncr_setup' ) !== 'ml' ) {
		return;
	}
	const page = params.get( 'page' );
	if ( page === 'formidable' || page === 'forminator-cform-wizard' ) {
		let added = false;
		let clicked = 0;
		let lastClick = 0;
		const visible = ( node ) => node && node.getClientRects().length > 0;
		const timer = setInterval( openMapping, 200 );
		const timeout = setTimeout( function () {
			clearInterval( timer );
		}, 20000 );
		function finish() {
			clearInterval( timer );
			clearTimeout( timeout );
		}
		function click( button ) {
			if ( ! visible( button ) || Date.now() - lastClick < 500 ) {
				return false;
			}
			lastClick = Date.now();
			button.click();
			return true;
		}
		function openMapping() {
			if ( page === 'formidable' ) {
				const panel = document.querySelector(
					'.frm_single_clicksyncr_ml_settings'
				);
				const control =
					panel &&
					panel.querySelector( '#clicksyncr-for-mailerlite-panel' );
				const toggle = panel && panel.querySelector( '.widget-action' );
				const expanded =
					toggle && toggle.getAttribute( 'aria-expanded' ) === 'true';
				if ( visible( control ) && expanded ) {
					panel.scrollIntoView( { block: 'center' } );
					finish();
					return;
				}
				const add = document.querySelector(
					'[data-actiontype="clicksyncr_ml"].frm_active_action'
				);
				if (
					! visible( panel ) &&
					! visible( add && add.closest( '.frm_actions_list' ) )
				) {
					click(
						document.querySelector( 'a[href="#email_settings"]' )
					);
					return;
				}
				if ( visible( panel ) ) {
					if ( ! expanded ) {
						click( toggle );
					}
					return;
				}
				if ( ! added && add && Date.now() - lastClick >= 500 ) {
					lastClick = Date.now();
					add.click();
					added = true;
				}
			} else {
				if (
					visible(
						document.querySelector(
							'#clicksyncr-for-mailerlite-destination'
						)
					)
				) {
					finish();
					return;
				}
				const button = [
					...document.querySelectorAll(
						'.connect-integration[data-slug="clicksyncrml"]'
					),
				].find( visible );
				if ( ! button ) {
					click(
						document.querySelector(
							'#forminator-navigation-integrations'
						)
					);
					return;
				}
				if ( Date.now() - clicked >= 3000 && click( button ) ) {
					clicked = Date.now();
				}
			}
		}
		openMapping();
		return;
	}
	if ( page !== 'ninja-forms' ) {
		return;
	}
	let added = false;
	let lastClick = 0;
	const current = window.clicksyncr_ml_picker || {};
	const id = Number( current.actionId || params.get( 'clicksyncr_action' ) );
	const visible = ( node ) => node && node.getClientRects().length > 0;
	const timer = setInterval( openAction, 200 );
	const timeout = setTimeout( function () {
		clearInterval( timer );
	}, 20000 );
	function openAction() {
		const settings = document.querySelector(
			'[data-syncr-bridge="ninjaforms"]'
		);
		if ( visible( settings ) ) {
			clearInterval( timer );
			clearTimeout( timeout );
			if ( id > 0 ) {
				const url = new URL( location.href );
				url.searchParams.set( 'clicksyncr_action', String( id ) );
				history.replaceState( null, '', url.href );
			}
			return;
		}
		if ( Date.now() - lastClick < 500 ) {
			return;
		}
		const row =
			id > 0
				? document.querySelector(
						'[data-testid="nf-action-row-' +
							id +
							'"] .nf-edit-settings'
					)
				: null;
		let button;
		if ( visible( row ) ) {
			button = row;
		} else if (
			! visible(
				document.querySelector( '[data-testid="nf-add-action-header"]' )
			)
		) {
			button = document.querySelector(
				'[data-testid="nf-menu-actions"]'
			);
		} else if ( ! id && ! added ) {
			const type = document.querySelector(
				'[data-testid="nf-action-type-clicksyncr_mailerlite"]'
			);
			if ( visible( type ) ) {
				added = true;
				button = type;
			} else {
				button = document.querySelector(
					'[data-testid="nf-add-action-header"]'
				);
			}
		}
		if ( visible( button ) ) {
			lastClick = Date.now();
			button.click();
		}
	}
	openAction();
} )();
