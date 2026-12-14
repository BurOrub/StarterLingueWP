/* Editor di una traduzione: elenco di ciò che è cambiato nell'originale, "Pareggia le sezioni", "Riporta", "Archivia". Il confronto lo fa PHP (inc/sync.php). */
( function ( wp, config ) {
	if ( ! wp || ! wp.data || ! config ) {
		return;
	}

	var text = config.text;
	var editor = function () {
		return wp.data.select( 'core/editor' );
	};
	var busy = false;
	var ticket = 0;
	var lastBase = null;
	var changes = [];

	function base() {
		return ( editor().getEditedPostAttribute( 'meta' ) || {} )[ config.meta ] || '';
	}

	function ask( action, change ) {
		return wp.apiFetch( {
			path: '/starter-lingue/v1/confronto/' + config.id,
			method: 'POST',
			data: {
				action: action,
				change: change || '',
				base: base(),
				content: editor().getEditedPostContent(),
				title: editor().getEditedPostAttribute( 'title' ) || '',
				excerpt: editor().getEditedPostAttribute( 'excerpt' ) || '',
			},
		} );
	}

	function fail( error ) {
		wp.data.dispatch( 'core/notices' ).createErrorNotice( error && error.message ? error.message : String( error ), { id: 'starter-lingue', type: 'snackbar' } );
	}

	function look() {
		var mine = ++ticket;

		lastBase = base();
		ask( 'guarda' ).then(
			function ( answer ) {
				if ( mine === ticket && ! busy ) {
					changes = answer.changes;
					draw();
				}
			},
			function ( error ) {
				var box = document.getElementById( 'starter-tr-sync' );

				if ( box && mine === ticket ) {
					box.textContent = error && error.message ? error.message : '';
				}
			}
		);
	}

	/* Blocchi nuovi al posto dei vecchi: quelli rimasti uguali restano gli stessi, così l'editor non ridisegna tutta la pagina. */
	function blocksFrom( content ) {
		var old = wp.data.select( 'core/block-editor' ).getBlocks().map( function ( block ) {
			return { block: block, html: wp.blocks.serialize( [ block ] ) };
		} );

		return wp.blocks.parse( content ).map( function ( block ) {
			var html = wp.blocks.serialize( [ block ] );
			var found = old.findIndex( function ( item ) {
				return item.html === html;
			} );

			return found < 0 ? block : old.splice( found, 1 )[ 0 ].block;
		} );
	}

	function act( action, change ) {
		if ( busy ) {
			return;
		}

		busy = true;
		ticket++;
		draw();

		var before = editor().getEditedPostContent();

		ask( action, change ).then( function ( answer ) {
			if ( before !== editor().getEditedPostContent() ) {
				throw new Error( text.retry );
			}

			var edits = { meta: {} };

			edits.meta[ config.meta ] = answer.base;

			if ( 'pareggia' === action || 'riporta' === action ) {
				edits.title = answer.title;
				edits.excerpt = answer.excerpt;
				edits.blocks = blocksFrom( answer.content );
				edits.content = function ( record ) {
					return wp.blocks.serialize( record.blocks || [] );
				};
			}

			// Un'unica modifica: "Annulla" riporta insieme i blocchi e l'elenco degli avvisi.
			wp.data.dispatch( 'core' ).editEntityRecord( 'postType', 'starter_tr', config.id, edits );
			lastBase = answer.base;
			changes = answer.changes;
			wp.data.dispatch( 'core/notices' ).createSuccessNotice( 'pareggia' === action ? text.aligned : text.save, { id: 'starter-lingue', type: 'snackbar' } );
		} ).catch( fail ).then( function () {
			busy = false;
			draw();
		} );
	}

	/* ---------------------------------------------------------------- Disegno */

	function el( tag, attrs, children ) {
		var node = document.createElement( tag );

		Object.keys( attrs || {} ).forEach( function ( key ) {
			if ( 'click' === key ) {
				node.addEventListener( 'click', attrs.click );
			} else if ( attrs[ key ] !== null && attrs[ key ] !== undefined ) {
				node.setAttribute( key, attrs[ key ] );
			}
		} );
		[].concat( children || [] ).forEach( function ( child ) {
			if ( child ) {
				node.append( child );
			}
		} );

		return node;
	}

	function button( label, help, className, click ) {
		var node = el( 'button', { type: 'button', class: className, title: help, click: click }, label );

		node.disabled = busy;

		return node;
	}

	function goTo( at ) {
		var blocks = wp.data.select( 'core/block-editor' ).getBlocks();

		if ( blocks[ at ] ) {
			wp.data.dispatch( 'core/block-editor' ).selectBlock( blocks[ at ].clientId );
		}
	}

	function title( item ) {
		return null === item.at ? el( 'strong', {}, item.title ) : button( item.title, text.show, 'starter-tr-go', function () {
			goTo( item.at );
		} );
	}

	function archive( item ) {
		return button( text.archive, text.archiveHelp, 'button-link', function () {
			act( 'archivia', item.id );
		} );
	}

	function drawSection( item ) {
		return el( 'li', { class: 'is-' + item.type }, [ el( 'span', { class: 'starter-tr-tag' }, text[ item.type ] ), title( item ), el( 'span', { class: 'starter-tr-acts' }, archive( item ) ) ] );
	}

	function drawEdit( item ) {
		var same = item.before === item.after;

		return el( 'li', {}, [
			title( item ),
			el( 'span', { class: 'starter-tr-field' }, item.label ),
			same ? el( 'p', {}, text.format ) : null,
			same || ( ! item.before && ! item.after ) ? null : el( 'dl', {}, [ el( 'dt', {}, text.before ), el( 'dd', {}, item.before || text.empty ), el( 'dt', {}, text.after ), el( 'dd', {}, item.after || text.empty ) ] ),
			item.can ? null : el( 'p', {}, text.byHand ),
			el( 'span', { class: 'starter-tr-acts' }, [
				item.can ? button( text.bring, text.bringHelp, 'button button-small', function () {
					act( 'riporta', item.id );
				} ) : null,
				archive( item ),
			] ),
		] );
	}

	function draw() {
		var box = document.getElementById( 'starter-tr-sync' );

		if ( ! box ) {
			return;
		}

		box.replaceChildren();

		if ( ! changes.length ) {
			return;
		}

		var sections = changes.filter( function ( item ) {
			return 'edit' !== item.type;
		} );
		var edits = changes.filter( function ( item ) {
			return 'edit' === item.type;
		} );

		box.append( el( 'div', { class: 'starter-tr-warning' }, [
			el( 'p', { class: 'starter-tr-intro' }, text.intro ),
			sections.length ? el( 'h4', {}, text.sections ) : null,
			sections.length ? el( 'ul', {}, sections.map( drawSection ) ) : null,
			sections.length ? button( text.align, '', 'button button-primary', function () {
				act( 'pareggia' );
			} ) : null,
			sections.length ? el( 'p', { class: 'starter-tr-help' }, text.alignHelp ) : null,
			edits.length ? el( 'h4', {}, text.edits ) : null,
			edits.length ? el( 'ul', {}, edits.map( drawEdit ) ) : null,
			changes.length > 1 ? button( text.archiveAll, text.archiveHelp, 'button-link', function () {
				act( 'archivia-tutto' );
			} ) : null,
		] ) );
	}

	/* ---------------------------------------------------------------- Quando riguardare: all'apertura, dopo un salvataggio o un "Annulla", tornando su questa scheda */

	var ready = false;
	var saving = false;

	wp.data.subscribe( function () {
		if ( ! ready ) {
			if ( ! editor().getCurrentPostId() || ! document.getElementById( 'starter-tr-sync' ) ) {
				return;
			}
			ready = true;
			look();
			return;
		}

		var now = editor().isSavingPost() && ! editor().isAutosavingPost();
		var saved = saving && ! now;

		saving = now;

		if ( ! busy && ( saved || ( ! now && lastBase !== base() ) ) ) {
			look();
		}
	}, 'core' ); // Salvataggi, modifiche e "Annulla" passano tutti da qui.

	window.addEventListener( 'focus', function () {
		if ( ready && ! busy && ! saving ) {
			look();
		}
	} );

	/* ---------------------------------------------------------------- Immagine in evidenza ereditata dall'originale */

	if ( config.thumb ) {
		wp.hooks.addFilter( 'editor.PostFeaturedImage', 'starter-lingue/ereditata', function ( Original ) {
			return function ( props ) {
				var own = wp.data.useSelect( function ( select ) {
					return select( 'core/editor' ).getEditedPostAttribute( 'featured_media' );
				}, [] );

				return wp.element.createElement(
					wp.element.Fragment,
					null,
					own ? null : wp.element.createElement( 'div', { className: 'starter-tr-thumb' }, wp.element.createElement( 'img', { src: config.thumb, alt: '' } ), wp.element.createElement( 'p', null, text.thumb ) ),
					wp.element.createElement( Original, props )
				);
			};
		} );
	}
}( window.wp, window.starterLingueSync ) );
