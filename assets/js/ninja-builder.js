/**
 * @package
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */
( function () {
	'use strict';

	const cfg = window.syncrNinja_ml || {};
	const PROMPT = cfg.placeholder || 'Select a form field';
	const EMPTY = cfg.notMapped || 'Not mapped';
	const NOT_USED = cfg.notUsed || 'Not used';
	let hooked = false;
	function freshHtml() {
		if ( hooked || ! window.Backbone || ! window.Backbone.Radio ) {
			return;
		}
		hooked = true;
		window.Backbone.Radio.channel( 'setting-type-html' ).on(
			'before:renderSetting',
			function ( setting, action ) {
				if ( action.get( 'type' ) !== 'clicksyncr_mailerlite' ) {
					return;
				}
				action.set( setting.get( 'name' ), setting.get( 'value' ), {
					silent: true,
				} );
			}
		);
	}
	freshHtml();
	const BADGE = /·\s*\[/;
	const REQUIRED = /\(required\)/i;

	function wantedFor( text ) {
		if ( ! BADGE.test( text ) ) {
			return NOT_USED;
		}
		return REQUIRED.test( text ) ? PROMPT : EMPTY;
	}

	function relabel() {
		const labels = document.querySelectorAll(
			'#nf-drawer label, .nf-drawer label'
		);
		Array.prototype.forEach.call( labels, function ( label ) {
			const select = label.querySelector( 'select' );
			if ( ! select || ! select.options.length ) {
				return;
			}
			const first = select.options[ 0 ];

			if ( first.value !== '' && first.value !== '0' ) {
				return;
			}
			if (
				first.textContent.trim() !== '--' &&
				first.textContent.trim() !== PROMPT &&
				first.textContent.trim() !== EMPTY &&
				first.textContent.trim() !== NOT_USED
			) {
				return;
			}
			const wanted = wantedFor( label.textContent.trim() );
			if ( first.textContent.trim() !== wanted ) {
				first.textContent = wanted;
			}
		} );
	}

	let queued = false;
	function schedule() {
		if ( queued ) {
			return;
		}
		queued = true;
		window.requestAnimationFrame( function () {
			queued = false;
			relabel();
		} );
	}

	function start() {
		freshHtml();
		relabel();
		if ( window.MutationObserver ) {
			new MutationObserver( schedule ).observe( document.body, {
				childList: true,
				subtree: true,
			} );
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();
