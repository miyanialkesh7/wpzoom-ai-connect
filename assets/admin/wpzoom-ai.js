/* WPZOOM AI Connect screen: old #links open their tab, remember the chosen AI, show its guide, copy buttons. */
( function () {
	var root = document.getElementById( 'wzai' );
	if ( ! root ) {
		return;
	}
	var l10n = window.wzaiL10n || { copied: 'Copied', copy: 'Copy' };
	var KEY = 'wzai-client';
	var CLIENTS = [ 'claude', 'chatgpt', 'other' ];

	// Links from before the tabs pointed at a section of one long page (#wzai-guide…): open the tab that holds it.
	var hash = window.location.hash.slice( 1 );
	if ( hash && ! document.getElementById( hash ) && l10n.tabs && l10n.tabs[ hash ] ) {
		window.location.replace( l10n.tabs[ hash ] );
		return;
	}

	function choose( client, remember ) {
		root.querySelectorAll( '.wzai-choice' ).forEach( function ( b ) {
			b.setAttribute( 'aria-pressed', b.getAttribute( 'data-client' ) === client ? 'true' : 'false' );
		} );
		root.querySelectorAll( '[data-guide]' ).forEach( function ( g ) {
			g.hidden = g.getAttribute( 'data-guide' ) !== client;
		} );
		var open = root.querySelector( '[data-open-ai]' );
		if ( open ) {
			var targets = { claude: [ 'https://claude.ai/new', 'Open Claude' ], chatgpt: [ 'https://chatgpt.com/', 'Open ChatGPT' ], other: [ l10n.guide_url || '#wzai-guide', 'Open your AI app' ] };
			var t = targets[ client ] || targets.claude;
			open.setAttribute( 'href', t[0] );
			open.textContent = ( window.wzaiL10n && window.wzaiL10n[ 'open_' + client ] ) || t[1];
			if ( 'other' === client ) { open.removeAttribute( 'target' ); } else { open.setAttribute( 'target', '_blank' ); }
		}
		if ( remember ) {
			try { window.localStorage.setItem( KEY, client ); } catch ( e ) { /* private mode */ }
		}
	}

	var saved = null;
	try { saved = window.localStorage.getItem( KEY ); } catch ( e ) { /* private mode */ }
	if ( saved && CLIENTS.indexOf( saved ) !== -1 ) {
		choose( saved, false );
	}
	root.querySelectorAll( '.wzai-choice' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () { choose( b.getAttribute( 'data-client' ), true ); } );
	} );

	function copyText( text ) {
		if ( navigator.clipboard && window.isSecureContext ) {
			return navigator.clipboard.writeText( text );
		}
		var ta = document.createElement( 'textarea' );
		ta.value = text;
		ta.setAttribute( 'readonly', '' );
		ta.style.position = 'fixed';
		ta.style.top = '-1000px';
		document.body.appendChild( ta );
		ta.select();
		try { document.execCommand( 'copy' ); } catch ( e ) { /* ignore */ }
		document.body.removeChild( ta );
		return Promise.resolve();
	}

	// "Share feedback": a modal with one question, sent through admin-ajax to WPZOOM's collector.
	var fb = document.getElementById( 'wzai-feedback' );
	if ( fb && l10n.feedback ) {
		var fbForm = fb.querySelector( '[data-wzai-feedback-form]' );
		var fbText = fb.querySelector( 'textarea' );
		var fbSend = fb.querySelector( '[data-wzai-feedback-send]' );
		var fbClose = fb.querySelector( '[data-wzai-feedback-close]' );
		var fbError = fb.querySelector( '.wzai-modal__error' );
		var fbDone = fb.querySelector( '.wzai-modal__done' );
		var fbOpener = null;
		var fbCancel = fbClose.textContent;
		var openFeedback = function () {
			fbOpener = document.activeElement;
			fb.hidden = false;
			fbText.focus();
		};
		var closeFeedback = function () {
			fb.hidden = true;
			if ( ! fbDone.hidden ) {
				// Ready for another message next time.
				fbForm.reset();
				fbForm.hidden = false;
				fbDone.hidden = true;
				fbSend.hidden = false;
				fbSend.disabled = true;
				fbClose.textContent = fbCancel;
			}
			if ( fbOpener ) {
				fbOpener.focus();
			}
		};
		root.querySelectorAll( '[data-wzai-feedback-open]' ).forEach( function ( b ) {
			b.addEventListener( 'click', openFeedback );
		} );
		fbClose.addEventListener( 'click', closeFeedback );
		fb.addEventListener( 'click', function ( event ) {
			if ( event.target === fb ) {
				closeFeedback();
			}
		} );
		document.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key && ! fb.hidden ) {
				closeFeedback();
			}
		} );
		fbText.addEventListener( 'input', function () {
			fbSend.disabled = ! fbText.value.trim();
		} );
		fbSend.addEventListener( 'click', function () {
			var data = new FormData( fbForm );
			data.append( 'action', 'wpzoom_ai_feedback' );
			data.append( 'nonce', l10n.feedback.nonce );
			fbSend.disabled = true;
			fbSend.textContent = l10n.feedback.sending;
			fbError.hidden = true;
			window.fetch( l10n.feedback.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data } ).then( function ( r ) {
				if ( r.ok ) {
					fbForm.hidden = true;
					fbDone.hidden = false;
					fbSend.hidden = true;
					fbClose.textContent = l10n.close || 'Close';
					fbClose.focus();
					return;
				}
				throw r.status;
			} ).catch( function ( status ) {
				fbError.textContent = 429 === status ? l10n.feedback.soon : l10n.feedback.failed;
				fbError.hidden = false;
				fbSend.disabled = false;
			} ).then( function () {
				fbSend.textContent = l10n.feedback.send;
			} );
		} );
	}

	// "Protected pages": find a page by its title, add it to the list, save the list.
	var protect = root.querySelector( '[data-wzai-protect]' );
	if ( protect && l10n.protect ) {
		var pList = protect.querySelector( '[data-wzai-protect-list]' );
		var pSearch = protect.querySelector( '[data-wzai-protect-search]' );
		var pFound = protect.querySelector( '[data-wzai-protect-found]' );
		var pNote = protect.querySelector( '[data-wzai-protect-note]' );
		var pTimer = 0;
		var pAsked = 0;
		var pLabel = function ( row ) {
			var label = document.createElement( 'span' );
			var title = document.createElement( 'strong' );
			var type = document.createElement( 'span' );
			title.textContent = row.title;
			type.textContent = row.type;
			type.className = 'wzai-muted';
			label.append( title, ' ', type );
			return label;
		};
		var pAdd = function ( row ) {
			if ( ! pList.querySelector( 'input[value="' + row.id + '"]' ) ) {
				var item = document.createElement( 'li' );
				var input = document.createElement( 'input' );
				var remove = document.createElement( 'button' );
				input.type = 'hidden';
				input.name = 'protected[]';
				input.value = row.id;
				remove.type = 'button';
				remove.className = 'wzai-btn wzai-btn--ghost wzai-btn--sm';
				remove.setAttribute( 'data-wzai-unprotect', '' );
				remove.textContent = l10n.protect.remove;
				item.append( input, pLabel( row ), remove );
				pList.append( item );
				pNote.hidden = false;
			}
			pFound.hidden = true;
			pSearch.value = '';
			pSearch.focus();
		};
		var pShow = function ( rows ) {
			pFound.textContent = '';
			rows.forEach( function ( row ) {
				var item = document.createElement( 'li' );
				var button = document.createElement( 'button' );
				button.type = 'button';
				button.append( pLabel( row ) );
				button.addEventListener( 'click', function () { pAdd( row ); } );
				item.append( button );
				pFound.append( item );
			} );
			if ( ! rows.length ) {
				var none = document.createElement( 'li' );
				none.textContent = l10n.protect.none;
				none.className = 'wzai-muted';
				pFound.append( none );
			}
			pFound.hidden = false;
		};
		pSearch.addEventListener( 'input', function () {
			var words = pSearch.value.trim();
			var mine = ++pAsked;
			window.clearTimeout( pTimer );
			if ( words.length < 2 ) {
				pFound.hidden = true;
				return;
			}
			pTimer = window.setTimeout( function () {
				var data = new FormData();
				data.append( 'action', 'wpzoom_ai_find_posts' );
				data.append( 'nonce', l10n.protect.nonce );
				data.append( 'words', words );
				window.fetch( l10n.protect.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data } )
					.then( function ( r ) { return r.json(); } )
					.then( function ( answer ) {
						if ( mine === pAsked && answer && answer.success ) {
							pShow( answer.data );
						}
					} )
					.catch( function () { /* the next key press tries again */ } );
			}, 250 );
		} );
		// Enter in the search box picks the first result instead of saving the form.
		pSearch.addEventListener( 'keydown', function ( event ) {
			if ( 'Enter' === event.key ) {
				event.preventDefault();
				var first = ! pFound.hidden && pFound.querySelector( 'button' );
				if ( first ) {
					first.click();
				}
			}
		} );
		pList.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( '[data-wzai-unprotect]' );
			if ( button ) {
				button.closest( 'li' ).remove();
				pNote.hidden = false;
			}
		} );
	}

	root.querySelectorAll( '[data-copy]' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			copyText( b.getAttribute( 'data-copy' ) ).then( function () {
				var isText = b.classList.contains( 'wzai-copy__btn' );
				var prompt = b.closest( '.wzai-prompt' );
				if ( isText ) {
					b.textContent = l10n.copied;
				}
				if ( prompt ) {
					prompt.classList.add( 'wzai-prompt--copied' );
				}
				window.setTimeout( function () {
					if ( isText ) {
						b.textContent = l10n.copy;
					}
					if ( prompt ) {
						prompt.classList.remove( 'wzai-prompt--copied' );
					}
				}, 1400 );
			} );
		} );
	} );
}() );
