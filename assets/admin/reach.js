/**
 * WPZOOM AI Connect: the "Check my site" button, on the AI Connect screen and in the deactivation survey.
 * The answer comes ready as escaped HTML from this site's own admin-ajax.
 */
( function () {
	var cfg = window.wzaiReach;
	if ( ! cfg ) {
		return;
	}
	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-wzai-check]' );
		if ( ! button ) {
			return;
		}
		event.preventDefault();
		var box = button.closest( '[data-wzai-reach]' );
		var said = box.querySelector( '[data-wzai-said]' );
		var data = new FormData();
		data.append( 'action', 'wpzoom_ai_check_site' );
		data.append( 'nonce', cfg.nonce );
		button.disabled = true;
		button.textContent = cfg.checking;
		said.textContent = '';

		function done() {
			button.disabled = false;
			button.textContent = cfg.again;
		}
		window.fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data } )
			.then( function ( response ) { return response.json(); } )
			.then( function ( answer ) {
				if ( ! answer || ! answer.success ) {
					throw new Error( 'failed' );
				}
				said.innerHTML = answer.data.html;
				// The survey adds this to "I couldn't get it connected".
				box.setAttribute( 'data-wzai-result', answer.data.result );
				done();
			} )
			.catch( function () {
				said.textContent = cfg.failed;
				done();
			} );
	} );
}() );
