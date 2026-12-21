<?php
/**
 * Dove stanno le traduzioni.
 *
 * Ogni traduzione è un contenuto nascosto (tipo "starter_tr") con titolo, testo e blocchi nella sua lingua: si modifica con il normale
 * editor. La tabella {prefix}starter_lingue dice di quale originale è, in che lingua, con quale indirizzo. Prezzi, date, categorie e
 * collegamenti restano solo sull'originale.
 *
 * @package Starter_Lingue
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function starter_lingue_table() {
	global $wpdb;

	return $wpdb->prefix . 'starter_lingue';
}

function starter_lingue_install() {
	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	dbDelta(
		'CREATE TABLE ' . starter_lingue_table() . ' (
			translation_id bigint(20) unsigned NOT NULL,
			original_id bigint(20) unsigned NOT NULL,
			lang varchar(10) NOT NULL,
			slug varchar(200) NOT NULL DEFAULT \'\',
			slug_auto tinyint(1) NOT NULL DEFAULT 1,
			source_hash char(32) NOT NULL DEFAULT \'\',
			PRIMARY KEY  (translation_id),
			UNIQUE KEY original_lang (original_id,lang),
			KEY lang_slug (lang,slug(100))
		) ' . $wpdb->get_charset_collate() . ';'
	);

	if ( ! get_option( 'starter_lingue_db' ) ) {
		update_option( 'starter_lingue_db', 1 );
	}
}

add_action(
	'init',
	static function () {
		if ( ! get_option( 'starter_lingue_db' ) ) {
			starter_lingue_install();
		}

		register_post_type(
			'starter_tr',
			array(
				'labels'              => array(
					'name'          => __( 'Traduzioni', 'starter-lingue' ),
					'singular_name' => __( 'Traduzione', 'starter-lingue' ),
					'edit_item'     => __( 'Modifica traduzione', 'starter-lingue' ),
				),
				'public'              => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => false,
				'show_in_admin_bar'   => false,
				'show_in_rest'        => true,
				'rewrite'             => false,
				'query_var'           => false,
				'capability_type'     => 'page',
				'map_meta_cap'        => true,
				'capabilities'        => array( 'create_posts' => 'do_not_allow' ), // Una traduzione nasce solo dal suo originale.
				'supports'            => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions', 'author', 'custom-fields' ),
			)
		);
	},
	5
);

/* ------------------------------------------------------------------ Lettura */

/* Righe di traduzione di un originale: lingua => riga (translation_id, slug, status…). Si leggono una volta per richiesta. */
function starter_lingue_rows( $original_id, $reset = false ) {
	$rows = starter_lingue_prime( array( $original_id ), $reset );

	return $rows[ (int) $original_id ];
}

function starter_lingue_prime( array $ids, $reset = false ) {
	global $wpdb;
	static $cache = array();

	$ids = array_unique( array_map( 'intval', $ids ) );

	if ( $reset ) {
		$cache = array_diff_key( $cache, array_flip( $ids ) );
	}

	$missing = array_diff( $ids, array_keys( $cache ) );

	if ( $missing ) {
		foreach ( $missing as $id ) {
			$cache[ $id ] = array();
		}

		$found = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'SELECT t.*, p.post_status FROM ' . starter_lingue_table() . " t INNER JOIN {$wpdb->posts} p ON p.ID = t.translation_id WHERE t.original_id IN (" . implode( ',', $missing ) . ')' // phpcs:ignore WordPress.DB.PreparedSQL
		);

		foreach ( $found as $row ) {
			$cache[ (int) $row->original_id ][ $row->lang ] = $row;
		}
	}

	return $cache;
}

/* Riga a partire dalla traduzione (null se non è una traduzione). */
function starter_lingue_row_of( $translation_id ) {
	global $wpdb;

	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . starter_lingue_table() . ' WHERE translation_id = %d', $translation_id ) ); // phpcs:ignore WordPress.DB
}

/* Anteprima di una bozza: solo per chi può modificarla e solo se richiesta. */
function starter_lingue_previewing() {
	return isset( $_GET['starter_anteprima'] ) && did_action( 'init' ) && current_user_can( 'edit_pages' ); // phpcs:ignore WordPress.Security.NonceVerification
}

