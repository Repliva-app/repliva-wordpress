/* Settings › Repliva: "Test connection", and fields that depend on others. */
( function () {
	'use strict';

	var config = window.replivaAdmin;

	// Dim the "where it shows" fields while the bubble is off.
	document.querySelectorAll( '[data-depends]' ).forEach( function ( block ) {
		var toggle = document.getElementById( block.getAttribute( 'data-depends' ) );
		if ( ! toggle ) {
			return;
		}
		var sync = function () {
			block.classList.toggle( 'is-off', ! toggle.checked );
		};
		toggle.addEventListener( 'change', sync );
		sync();
	} );

	// Show the content type chips only for "Only some content types".
	var chips = document.querySelector( '[data-show-when]' );
	if ( chips ) {
		var radios = document.querySelectorAll( 'input[name="repliva_settings[display]"]' );
		var syncChips = function () {
			var chosen = document.querySelector( 'input[name="repliva_settings[display]"]:checked' );
			chips.classList.toggle( 'is-hidden', ! chosen || chosen.value !== chips.getAttribute( 'data-show-when' ) );
		};
		radios.forEach( function ( radio ) {
			radio.addEventListener( 'change', syncChips );
		} );
		syncChips();
	}

	// Copy buttons: copy the text of the element named by data-copy.
	document.querySelectorAll( '[data-copy]' ).forEach( function ( copyButton ) {
		var source = document.getElementById( copyButton.getAttribute( 'data-copy' ) );
		var label = copyButton.querySelector( '.rp-copy__label' );
		var status = document.getElementById( copyButton.getAttribute( 'aria-describedby' ) );
		var timer;
		if ( ! source || ! config ) {
			return;
		}

		function say( text, ok ) {
			if ( label ) {
				label.textContent = text;
			}
			if ( status ) {
				status.textContent = text;
			}
			copyButton.classList.toggle( 'is-copied', ok );
			clearTimeout( timer );
			timer = setTimeout( function () {
				if ( label ) {
					label.textContent = config.i18n.copy;
				}
				copyButton.classList.remove( 'is-copied' );
			}, 1800 );
		}

		// Older browsers and plain-http admin pages have no Clipboard API.
		function fallback( text ) {
			var area = document.createElement( 'textarea' );
			area.value = text;
			area.setAttribute( 'readonly', '' );
			area.style.position = 'fixed';
			area.style.opacity = '0';
			document.body.appendChild( area );
			area.select();
			var ok = false;
			try {
				ok = document.execCommand( 'copy' );
			} catch ( e ) {
				ok = false;
			}
			document.body.removeChild( area );
			return ok;
		}

		copyButton.addEventListener( 'click', function () {
			var text = source.textContent;
			var done = function () {
				say( config.i18n.copied, true );
			};
			var failed = function () {
				if ( fallback( text ) ) {
					done();
				} else {
					say( config.i18n.copyErr, false );
				}
			};
			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( text ).then( done, failed );
			} else {
				failed();
			}
		} );
	} );

	var button = document.getElementById( 'repliva-test' );
	var result = document.getElementById( 'repliva-test-result' );
	if ( ! button || ! result || ! config ) {
		return;
	}

	function show( text, ok ) {
		result.textContent = text;
		result.classList.toggle( 'is-ok', ok );
		result.classList.toggle( 'is-error', ! ok );
	}

	button.addEventListener( 'click', function () {
		var key = document.getElementById( 'repliva_key' );
		var body = new FormData();
		body.append( 'action', 'repliva_test_connection' );
		body.append( 'nonce', config.nonce );
		body.append( 'key', key ? key.value : '' );

		button.disabled = true;
		result.classList.remove( 'is-ok', 'is-error' );
		result.textContent = config.i18n.testing;

		fetch( config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( json ) {
				if ( json && json.success ) {
					show( config.i18n.ok.replace( '%s', json.data.name ), true );
				} else {
					show( ( json && json.data && json.data.message ) || config.i18n.failed, false );
				}
			} )
			.catch( function () {
				show( config.i18n.failed, false );
			} )
			.then( function () {
				button.disabled = false;
			} );
	} );
} )();
