<?php
/**
 * Contenuti nella lingua corrente: testi, campi, menu, elenchi e ricerca. Più i collegamenti con il tema e con Starter Live.
 *
 * @package Starter_Lingue
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ------------------------------------------------------------------ Testi */

function starter_lingue_apply( $post ) {
	if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, starter_lingue_types(), true ) ) {
		return $post;
	}

	$translation = starter_lingue_post( $post->ID );

	if ( $translation ) {
		$post->post_title   = $translation->post_title;
		$post->post_content = $translation->post_content;
		$post->post_excerpt = $translation->post_excerpt;
	}

	return $post;
}

add_filter(
	'the_posts',
	static function ( $posts ) {
		if ( ! starter_lingue_is_foreign() || ! $posts || ! is_array( $posts ) ) {
			return $posts;
		}

		starter_lingue_prime( wp_list_pluck( $posts, 'ID' ) );

		return array_map( 'starter_lingue_apply', $posts );
	},
	5
);

/* La pagina richiesta (WordPress ne tiene una copia a parte). */
add_action(
	'wp',
	static function () {
		global $wp_query;

		if ( starter_lingue_is_foreign() && get_queried_object() instanceof WP_Post ) {
			starter_lingue_apply( $wp_query->queried_object );
		}
	},
	0
);

add_filter(
	'the_title',
	static function ( $title, $id = 0 ) {
		$translation = $id && starter_lingue_is_foreign() ? starter_lingue_post( (int) $id ) : null;

		return $translation ? $translation->post_title : $title;
	},
	5,
	2
);

/* Riassunto: quello della traduzione, oppure ricavato dal suo testo. */
add_filter(
	'get_the_excerpt',
	static function ( $excerpt, $post = null ) {
		$translation = $post instanceof WP_Post && starter_lingue_is_foreign() && in_array( $post->post_type, starter_lingue_types(), true ) ? starter_lingue_post( $post->ID ) : null;

		if ( ! $translation ) {
			return $excerpt;
		}

		starter_lingue_apply( $post );

		return $translation->post_excerpt;
	},
	5,
	2
);

/* get_post_field(): il tema legge da qui i testi delle pagine Blog, Shop… e Starter Live la data di modifica. */
foreach ( array( 'post_title', 'post_content', 'post_excerpt', 'post_modified_gmt' ) as $starter_lingue_field ) {
	add_filter(
		$starter_lingue_field,
		static function ( $value, $id = 0, $context = 'display' ) use ( $starter_lingue_field ) {
			$translation = $id && 'display' === $context && starter_lingue_is_foreign() ? starter_lingue_post( (int) $id ) : null;

			return $translation ? $translation->$starter_lingue_field : $value;
		},
		5,
		3
	);
}
unset( $starter_lingue_field );

/* Campi extra e immagine in evidenza: se la traduzione ha i suoi valgono quelli, altrimenti restano gli originali. */
add_filter(
	'get_post_metadata',
	static function ( $value, $id, $key, $single ) {
		if ( null !== $value || ! $key || ! starter_lingue_is_foreign() || ! in_array( $key, starter_lingue_meta_keys(), true ) ) {
			return $value;
		}

		$row = starter_lingue_row( $id );
		$own = $row ? get_post_meta( (int) $row->translation_id, $key, true ) : '';

		return '' === $own || null === $own ? $value : array( $own );
	},
	10,
	4
);

/* ------------------------------------------------------------------ Link dentro i testi */

function starter_lingue_localize_links( $html ) {
	if ( ! starter_lingue_is_foreign() || ! is_string( $html ) || false === strpos( $html, '<a' ) ) {
		return $html;
	}

	return preg_replace_callback(
		'#(<a\b[^>]*?\shref=)(["\'])([^"\']+)\2#i',
		static function ( $m ) {
			$url = starter_lingue_localize_url( html_entity_decode( $m[3], ENT_QUOTES, 'UTF-8' ) );

			return $m[1] . $m[2] . esc_url( $url ) . $m[2];
		},
		$html
	);
}
add_filter( 'the_content', 'starter_lingue_localize_links', 99 );

/* ------------------------------------------------------------------ Menu */