/* Traduzione visibile sul sito (pubblicata) in una lingua, oppure null. */
function starter_lingue_row( $original_id, $lang = null ) {
	$lang = $lang ? $lang : starter_lingue_current();
	$rows = starter_lingue_rows( $original_id );

	if ( ! isset( $rows[ $lang ] ) ) {
		return null;
	}

	$status = $rows[ $lang ]->post_status;

	return 'publish' === $status || ( 'trash' !== $status && starter_lingue_previewing() ) ? $rows[ $lang ] : null;
}

/* Il contenuto tradotto (WP_Post) nella lingua corrente, oppure null. */
function starter_lingue_post( $original_id, $lang = null ) {
	$row = starter_lingue_row( (int) $original_id, $lang );

	return $row ? get_post( (int) $row->translation_id ) : null;
}

/* Impronta dei testi dell'originale: se cambia, le traduzioni sono "da aggiornare". */
function starter_lingue_hash( $original_id ) {
	$post = get_post( $original_id );

	return $post ? md5( $post->post_title . "\n" . $post->post_excerpt . "\n" . $post->post_content ) : '';
}

/* ------------------------------------------------------------------ Scrittura */

/* Crea la traduzione in bozza: $copy = parte da una copia dell'originale, altrimenti vuota. */
function starter_lingue_create( $original_id, $lang, $copy ) {
	global $wpdb;

	$original = get_post( $original_id );

	if ( ! $original || ! in_array( $original->post_type, starter_lingue_types(), true ) || ! in_array( $lang, starter_lingue_others(), true ) ) {
		return new WP_Error( 'starter_lingue', __( 'Questo contenuto non si può tradurre.', 'starter-lingue' ) );
	}

	$rows = starter_lingue_rows( $original_id, true );

	if ( isset( $rows[ $lang ] ) ) {
		return (int) $rows[ $lang ]->translation_id; // C'è già: si apre quella.
	}

	// Fotografia dell'originale e sigle nei blocchi copiati: servono a riconoscere, più avanti, che cosa è cambiato (vedi sync.php).
	$base    = function_exists( 'starter_lingue_snapshot' ) ? starter_lingue_snapshot( $original ) : null;
	$content = $copy ? $original->post_content : '';

	if ( $copy && $base ) {
		$nodes = array();

		foreach ( $base['s'] as $section ) {
			$nodes[] = starter_lingue_set_key( $section['n'], $section['k'] );
		}
		$content = starter_lingue_join( $nodes );
	}

	add_filter( 'wp_insert_post_empty_content', '__return_false', 99 );
	$id = wp_insert_post(
		wp_slash(
			array(
				'post_type'    => 'starter_tr',
				'post_status'  => 'draft',
				'post_parent'  => $original->ID,
				'post_title'   => $copy ? $original->post_title : '',
				'post_content' => $content,
				'post_excerpt' => $copy ? $original->post_excerpt : '',
			)
		),
		true
	);
	remove_filter( 'wp_insert_post_empty_content', '__return_false', 99 );

	if ( is_wp_error( $id ) ) {
		return $id;
	}

	$done = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		starter_lingue_table(),
		array(
			'translation_id' => $id,
			'original_id'    => $original->ID,
			'lang'           => $lang,
			'slug'           => starter_lingue_unique_slug( $original->post_name, $id, $original->ID, $lang ),
			'slug_auto'      => 1,
			'source_hash'    => starter_lingue_hash( $original->ID ),
		)
	);

	if ( ! $done ) {
		wp_delete_post( $id, true );

		return new WP_Error( 'starter_lingue', __( 'Non è stato possibile creare la traduzione.', 'starter-lingue' ) );
	}

	if ( $base ) {
		starter_lingue_save_base( $id, $base );
	}

	$eyebrow = get_post_meta( $original->ID, 'starter_eyebrow', true );

	if ( $copy && $eyebrow ) {
		update_post_meta( $id, 'starter_eyebrow', wp_slash( $eyebrow ) );
	}

	starter_lingue_rows( $original->ID, true );
	do_action( 'starter_lingue_created', $id );

	return $id;
}

