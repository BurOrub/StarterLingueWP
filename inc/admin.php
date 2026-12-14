<?php
/**
 * Pannello: bandierine nell'elenco delle pagine, riquadro "Traduzioni" nella pagina e scelta "duplicato o da zero".
 *
 * @package Starter_Lingue
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* Stato di una traduzione: 'missing', 'draft', 'outdated' (l'originale è cambiato) o 'ok'. */
function starter_lingue_status( $original_id, $lang ) {
	$rows = starter_lingue_rows( $original_id );

	if ( ! isset( $rows[ $lang ] ) ) {
		return 'missing';
	}

	if ( starter_lingue_pending( $rows[ $lang ] ) ) {
		return 'outdated';
	}

	return 'publish' === $rows[ $lang ]->post_status ? 'ok' : 'draft';
}

function starter_lingue_status_label( $status ) {
	$labels = array(
		'missing'  => __( 'Da tradurre', 'starter-lingue' ),
		'draft'    => __( 'In bozza', 'starter-lingue' ),
		'outdated' => __( 'Da aggiornare', 'starter-lingue' ),
		'ok'       => __( 'Tradotta', 'starter-lingue' ),
	);

	return $labels[ $status ];
}

/* Pulsante di una lingua: + crea, matita modifica, freccia = da aggiornare. */
function starter_lingue_button( $original_id, $lang ) {
	$status = starter_lingue_status( $original_id, $lang );
	$icons  = array(
		'missing'  => 'plus-alt2',
		'draft'    => 'edit',
		'outdated' => 'update',
		'ok'       => 'edit',
	);
	$label  = starter_lingue_name( $lang ) . ': ' . starter_lingue_status_label( $status );
	$icon   = '<span class="dashicons dashicons-' . $icons[ $status ] . '" aria-hidden="true"></span>';

	if ( 'missing' === $status ) {
		return sprintf(
			'<button type="button" class="starter-tr-btn is-missing" data-starter-traduci="%1$d" data-lang="%2$s" data-lang-name="%3$s" data-title="%4$s" data-nonce="%5$s" title="%6$s" aria-label="%6$s">%7$s</button>',
			$original_id,
			esc_attr( $lang ),
			esc_attr( starter_lingue_name( $lang ) ),
			esc_attr( get_the_title( $original_id ) ),
			esc_attr( wp_create_nonce( 'starter_lingue_' . $original_id . '_' . $lang ) ),
			esc_attr( $label ),
			$icon
		);
	}

	$rows = starter_lingue_rows( $original_id );

	return sprintf(
		'<a class="starter-tr-btn is-%1$s" href="%2$s" title="%3$s" aria-label="%3$s">%4$s</a>',
		esc_attr( $status ),
		esc_url( admin_url( 'post.php?post=' . (int) $rows[ $lang ]->translation_id . '&action=edit' ) ),
		esc_attr( $label ),
		$icon
	);
}

/* ------------------------------------------------------------------ Elenco delle pagine */