add_filter(
	'wp_nav_menu_objects',
	static function ( $items ) {
		if ( ! starter_lingue_is_foreign() ) {
			return $items;
		}

		$hidden = array();
		$groups = array(); // Voci "#": servono solo ad aprire un sottomenu.

		foreach ( $items as $item ) {
			if ( 'post_type' !== $item->type ) {
				$item->title = starter_lingue_text_or( 'menu_' . $item->ID, $item->title );
			}

			if ( 'post_type' === $item->type && in_array( $item->object, starter_lingue_content_types(), true ) ) {
				$translation = starter_lingue_post( (int) $item->object_id );

				if ( $translation ) {
					$own         = '' !== $item->post_title ? starter_lingue_text( 'menu_' . $item->ID, $item->title ) : null; // Etichetta diversa dal titolo della pagina.
					$item->title = null !== $own ? $own : $translation->post_title;
					$item->url   = get_permalink( (int) $item->object_id );
				} else {
					$hidden[ (int) $item->ID ] = true;
				}
			} elseif ( 'taxonomy' === $item->type && in_array( $item->object, starter_lingue_archive_taxonomies(), true ) ) {
				$url = starter_lingue_term_url( $item->object_id, $item->object, starter_lingue_current() );

				if ( '' === $url ) {
					$hidden[ (int) $item->ID ] = true;
				} else {
					$item->url = $url;
				}
			} elseif ( 'custom' === $item->type && '#' === trim( $item->url ) ) {
				$groups[ (int) $item->ID ] = true;
			} elseif ( 'custom' === $item->type && starter_lingue_is_internal( $item->url ) ) {
				$url = starter_lingue_localize_url( $item->url );

				if ( $url === $item->url && 0 !== strpos( (string) wp_parse_url( $url, PHP_URL_PATH ), starter_lingue_base() . '/' . starter_lingue_current() . '/' ) ) {
					$hidden[ (int) $item->ID ] = true; // Porta a qualcosa che in questa lingua non c'è ancora.
				}

				$item->url = $url;
			}
		}

		// Una voce nascosta nasconde il suo sottomenu; una voce "#" rimasta senza sottomenu non serve più. Si ripete finché non cambia niente.
		do {
			$before  = count( $hidden );
			$parents = array();

			foreach ( $items as $item ) {
				if ( isset( $hidden[ (int) $item->menu_item_parent ] ) ) {
					$hidden[ (int) $item->ID ] = true;
				} elseif ( ! isset( $hidden[ (int) $item->ID ] ) ) {
					$parents[ (int) $item->menu_item_parent ] = true;
				}
			}

			$hidden += array_diff_key( $groups, $parents );
		} while ( count( $hidden ) > $before );

		$items = array_filter(
			$items,
			static function ( $item ) use ( $hidden ) {
				return ! isset( $hidden[ (int) $item->ID ] );
			}
		);

		return $items;
	},
	5
);

/* ------------------------------------------------------------------ Elenchi e ricerca: solo contenuti tradotti */

add_filter(
	'posts_where',
	static function ( $where, $query ) {
		global $wpdb;

		// La pagina singola richiesta passa sempre: se non è tradotta si va alla versione principale.
		if ( ! starter_lingue_is_foreign() || ( $query->is_main_query() && $query->is_singular() ) ) {
			return $where;
		}

		$types = "'" . implode( "','", array_map( 'esc_sql', starter_lingue_content_types() ) ) . "'";

		return $where . $wpdb->prepare(
			" AND ( {$wpdb->posts}.post_type NOT IN ($types) OR {$wpdb->posts}.ID IN ( SELECT sl.original_id FROM " . starter_lingue_table() . " sl INNER JOIN {$wpdb->posts} slp ON slp.ID = sl.translation_id WHERE sl.lang = %s AND slp.post_status = 'publish' ) )", // phpcs:ignore WordPress.DB
			starter_lingue_current()
		);
	},
	10,
	2
);

