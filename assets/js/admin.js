/**
 * Admin screens: scans, finding drawer, documents and the AI dialog.
 *
 * No build step and no jQuery. Everything talks to the erdo-craguard/v1 REST
 * routes through wp.apiFetch, which adds the nonce. Text from the server is
 * only ever inserted with textContent or value.
 */
( function () {
	'use strict';

	var config = window.erdo_craguard;
	var text = config.strings;
	var api = '/erdo-craguard/v1';

	function $( selector, root ) {
		return ( root || document ).querySelector( selector );
	}

	function on( event, selector, handler ) {
		document.addEventListener( event, function ( e ) {
			var target = e.target.closest ? e.target.closest( selector ) : null;
			if ( target ) {
				handler( e, target );
			}
		} );
	}

	function say( message ) {
		window.wp.a11y.speak( message, 'polite' );
	}

	function message( error ) {
		return error && error.message ? error.message : text.error;
	}

	/**
	 * Show an error (or a success) as a normal WordPress notice under the page
	 * title, or inside the open dialog: what is behind a modal dialog can't be
	 * seen and is not read out.
	 */
	function notice( content, success ) {
		var old = $( '#erdo-craguard-notice' );
		if ( old ) {
			old.remove();
		}
		var box = document.createElement( 'div' );
		box.id = 'erdo-craguard-notice';
		box.className = 'notice inline ' + ( success ? 'notice-success' : 'notice-error' );
		if ( ! success ) {
			box.setAttribute( 'role', 'alert' ); // Successes are announced with say().
		}

		var open = document.querySelectorAll( 'dialog.erdo-craguard-drawer[open]' );
		var anchor = open.length ? $( '[data-erdo-craguard-close]', open[ open.length - 1 ] ) : $( '.wp-header-end' );
		anchor.after( box );

		var p = document.createElement( 'p' );
		p.textContent = content;
		box.append( p );
		if ( open.length ) {
			box.scrollIntoView( { block: 'nearest' } );
		}
	}

	/** Reload, and say what happened once the new page is there. */
	var DONE = 'erdo_craguard_done';

	function reload( content ) {
		try {
			window.sessionStorage.setItem( DONE, content );
		} catch ( e ) {} // Storage is blocked: reload without the message.
		window.location.reload();
	}

	function sayAfterReload() {
		var content = null;
		try {
			content = window.sessionStorage.getItem( DONE );
			window.sessionStorage.removeItem( DONE );
		} catch ( e ) {}
		if ( content ) {
			notice( content, true );
			// Screen readers first announce the page itself.
			setTimeout( function () {
				say( content );
			}, 1000 );
		}
	}

	sayAfterReload();

	/* ── Scan ─────────────────────────────────────────────────────────── */

	var bar = $( '[data-erdo-craguard-scanbar]' );
	var failures = 0;

	function showProgress( scan ) {
		bar.hidden = false;
		$( 'progress', bar ).value = scan.percent;
		$( '[data-erdo-craguard-scantext]', bar ).textContent = text.scanning
			.replace( '%1$d', scan.done )
			.replace( '%2$d', scan.total );
	}

	function setBusy( busy ) {
		document.querySelectorAll( '[data-erdo-craguard-scan]' ).forEach( function ( button ) {
			button.disabled = busy;
		} );
	}

	function stopScan( reason ) {
		bar.hidden = true;
		setBusy( false );
		notice( reason );
	}

	function poll() {
		window.wp.apiFetch( { path: api + '/scan' } ).then(
			function ( scan ) {
				failures = 0;
				if ( 'running' === scan.status ) {
					showProgress( scan );
					setTimeout( poll, 2000 );
				} else if ( 'completed' === scan.status ) {
					$( 'progress', bar ).value = 100;
					$( '[data-erdo-craguard-scantext]', bar ).textContent = text.scanDone;
					reload( text.scanResults );
				} else {
					stopScan( text.scanStopped );
				}
			},
			function ( error ) {
				// One slow check can time this request out while the scan goes on.
				failures++;
				if ( failures < 5 ) {
					setTimeout( poll, 4000 );
				} else {
					stopScan( message( error ) );
				}
			}
		);
	}

	on( 'click', '[data-erdo-craguard-scan]', function () {
		setBusy( true );
		window.wp.apiFetch( { path: api + '/scan', method: 'POST' } ).then(
			function ( scan ) {
				showProgress( scan );
				say( $( '[data-erdo-craguard-scantext]', bar ).textContent );
				setTimeout( poll, 1000 );
			},
			function ( error ) {
				setBusy( false );
				notice( message( error ) );
			}
		);
	} );

	if ( bar && config.scan && 'running' === config.scan.status ) {
		setBusy( true );
		showProgress( config.scan );
		poll();
	}

	/* ── Dialogs ──────────────────────────────────────────────────────── */

	on( 'click', '[data-erdo-craguard-close]', function ( e, button ) {
		button.closest( 'dialog' ).close();
	} );

	// A click on the backdrop hits the dialog element itself.
	on( 'click', 'dialog.erdo-craguard-drawer', function ( e, dialog ) {
		if ( e.target === dialog ) {
			dialog.close();
		}
	} );

	on( 'click', '[data-erdo-craguard-finding]', function ( e, button ) {
		var template = document.getElementById( 'erdo-craguard-finding-' + button.dataset.erdoCraguardFinding );
		var drawer = $( '#erdo-craguard-drawer' );
		$( '[data-erdo-craguard-drawer-body]', drawer ).replaceChildren( template.content.cloneNode( true ) );
		drawer.showModal();
		drawer.scrollTop = 0;
	} );

	/* ── Dismiss and reopen ───────────────────────────────────────────── */

	on( 'submit', 'form[data-erdo-craguard-status]', function ( e, form ) {
		e.preventDefault();
		var ids = form.dataset.ids
			? [ Number( form.dataset.ids ) ]
			: Array.from( form.querySelectorAll( 'input[name="ids[]"]:checked' ), function ( box ) {
					return Number( box.value );
			  } );
		if ( ! ids.length ) {
			notice( text.selectFirst );
			return;
		}
		var submit = $( '[type="submit"]', form );
		submit.disabled = true;
		window.wp.apiFetch( {
			path: api + '/findings/status',
			method: 'POST',
			data: {
				ids: ids,
				status: form.dataset.erdoCraguardStatus,
				reason: form.elements.reason ? form.elements.reason.value : '',
			},
		} ).then(
			function () {
				reload( 'dismissed' === form.dataset.erdoCraguardStatus ? text.dismissed : text.reopened );
			},
			function ( error ) {
				submit.disabled = false;
				notice( message( error ) );
			}
		);
	} );

	on( 'change', '[data-erdo-craguard-all]', function ( e, all ) {
		all.form.querySelectorAll( 'input[name="ids[]"]' ).forEach( function ( box ) {
			box.checked = all.checked;
		} );
	} );

	on( 'submit', 'form[data-erdo-craguard-confirm]', function ( e, form ) {
		if ( ! window.confirm( form.dataset.erdoCraguardConfirm ) ) {
			e.preventDefault();
		}
	} );

	/* ── Documents ────────────────────────────────────────────────────── */

	on( 'click', '[data-erdo-craguard-doc]', function ( e, button ) {
		var type = button.dataset.erdoCraguardDoc;
		button.disabled = true;
		window.wp.apiFetch( { path: api + '/document/' + type } ).then(
			function ( result ) {
				var area = document.getElementById( 'erdo-craguard-text-' + type );
				button.disabled = false;
				button.setAttribute( 'aria-expanded', 'true' );
				document.getElementById( 'erdo-craguard-doc-' + type ).hidden = false;
				area.value = result.content;
				area.focus();
			},
			function ( error ) {
				button.disabled = false;
				notice( message( error ) );
			}
		);
	} );

	on( 'click', '[data-erdo-craguard-copy]', function ( e, button ) {
		var area = document.getElementById( button.dataset.erdoCraguardCopy );
		var done = function () {
			var label = button.textContent;
			button.textContent = text.copied;
			say( text.copied );
			setTimeout( function () {
				button.textContent = label;
			}, 2000 );
		};
		if ( navigator.clipboard ) {
			navigator.clipboard.writeText( area.value ).then( done );
		} else {
			// Clipboard API needs HTTPS; plain-HTTP admin screens use the old way.
			area.select();
			document.execCommand( 'copy' );
			done();
		}
	} );

	on( 'click', '[data-erdo-craguard-save]', function ( e, button ) {
		var area = document.getElementById( button.dataset.erdoCraguardSave );
		var link = document.createElement( 'a' );
		link.href = URL.createObjectURL( new Blob( [ area.value ], { type: 'text/plain;charset=utf-8' } ) );
		link.download = button.dataset.filename;
		link.click();
		setTimeout( function () {
			URL.revokeObjectURL( link.href );
		}, 1000 );
	} );

	/* ── AI ───────────────────────────────────────────────────────────── */

	var pending = null;
	var ai = $( '#erdo-craguard-ai' );

	function part( name ) {
		return $( '[data-erdo-craguard-ai-' + name + ']', ai );
	}

	/** Open the dialog with a preview; nothing leaves the site before "Send". */
	function openAi( feature, args ) {
		pending = { feature: feature, args: args };
		part( 'result' ).hidden = true;
		part( 'preview' ).textContent = '';
		part( 'destination' ).textContent = text.working;
		part( 'status' ).textContent = '';
		part( 'send' ).disabled = true;
		if ( ! ai.open ) {
			ai.showModal();
		}
		window.wp.apiFetch( { path: api + '/ai/preview', method: 'POST', data: pending } ).then(
			function ( preview ) {
				part( 'destination' ).textContent = preview.destination;
				part( 'preview' ).textContent = preview.system + '\n\n' + preview.user;
				part( 'send' ).disabled = false;
				part( 'send' ).focus();
			},
			function ( error ) {
				part( 'destination' ).textContent = '';
				part( 'status' ).textContent = message( error );
			}
		);
	}

	on( 'click', '[data-erdo-craguard-ai]', function ( e, button ) {
		openAi( button.dataset.erdoCraguardAi, JSON.parse( button.dataset.args ) );
	} );

	on( 'submit', '[data-erdo-craguard-ask]', function ( e, form ) {
		e.preventDefault();
		openAi( 'assistant', { question: $( 'input', form ).value } );
	} );

	on( 'click', '[data-erdo-craguard-ai-send]', function ( e, button ) {
		var request = pending;
		button.disabled = true;
		part( 'status' ).textContent = text.waiting;
		window.wp.apiFetch( { path: api + '/ai/run', method: 'POST', data: request } ).then(
			function ( result ) {
				if ( request !== pending ) {
					return; // Another question was opened meanwhile.
				}
				part( 'status' ).textContent = result.truncated ? text.truncated : text.ready;
				part( 'result' ).hidden = false;
				$( '#erdo-craguard-ai-text' ).value = result.text;
				part( 'notice' ).textContent = result.notice;
				button.disabled = false;
			},
			function ( error ) {
				if ( request === pending ) {
					part( 'status' ).textContent = message( error );
					button.disabled = false;
				}
			}
		);
	} );

	/* ── Settings ─────────────────────────────────────────────────────── */

	on( 'click', '[data-erdo-craguard-patchstack]', function ( e, button ) {
		var out = $( '#erdo-craguard-patchstack-result' );
		button.disabled = true;
		out.textContent = text.working;
		window.wp
			.apiFetch( { path: api + '/patchstack-test', method: 'POST' } )
			.then( null, function ( error ) {
				return { message: message( error ) };
			} )
			.then( function ( result ) {
				button.disabled = false;
				out.textContent = result.message;
			} );
	} );
} )();