foreach ( starter_lingue_types() as $starter_lingue_type ) {
	add_filter(
		"manage_{$starter_lingue_type}_posts_columns",
		static function ( $columns ) {
			$head = '<span class="starter-tr-cell">';

			foreach ( starter_lingue_others() as $code ) {
				$head .= '<span class="starter-tr-head" title="' . esc_attr( starter_lingue_name( $code ) ) . '">' . starter_lingue_flag( $code ) . '<span class="screen-reader-text">' . esc_html( starter_lingue_name( $code ) ) . '</span></span>';
			}

			$out = array();

			foreach ( $columns as $key => $label ) {
				$out[ $key ] = $label;

				if ( 'title' === $key ) {
					$out['starter_lingue'] = $head . '</span>';
				}
			}

			return $out;
		},
		20
	);

	add_action(
		"manage_{$starter_lingue_type}_posts_custom_column",
		static function ( $column, $post_id ) {
			if ( 'starter_lingue' !== $column || ! current_user_can( 'edit_post', $post_id ) ) {
				return;
			}

			echo '<span class="starter-tr-cell">';
			foreach ( starter_lingue_others() as $code ) {
				echo starter_lingue_button( $post_id, $code ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</span>';
		},
		10,
		2
	);
}
unset( $starter_lingue_type );

/* ------------------------------------------------------------------ Riquadro nella pagina */

add_action(
	'add_meta_boxes',
	static function ( $type, $post ) {
		if ( 'starter_tr' === $type ) {
			add_meta_box( 'starter_lingue', __( 'Traduzione', 'starter-lingue' ), 'starter_lingue_box_translation', $type, 'side', 'high' );
		} elseif ( in_array( $type, starter_lingue_types(), true ) && $post instanceof WP_Post && 'auto-draft' !== $post->post_status ) {
			add_meta_box( 'starter_lingue', __( 'Traduzioni', 'starter-lingue' ), 'starter_lingue_box_original', $type, 'side', 'high' );
		}
	},
	10,
	2
);

function starter_lingue_box_rows( $original_id, $current ) {
	echo '<ul class="starter-tr-list">';

	if ( $current !== starter_lingue_default() ) {
		printf(
			'<li>%1$s <span>%2$s</span><small>%3$s</small><a class="starter-tr-btn is-ok" href="%4$s" aria-label="%5$s" title="%5$s"><span class="dashicons dashicons-edit" aria-hidden="true"></span></a></li>',
			starter_lingue_flag( starter_lingue_default() ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			esc_html( starter_lingue_name( starter_lingue_default() ) ),
			esc_html__( 'Originale', 'starter-lingue' ),
			esc_url( admin_url( 'post.php?post=' . (int) $original_id . '&action=edit' ) ),
			esc_attr__( 'Apri l\'originale', 'starter-lingue' )
		);
	}

	foreach ( starter_lingue_others() as $code ) {
		if ( $code === $current ) {
			continue;
		}

		printf(
			'<li>%1$s <span>%2$s</span><small>%3$s</small>%4$s</li>',
			starter_lingue_flag( $code ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			esc_html( starter_lingue_name( $code ) ),
			esc_html( starter_lingue_status_label( starter_lingue_status( $original_id, $code ) ) ),
			starter_lingue_button( $original_id, $code ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		);
	}

	echo '</ul>';
}

function starter_lingue_box_original( $post ) {
	starter_lingue_box_rows( $post->ID, starter_lingue_default() );
}

function starter_lingue_box_translation( $post ) {
	$row = starter_lingue_row_of( $post->ID );

	if ( ! $row ) {
		esc_html_e( 'Questa traduzione non è collegata a nessun contenuto.', 'starter-lingue' );

		return;
	}

	$original = (int) $row->original_id;

	printf(
		'<p class="starter-tr-now">%1$s <strong>%2$s</strong> — %3$s</p>',
		starter_lingue_flag( $row->lang ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		esc_html( starter_lingue_name( $row->lang ) ),
		esc_html( get_the_title( $original ) )
	);

	echo '<div class="starter-tr-sync" id="starter-tr-sync" aria-live="polite"></div>'; // Lo riempie assets/sync.js.

	if ( (int) get_option( 'page_on_front' ) !== $original ) {
		wp_nonce_field( 'starter_lingue_slug', 'starter_lingue_nonce' );
		printf(
			'<p><label for="starter-tr-slug">%1$s</label><input type="text" class="widefat" id="starter-tr-slug" name="starter_lingue_slug" value="%2$s" placeholder="%3$s"></p>',
			esc_html__( 'Indirizzo della pagina', 'starter-lingue' ),
			esc_attr( $row->slug_auto ? '' : $row->slug ),
			esc_attr__( 'Dal titolo, quando pubblichi', 'starter-lingue' )
		);
	}

	$url = starter_lingue_with(
		$row->lang,
		static function () use ( $original ) {
			return (int) get_option( 'page_on_front' ) === $original ? home_url( '/' ) : home_url( '/?p=' . $original . '&post_type=' . get_post_type( $original ) );
		}
	);

	if ( 'publish' === $post->post_status ) {
		$url   = starter_lingue_permalink( $original, $row->lang );
		$label = __( 'Vedi sul sito', 'starter-lingue' );
	} else {
		$url   = add_query_arg( 'starter_anteprima', 1, $url );
		$label = __( 'Anteprima (salva prima la bozza)', 'starter-lingue' );
	}

	printf( '<p><a class="button" href="%s" target="_blank" rel="noopener">%s</a></p>', esc_url( $url ), esc_html( $label ) );

	starter_lingue_box_rows( $original, $row->lang );
}

/* Indirizzo scritto a mano nel riquadro. */
add_action(
	'save_post_starter_tr',
	static function ( $post_id ) {
		if ( ! isset( $_POST['starter_lingue_nonce'], $_POST['starter_lingue_slug'] ) || ! wp_verify_nonce( sanitize_key( $_POST['starter_lingue_nonce'] ), 'starter_lingue_slug' ) || ! current_user_can( 'edit_post', $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		$slug = sanitize_title( wp_unslash( $_POST['starter_lingue_slug'] ) );
		$row  = starter_lingue_row_of( $post_id );

		if ( $row && '' !== $slug && $slug !== $row->slug ) {
			starter_lingue_set_slug( $post_id, $slug, false );
		}
	},
	20
);

/* ------------------------------------------------------------------ Azioni */

add_action(
	'admin_post_starter_lingue_create',
	static function () {
		$post_id = isset( $_POST['post'] ) ? absint( $_POST['post'] ) : 0;
		$lang    = isset( $_POST['lang'] ) ? sanitize_key( $_POST['lang'] ) : '';

		check_admin_referer( 'starter_lingue_' . $post_id . '_' . $lang );

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'Non puoi tradurre questo contenuto.', 'starter-lingue' ), 403 );
		}

		$id = starter_lingue_create( $post_id, $lang, ! isset( $_POST['mode'] ) || 'empty' !== $_POST['mode'] );

		if ( is_wp_error( $id ) ) {
			wp_die( esc_html( $id->get_error_message() ) );
		}

		wp_safe_redirect( admin_url( 'post.php?post=' . $id . '&action=edit' ) );
		exit;
	}
);

/* ------------------------------------------------------------------ Finestra e stile */

/* Editor di una traduzione: differenze con l'originale e immagine in evidenza ereditata. */
add_action(
	'enqueue_block_editor_assets',
	static function () {
		$post = get_post();
		$row  = $post && 'starter_tr' === $post->post_type ? starter_lingue_row_of( $post->ID ) : null;

		if ( ! $row ) {
			return;
		}

		$lang  = strtolower( starter_lingue_name( starter_lingue_default() ) );
		$thumb = (int) get_post_thumbnail_id( (int) $row->original_id );

		wp_enqueue_script( 'starter-lingue-sync', STARTER_LINGUE_URL . 'assets/sync.js', array( 'wp-api-fetch', 'wp-blocks', 'wp-core-data', 'wp-data', 'wp-editor', 'wp-element', 'wp-hooks', 'wp-notices' ), (string) filemtime( STARTER_LINGUE_DIR . 'assets/sync.js' ), true );
		wp_localize_script(
			'starter-lingue-sync',
			'starterLingueSync',
			array(
				'id'    => $post->ID,
				'meta'  => STARTER_LINGUE_BASE,
				'thumb' => $thumb ? (string) wp_get_attachment_image_url( $thumb, 'medium' ) : '',
				'text'  => array(
					/* translators: %s: lingua principale (es. italiano). */
					'intro'      => sprintf( __( 'La pagina in %s è cambiata', 'starter-lingue' ), $lang ),
					'sections'   => __( 'Sezioni', 'starter-lingue' ),
					'edits'      => __( 'Piccole modifiche', 'starter-lingue' ),
					'add'        => __( 'Nuova', 'starter-lingue' ),
					'remove'     => __( 'Tolta', 'starter-lingue' ),
					'move'       => __( 'Spostata', 'starter-lingue' ),
					'align'      => __( 'Pareggia le sezioni', 'starter-lingue' ),
					/* translators: %s: lingua principale. */
					'alignHelp'  => sprintf( __( 'Le sezioni nuove arrivano in %s: traducile, poi salva. I testi già tradotti non cambiano.', 'starter-lingue' ), $lang ),
					'aligned'    => __( 'Sezioni pareggiate. Controlla e salva; per tornare indietro usa Annulla.', 'starter-lingue' ),
					'before'     => __( 'Prima', 'starter-lingue' ),
					'after'      => __( 'Ora', 'starter-lingue' ),
					'empty'      => __( '(vuoto)', 'starter-lingue' ),
					'format'     => __( 'Stesso testo, cambia la formattazione', 'starter-lingue' ),
					'bring'      => __( 'Riporta', 'starter-lingue' ),
					/* translators: %s: lingua principale. */
					'bringHelp'  => sprintf( __( 'Mette nella traduzione il nuovo valore in %s', 'starter-lingue' ), $lang ),
					'byHand'     => __( 'Da riportare a mano: qui la traduzione è fatta diversamente.', 'starter-lingue' ),
					'archive'    => __( 'Archivia', 'starter-lingue' ),
					'archiveHelp' => __( 'Toglie l\'avviso senza cambiare la traduzione', 'starter-lingue' ),
					'archiveAll' => __( 'Archivia tutto', 'starter-lingue' ),
					'show'       => __( 'Vai alla sezione', 'starter-lingue' ),
					'retry'      => __( 'La pagina è cambiata nel frattempo: riprova.', 'starter-lingue' ),
					'save'       => __( 'Salva la pagina per confermare.', 'starter-lingue' ),
					/* translators: %s: lingua principale. */
					'thumb'      => sprintf( __( 'In uso: quella della pagina in %s. Se ne imposti un\'altra qui, vale solo per questa lingua.', 'starter-lingue' ), $lang ),
				),
			)
		);
	}
);

function starter_lingue_is_screen() {
	$screen = get_current_screen();

	return $screen && in_array( $screen->base, array( 'edit', 'post' ), true ) && ( 'starter_tr' === $screen->post_type || in_array( $screen->post_type, starter_lingue_types(), true ) );
}

add_action(
	'admin_enqueue_scripts',
	static function () {
		if ( ! starter_lingue_is_screen() ) {
			return;
		}

		wp_enqueue_style( 'starter-lingue', STARTER_LINGUE_URL . 'assets/admin.css', array( 'dashicons' ), (string) filemtime( STARTER_LINGUE_DIR . 'assets/admin.css' ) );
		wp_enqueue_script( 'starter-lingue', STARTER_LINGUE_URL . 'assets/admin.js', array(), (string) filemtime( STARTER_LINGUE_DIR . 'assets/admin.js' ), true );
		wp_add_inline_style( 'starter-lingue', '.fixed .column-starter_lingue{width:' . max( 60, 34 * count( starter_lingue_others() ) + 16 ) . 'px}' );
	}
);

add_action(
	'admin_footer',
	static function () {
		if ( ! starter_lingue_is_screen() ) {
			return;
		}
		?>
		<dialog class="starter-tr-dialog" id="starter-tr-dialog" aria-labelledby="starter-tr-dialog-title">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="starter_lingue_create">
				<input type="hidden" name="post" value="">
				<input type="hidden" name="lang" value="">
				<input type="hidden" name="_wpnonce" value="">
				<h2 id="starter-tr-dialog-title" data-label="<?php /* translators: 1: titolo della pagina, 2: lingua. */ esc_attr_e( 'Traduci «%1$s» in %2$s', 'starter-lingue' ); ?>"></h2>
				<label><input type="radio" name="mode" value="copy" checked> <span><strong><?php esc_html_e( 'Parti da un duplicato', 'starter-lingue' ); ?></strong> <em><?php esc_html_e( 'Consigliato', 'starter-lingue' ); ?></em><small><?php esc_html_e( 'Trovi già blocchi, foto e testi originali: devi solo tradurre.', 'starter-lingue' ); ?></small></span></label>
				<label><input type="radio" name="mode" value="empty"> <span><strong><?php esc_html_e( 'Parti da zero', 'starter-lingue' ); ?></strong><small><?php esc_html_e( 'Una pagina vuota, da costruire solo per questa lingua.', 'starter-lingue' ); ?></small></span></label>
				<p><button type="button" class="button" data-starter-chiudi><?php esc_html_e( 'Annulla', 'starter-lingue' ); ?></button> <button type="submit" class="button button-primary"><?php esc_html_e( 'Crea la traduzione', 'starter-lingue' ); ?></button></p>
			</form>
		</dialog>
		<?php
	}
);
