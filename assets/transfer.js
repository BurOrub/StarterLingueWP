/* Personalizza → Opzioni → Traduzioni: esporta e importa. Prima si prova (conta soltanto), poi si conferma. */
( function () {
	const cfg = window.starterLingueTransfer;

	// L'anteprima è una pagina del sito e non conosce questo controllo: senza questa riga Personalizza lo nasconderebbe.
	wp.customize.control( 'starter_lingue_transfer', ( control ) => {
		control.active.validate = () => true;
		control.active.set( true );
	} );

	document.addEventListener( 'click', ( e ) => {
		const link = e.target.closest( '.starter-lingue-io [data-esporta]' );

		if ( link ) {
			// Nuova scheda: la finestra di Personalizza, con le modifiche non salvate, resta dov'è.
			e.preventDefault();
			const todo = link.closest( '.starter-lingue-io' ).querySelector( '[data-mancanti]' ).checked;
			window.open( link.href + ( todo ? '&mancanti=1' : '' ), '_blank', 'noopener' );
		}
	}, true );

	const send = async ( box, confirm ) => {
		const file = box.querySelector( '[data-file]' );
		const say = box.querySelector( '[data-esito]' );
		const go = box.querySelector( '[data-conferma]' );
		const body = new FormData();

		go.hidden = true;

		if ( ! file.files[ 0 ] ) {
			say.textContent = '';
			return;
		}

		body.append( 'action', 'starter_lingue_importa' );
		body.append( '_ajax_nonce', cfg.nonce );
		body.append( 'file', file.files[ 0 ] );

		if ( confirm ) {
			body.append( 'conferma', '1' );
		}

		say.style.color = '';
		say.textContent = confirm ? cfg.importo : cfg.attesa;
		file.disabled = true;

		try {
			const answer = await ( await fetch( cfg.url, { method: 'POST', body, credentials: 'same-origin' } ) ).json();

			say.textContent = answer.success ? answer.data.testo : answer.data;
			say.style.color = answer.success ? '' : '#b32d2e';
			go.hidden = confirm || ! answer.success || ! answer.data.testi;

			if ( confirm && answer.success ) {
				file.value = '';
				window.wp.customize.previewer.refresh();
			}
		} catch ( x ) {
			say.textContent = cfg.errore;
			say.style.color = '#b32d2e';
		}

		file.disabled = false;
	};

	document.addEventListener( 'change', ( e ) => {
		if ( e.target.matches( '.starter-lingue-io [data-file]' ) ) {
			send( e.target.closest( '.starter-lingue-io' ), false );
		}
	} );
	document.addEventListener( 'click', ( e ) => {
		if ( e.target.matches( '.starter-lingue-io [data-conferma]' ) ) {
			send( e.target.closest( '.starter-lingue-io' ), true );
		}
	} );
}() );