/* La ricerca guarda i testi tradotti, non gli originali. */
add_filter(
	'posts_search',
	static function ( $search, $query ) {
		global $wpdb;

		if ( ! $search || ! starter_lingue_is_foreign() || $query->get( 'search_columns' ) ) {
			return $search;
		}

		$where = '';

		foreach ( (array) $query->get( 'search_terms' ) as $term ) {
			$like   = '%' . $wpdb->esc_like( $term ) . '%';
			$where .= $wpdb->prepare( ' AND ( slq.post_title LIKE %s OR slq.post_excerpt LIKE %s OR slq.post_content LIKE %s )', $like, $like, $like );
		}

		return $where ? $wpdb->prepare(
			" AND {$wpdb->posts}.ID IN ( SELECT slt.original_id FROM " . starter_lingue_table() . " slt INNER JOIN {$wpdb->posts} slq ON slq.ID = slt.translation_id WHERE slt.lang = %s AND slq.post_status = 'publish'", // phpcs:ignore WordPress.DB
			starter_lingue_current()
		) . $where . ' ) ' . ( is_user_logged_in() ? '' : " AND ( {$wpdb->posts}.post_password = '' ) " ) : $search; // Come fa WordPress: i contenuti con password non si trovano.
	},
	10,
	2
);

/* Ricerca in tempo reale del tema: l'indirizzo porta con sé la lingua. */
add_filter(
	'rest_url',
	static function ( $url, $path ) {
		if ( ! starter_lingue_is_foreign() ) {
			return $url;
		}

		if ( 'starter/v1/search' === trim( $path, '/' ) || 'starter-live/v1/save' === trim( $path, '/' ) ) {
			$url = add_query_arg( 'lingua', starter_lingue_current(), $url );
		}

		return $url;
	},
	10,
	2
);

/* ------------------------------------------------------------------ Briciole di pane */

/* Pagine madri non tradotte: fuori dal percorso (filtro del tema). */
add_filter(
	'starter_breadcrumb_ancestors',
	static function ( $ids ) {
		return starter_lingue_is_foreign() ? array_values( array_filter( (array) $ids, 'starter_lingue_row' ) ) : $ids;
	}
);

/* ------------------------------------------------------------------ Agganci che il tema usa già (gli stessi nomi di WPML) */

add_filter( 'wpml_default_language', 'starter_lingue_default', 10, 0 );
add_filter(
	'wpml_current_language',
	static function () {
		return starter_lingue_current();
	},
	10,
	0
);
add_filter(
	'wpml_permalink',
	static function ( $url, $lang = null ) {
		return starter_lingue_localize_url( $url, $lang );
	},
	10,
	2
);
add_filter(
	'wpml_object_id',
	static function ( $id, $type = 'post', $return_original = false, $lang = null ) {
		$lang = $lang ? $lang : starter_lingue_current();

		// L'ID è lo stesso in tutte le lingue: conta solo se la traduzione c'è.
		if ( $return_original || starter_lingue_default() === $lang ) {
			return $id;
		}

		if ( 'attachment' === $type || ( in_array( $type, starter_lingue_content_types(), true ) && ! starter_lingue_row( $id, $lang ) ) ) {
			return null;
		}

		return $id;
	},
	10,
	4
);
add_action(
	'wpml_switch_language',
	static function ( $lang = null ) {
		starter_lingue_current( $lang ? $lang : starter_lingue_default() );
	}
);

/* Selettore di lingua dell'header (filtro del tema). */
add_filter(
	'starter_languages',
	static function () {
		$page = 'page' === starter_lingue_setting( 'switcher' );
		$list = array();

		foreach ( starter_lingue_all() as $code ) {
			$url = $page ? starter_lingue_page_url( $code ) : '';
			$url = '' !== $url ? $url : starter_lingue_home( $code );

			if ( '' === $url ) {
				continue; // Né questa pagina né la home sono tradotte: la lingua non è ancora pronta.
			}

			$list[] = array(
				'code'   => $code,
				'name'   => starter_lingue_name( $code, 'native' ),
				'active' => starter_lingue_current() === $code,
				'url'    => $url,
			);
		}

		return $list;
	}
);

/* ------------------------------------------------------------------ Starter Live */

