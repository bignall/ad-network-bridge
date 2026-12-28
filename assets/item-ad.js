/* Ad Network Bridge: "Write with AI" for an item's ad text. Only fills the field; you save the item. */
( function () {
	const cfg = window.adnBridgeAd || {};
	const t = cfg.text || {};
	const box = document.querySelector( '.adn-bridge-ad' );
	const button = box && box.querySelector( '.adn-bridge-ad__write' );
	const field = document.getElementById( 'adn-bridge-text' );
	if ( ! button || ! field || ! window.wp || ! window.wp.apiFetch ) {
		return;
	}
	const status = box.querySelector( '.adn-bridge-ad__status' );
	const undo = box.querySelector( '.adn-bridge-ad__undo' );
	let before = null;

	function say( lines, kind ) {
		status.textContent = lines.filter( Boolean ).join( '\n' );
		status.className = 'adn-bridge-ad__status' + ( kind ? ' is-' + kind : '' );
	}

	function set( value ) {
		field.value = value;
		field.dispatchEvent( new Event( 'input', { bubbles: true } ) ); // Marks the tab as changed.
	}

	// What a field says now, or undefined when it isn't on this screen (the saved text is used then).
	function value( id ) {
		const editor = window.tinymce && window.tinymce.get( id );
		if ( editor && ! editor.isHidden() ) {
			return editor.getContent();
		}
		const el = document.getElementById( id );
		return el ? el.value : undefined;
	}

	button.addEventListener( 'click', async () => {
		const draft = document.getElementById( 'auto_draft' );
		if ( draft && '1' === draft.value ) {
			say( [ t.saveFirst ], 'error' );
			return;
		}
		button.disabled = true;
		undo.hidden = true;
		say( [ t.working ], 'busy' );
		try {
			const r = await window.wp.apiFetch( {
				path: cfg.path,
				method: 'POST',
				data: {
					item: cfg.item,
					title: value( 'title' ),
					description: value( 'excerpt' ),
					notes: value( 'content' ),
					review: value( 'bignall_rs_review' ),
					text: field.value,
				},
			} );
			before = field.value;
			set( r.text );
			undo.hidden = '' === before.trim();
			say( [ t.done, r.comment && t.note + ' ' + r.comment ], 'ok' );
		} catch ( e ) {
			say( [ t.failed + ' ' + ( ( e && e.message ) || '' ) ], 'error' );
		}
		button.disabled = false;
	} );

	undo.addEventListener( 'click', () => {
		set( before );
		undo.hidden = true;
		say( [ t.putBack ], 'ok' );
		field.focus();
	} );
} )();
