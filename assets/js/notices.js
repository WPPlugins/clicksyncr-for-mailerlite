/**
 * @package
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */
( function () {
	'use strict';

	const cfg = window.clicksyncrNotices;
	if ( ! cfg ) {
		return;
	}

	document.addEventListener( 'click', function ( event ) {
		const trigger = event.target.closest( '[data-syncr-act]' );
		if ( ! trigger ) {
			return;
		}
		const notice = trigger.closest( '[data-syncr-notice]' );
		if ( ! notice ) {
			return;
		}
		if ( trigger.tagName !== 'A' ) {
			event.preventDefault();
		}
		const id = notice.getAttribute( 'data-syncr-notice' );
		notice.remove();
		fetch( cfg.url, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce,
			},
			body: JSON.stringify( {
				id,
				act: trigger.getAttribute( 'data-syncr-act' ),
			} ),
		} ).catch( function () {} );
	} );
} )();