/* Salvataggio da una pagina in un'altra lingua: le modifiche vanno alla traduzione, mai all'originale. */
add_filter(
	'rest_request_before_callbacks',
	static function ( $response, $handler, $request ) {
		if ( is_wp_error( $response ) || '/starter-live/v1/save' !== strtolower( $request->get_route() ) ) {
			return $response;
		}

		$lang = sanitize_key( (string) $request->get_param( 'lingua' ) );

		if ( '' === $lang ) {
			return $response;
		}

		if ( ! in_array( $lang, starter_lingue_others(), true ) ) {
			return new WP_Error( 'starter_lingue', __( 'Lingua non valida.', 'starter-lingue' ), array( 'status' => 400 ) );
		}

		$changes = array(); // Blocchi e testi della pagina: li salva Starter Live, sulla traduzione.
		$own     = array(); // Campi della scheda e categorie: si salvano qui.
		$revs    = array();
		$saved   = 0;

		foreach ( (array) $request->get_param( 'changes' ) as $change ) {
			if ( ! is_array( $change ) ) {
				continue;
			}

			$src    = $change['src'] ?? '';
			$rows   = ! empty( $change['post'] ) ? starter_lingue_rows( (int) $change['post'] ) : array();
			$is_own = in_array( $src, array( 'term', 'termmeta', 'metapost' ), true );
			$tr     = isset( $rows[ $lang ] ) ? (int) $rows[ $lang ]->translation_id : 0;

			// Foto del prodotto e altri dati comuni: meglio fermarsi che cambiare l'originale.
			if ( ( ! $tr && ! $is_own ) || 'product_images' === $src ) {
				return new WP_Error( 'starter_lingue', __( 'Questo dato è uguale in tutte le lingue: modificalo dalla pagina nella lingua principale.', 'starter-lingue' ), array( 'status' => 400 ) );
			}

			if ( $tr ) {
				$revs[ $tr ] = get_post( $tr )->post_modified_gmt;

				if ( $is_own && ! empty( $change['rev'] ) && $change['rev'] !== $revs[ $tr ] ) {
					return new WP_Error( 'starter_lingue', __( 'La traduzione è stata modificata da qualcun altro mentre la modificavi: ricarica la pagina e rifai le modifiche.', 'starter-lingue' ), array( 'status' => 409 ) );
				}
			}

			if ( $is_own ) {
				$own[] = $change;
			} else {
				$change['post'] = $tr;
				$changes[]      = $change;
			}
		}

		// I testi di partenza si leggono dall'originale, quindi nella lingua principale.
		$page = starter_lingue_current();
		starter_lingue_current( starter_lingue_default() );

		foreach ( $own as $change ) {
			$result = starter_lingue_live_change( $change, $lang );

			if ( is_wp_error( $result ) ) {
				starter_lingue_current( $page );

				return $result;
			}

			$saved += $result;
		}

		starter_lingue_current( $page );

		// Salvare i campi ha cambiato la data della traduzione: per il resto delle modifiche vale quella nuova.
		foreach ( $changes as $i => $change ) {
			if ( ! empty( $change['rev'] ) && $change['rev'] === $revs[ $change['post'] ] ) {
				$changes[ $i ]['rev'] = get_post( $change['post'] )->post_modified_gmt;
			}
		}

		if ( ! $changes && $saved ) {
			// Tutto già salvato nella traduzione: Starter Live non deve ripetere il salvataggio, finirebbe nell'originale. Restituire qui una risposta
			// non basta a fermarlo, si fa con il filtro seguente.
			add_filter(
				'rest_dispatch_request',
				static function ( $result, $current ) use ( $request, $saved ) {
					return $current === $request ? array(
						'saved'  => $saved,
						'errors' => array(),
					) : $result;
				},
				10,
				2
			);

			return $response;
		}

		$request->set_param( 'changes', $changes );

		return $response;
	},
	10,
	3
);

/* "Modifica pagina" nella barra in alto: apre la traduzione che si sta guardando. */
add_filter(
	'get_edit_post_link',
	static function ( $link, $id ) {
		$row = starter_lingue_is_foreign() ? starter_lingue_row( (int) $id ) : null;

		return $row ? admin_url( 'post.php?post=' . (int) $row->translation_id . '&action=edit' ) : $link;
	},
	10,
	2
);
