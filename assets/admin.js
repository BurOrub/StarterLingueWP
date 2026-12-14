/* Finestra "duplicato o da zero" aperta dai pulsanti + (elenco delle pagine e riquadro Traduzioni). */
( function () {
	var dialog = document.getElementById( 'starter-tr-dialog' );

	if ( ! dialog ) {
		return;
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-starter-traduci]' );

		if ( button ) {
			var form = dialog.querySelector( 'form' );
			var title = dialog.querySelector( 'h2' );

			form.elements.post.value = button.getAttribute( 'data-starter-traduci' );
			form.elements.lang.value = button.getAttribute( 'data-lang' );
			form.elements._wpnonce.value = button.getAttribute( 'data-nonce' );
			form.elements.mode.value = 'copy';
			title.textContent = title.getAttribute( 'data-label' ).replace( '%1$s', button.getAttribute( 'data-title' ) ).replace( '%2$s', button.getAttribute( 'data-lang-name' ).toLowerCase() );
			dialog.showModal();
		} else if ( event.target === dialog || event.target.closest( '[data-starter-chiudi]' ) ) {
			dialog.close();
		}
	} );
}() );