/* Indirizzo libero: nella stessa lingua due contenuti dello stesso tipo e con la stessa pagina madre non possono averlo uguale. */
function starter_lingue_unique_slug( $slug, $translation_id, $original_id, $lang ) {
	global $wpdb;

	$original = get_post( $original_id );
	$slug     = sanitize_title( $slug );
	$slug     = '' === $slug ? sanitize_title( $original->post_name ) : $slug;
	$base     = $slug;
	$n        = 2;

	while ( $wpdb->get_var( // phpcs:ignore WordPress.DB
		$wpdb->prepare(
			'SELECT t.translation_id FROM ' . starter_lingue_table() . " t INNER JOIN {$wpdb->posts} o ON o.ID = t.original_id WHERE t.lang = %s AND t.slug = %s AND t.translation_id <> %d AND o.post_type = %s AND o.post_parent = %d LIMIT 1", // phpcs:ignore WordPress.DB
			$lang,
			$slug,
			$translation_id,
			$original->post_type,
			$original->post_parent
		)
	) ) {
		$slug = $base . '-' . $n++;
	}

	return $slug;
}

/* Cambia l'indirizzo di una traduzione; quello vecchio, se era già online, continua a portare alla pagina. */
function starter_lingue_set_slug( $translation_id, $slug, $auto ) {
	global $wpdb;

	$row = starter_lingue_row_of( $translation_id );

	if ( ! $row ) {
		return;
	}

	$slug = starter_lingue_unique_slug( $slug, $translation_id, $row->original_id, $row->lang );

	if ( $slug !== $row->slug && ! $row->slug_auto && ! in_array( $row->slug, get_post_meta( $translation_id, '_starter_old_slug' ), true ) ) {
		add_post_meta( $translation_id, '_starter_old_slug', $row->slug );
	}

	delete_post_meta( $translation_id, '_starter_old_slug', $slug );

	$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		starter_lingue_table(),
		array(
			'slug'      => $slug,
			'slug_auto' => $auto ? 1 : 0,
		),
		array( 'translation_id' => $translation_id )
	);
	starter_lingue_rows( $row->original_id, true );
}

/* Finché la traduzione non è pubblicata l'indirizzo segue il titolo; alla pubblicazione si ferma. Poi si svuota la cache della pagina. */
add_action(
	'save_post_starter_tr',
	static function ( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		$row = starter_lingue_row_of( $post_id );

		if ( ! $row ) {
			return;
		}

		if ( $row->slug_auto ) {
			starter_lingue_set_slug( $post_id, $post->post_title, 'publish' !== $post->post_status );
		}

		starter_lingue_rows( $row->original_id, true );
		clean_post_cache( (int) $row->original_id );
		do_action( 'litespeed_purge_post', (int) $row->original_id ); // Tutte le lingue della pagina hanno l'etichetta dell'originale.
	},
	10,
	2
);

/* Eliminando un originale si eliminano le sue traduzioni; eliminando una traduzione si toglie la sua riga. */
add_action(
	'before_delete_post',
	static function ( $post_id, $post ) {
		global $wpdb;

		if ( 'starter_tr' === $post->post_type ) {
			$wpdb->delete( starter_lingue_table(), array( 'translation_id' => $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			starter_lingue_rows( $post->post_parent, true );
		} elseif ( in_array( $post->post_type, starter_lingue_types(), true ) ) {
			foreach ( starter_lingue_rows( $post_id, true ) as $row ) {
				wp_delete_post( (int) $row->translation_id, true );
			}
		}
	},
	10,
	2
);

/* API di WordPress: le traduzioni servono solo all'editor. Senza permessi non si leggono (l'originale potrebbe essere privato). */
add_filter(
	'rest_request_before_callbacks',
	static function ( $response, $handler, $request ) {
		if ( ! is_wp_error( $response ) && preg_match( '#^/wp/v2/starter_tr(/|$)#i', $request->get_route() ) && ! current_user_can( 'edit_pages' ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Non puoi leggere questo contenuto.', 'starter-lingue' ), array( 'status' => rest_authorization_required_code() ) );
		}

		return $response;
	},
	10,
	3
);
