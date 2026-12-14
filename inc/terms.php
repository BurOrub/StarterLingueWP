<?php
/**
 * Categorie, tag, zone, colori… nelle altre lingue.
 *
 * Il termine resta uno solo (stesso ID e stesso slug: filtri e regole del tema continuano a funzionare). Nome, descrizione e campi
 * tradotti stanno nella memoria dei testi (texts.php) con il nome "term_{id}_{campo}"; l'indirizzo tradotto nel campo del termine
 * "_starter_slug_{lingua}". Si scrivono nella schermata del termine oppure in Aspetto → Testi tradotti.
 *
 * @package Starter_Lingue
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* Tassonomie traducibili: quelle dei contenuti traducibili, tranne quelle che servono solo al funzionamento interno. */
function starter_lingue_taxonomies() {
	static $list = null;

	if ( null === $list || ! did_action( 'wp_loaded' ) ) {
		$skip = array( 'evidenza', 'post_format', 'product_type', 'product_visibility', 'pos_product_visibility', 'product_shipping_class' );
		$list = (array) apply_filters( 'starter_lingue_taxonomies', array_values( array_diff( get_object_taxonomies( starter_lingue_content_types() ), $skip ) ) );
	}

	return $list;
}

/* Quelle con una pagina propria sul sito (es. /category/notizie/). */
function starter_lingue_archive_taxonomies() {
	return array_values( array_filter( starter_lingue_taxonomies(), 'is_taxonomy_viewable' ) );
}

/* Campi testuali di un termine: chiave => etichetta. Il nome dei consulenti è il nome di una persona: non si traduce. */
function starter_lingue_term_fields( $taxonomy ) {
	$fields = array(
		'name'            => __( 'Nome', 'starter-lingue' ),
		'description'     => __( 'Descrizione', 'starter-lingue' ),
		'starter_eyebrow' => __( 'Occhiello', 'starter-lingue' ),
	);

	if ( 'consulente' === $taxonomy ) {
		$fields = array( 'ruolo' => __( 'Ruolo', 'starter-lingue' ) );
	}

	if ( defined( 'WPSEO_VERSION' ) && in_array( $taxonomy, starter_lingue_archive_taxonomies(), true ) ) {
		$fields += array(
			'seo_title' => __( 'Titolo SEO', 'starter-lingue' ),
			'seo_desc'  => __( 'Meta description', 'starter-lingue' ),
		);
	}

	return (array) apply_filters( 'starter_lingue_term_fields', $fields, $taxonomy );
}

/* Testo originale di un campo del termine. */
function starter_lingue_term_source( $term, $field ) {
	if ( 'name' === $field || 'description' === $field ) {
		return starter_lingue_text_norm( wp_specialchars_decode( $term->$field, ENT_QUOTES ) );
	}

	if ( 0 === strpos( $field, 'seo_' ) ) {
		$yoast = get_option( 'wpseo_taxonomy_meta' );
		$key   = 'seo_title' === $field ? 'wpseo_title' : 'wpseo_desc';

		return isset( $yoast[ $term->taxonomy ][ $term->term_id ][ $key ] ) ? starter_lingue_text_norm( $yoast[ $term->taxonomy ][ $term->term_id ][ $key ] ) : '';
	}

	return starter_lingue_text_norm( get_term_meta( $term->term_id, $field, true ) );
}

function starter_lingue_term_slug_key( $lang ) {
	return '_starter_slug_' . $lang;
}

/* ------------------------------------------------------------------ Sul sito */

add_filter(
	'get_term',
	static function ( $term, $taxonomy ) {
		if ( ! starter_lingue_is_foreign() || ! $term instanceof WP_Term || ! in_array( $taxonomy, starter_lingue_taxonomies(), true ) ) {
			return $term;
		}

		if ( 'consulente' !== $taxonomy ) {
			$source     = starter_lingue_text_norm( wp_specialchars_decode( $term->name, ENT_QUOTES ) );
			$name       = starter_lingue_text_or( 'term_' . $term->term_id . '_name', $source );
			$term->name = $name !== $source ? esc_html( $name ) : $term->name;

			if ( '' !== trim( (string) $term->description ) ) {
				$own               = starter_lingue_text( 'term_' . $term->term_id . '_description', wp_specialchars_decode( $term->description, ENT_QUOTES ) );
				$term->description = null !== $own ? $own : $term->description;
			}
		}

		$term->count = starter_lingue_term_count( $term->term_id, $taxonomy );

		return $term;
	},
	5,
	2
);

add_filter(
	'get_term_metadata',
	static function ( $value, $id, $key, $single ) {
		static $busy = false;

		if ( $busy || null !== $value || ! in_array( $key, array( '', 'ruolo', 'starter_eyebrow' ), true ) || ! starter_lingue_is_foreign() ) {
			return $value;
		}

		$busy = true;
		$all  = get_term_meta( $id );
		$busy = false;

		foreach ( array( 'ruolo', 'starter_eyebrow' ) as $field ) {
			if ( ! empty( $all[ $field ][0] ) ) {
				$all[ $field ] = array( starter_lingue_text_or( 'term_' . $id . '_' . $field, $all[ $field ][0] ) );
			}
		}

		if ( '' === $key ) {
			return $single ? array( $all ) : $all;
		}

		return isset( $all[ $key ] ) ? $all[ $key ] : $value;
	},
	10,
	4
);

/* Quanti contenuti tradotti ha ogni termine: [ termine => numero ]. $deep = compresi quelli delle sottocategorie. */
function starter_lingue_term_counts( $taxonomy, $lang, $deep ) {
	global $wpdb;
	static $cache = array();

	$key = $taxonomy . ' ' . $lang;

	if ( ! isset( $cache[ $key ] ) ) {
		$objects = array();
		$parents = array();

		foreach ( $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT tt.term_id, tt.parent, tr.object_id FROM {$wpdb->term_taxonomy} tt
				LEFT JOIN ( {$wpdb->term_relationships} tr
					INNER JOIN " . starter_lingue_table() . " sl ON sl.original_id = tr.object_id AND sl.lang = %s
					INNER JOIN {$wpdb->posts} slp ON slp.ID = sl.translation_id AND slp.post_status = 'publish'
					INNER JOIN {$wpdb->posts} o ON o.ID = tr.object_id AND o.post_status = 'publish'
				) ON tr.term_taxonomy_id = tt.term_taxonomy_id
				WHERE tt.taxonomy = %s", // phpcs:ignore WordPress.DB
				$lang,
				$taxonomy
			)
		) as $row ) {
			$id             = (int) $row->term_id;
			$parents[ $id ] = (int) $row->parent;
			$objects       += array( $id => array() );

			if ( $row->object_id ) {
				$objects[ $id ][ $row->object_id ] = true;
			}
		}

		$all = $objects;

		foreach ( $objects as $id => $list ) {
			$seen = array( $id => true );

			for ( $up = $parents[ $id ]; $up && isset( $all[ $up ] ) && ! isset( $seen[ $up ] ); $up = $parents[ $up ] ) {
				$all[ $up ]  += $list;
				$seen[ $up ]  = true;
			}
		}

		$cache[ $key ] = array( array_map( 'count', $objects ), array_map( 'count', $all ) );
	}

	return $cache[ $key ][ $deep ? 1 : 0 ];
}

/* Numero da mostrare accanto a un termine: WooCommerce conta anche le sottocategorie, WordPress no. */
function starter_lingue_term_count( $term_id, $taxonomy, $lang = null, $deep = null ) {
	$counts = starter_lingue_term_counts( $taxonomy, $lang ? $lang : starter_lingue_current(), null === $deep ? 'product_cat' === $taxonomy : $deep );

	return isset( $counts[ (int) $term_id ] ) ? $counts[ (int) $term_id ] : 0;
}

/* Elenchi di termini: "nascondi i vuoti" vale per i contenuti di questa lingua. Dopo WooCommerce, che a 10 rimette i suoi conteggi. */
add_filter(
	'get_terms',
	static function ( $terms, $taxonomies, $args ) {
		if ( ! starter_lingue_is_foreign() || ! is_array( $terms ) || ! $terms ) {
			return $terms;
		}

		$ours = array_intersect( (array) $taxonomies, starter_lingue_taxonomies() );

		if ( ! $ours || count( $ours ) !== count( (array) $taxonomies ) ) {
			return $terms;
		}

		$out = array();

		foreach ( $terms as $i => $term ) {
			$id = $term instanceof WP_Term ? (int) $term->term_id : ( 'ids' === $args['fields'] ? (int) $term : ( 0 === strpos( (string) $args['fields'], 'id=>' ) ? (int) $i : 0 ) );

			if ( $id && ! empty( $args['hide_empty'] ) ) {
				$found = false;

				foreach ( $ours as $taxonomy ) {
					$found = $found || starter_lingue_term_count( $id, $taxonomy, null, true );
				}

				if ( ! $found ) {
					continue;
				}
			}

			if ( $term instanceof WP_Term ) {
				$term->count = starter_lingue_term_count( $id, $term->taxonomy );
			}

			$out[ $i ] = $term;
		}

		return 0 === strpos( (string) $args['fields'], 'id=>' ) ? $out : array_values( $out );
	},
	20,
	3
);

/* "Tutti (12)": anche il totale è quello dei contenuti tradotti. */
add_filter(
	'wp_count_posts',
	static function ( $counts, $type ) {
		global $wpdb;
		static $cache = array();

		if ( ! starter_lingue_is_foreign() || ! in_array( $type, starter_lingue_content_types(), true ) ) {
			return $counts;
		}

		$key = $type . starter_lingue_current();

		if ( ! isset( $cache[ $key ] ) ) {
			$cache[ $key ] = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB
				$wpdb->prepare( 'SELECT COUNT(*) FROM ' . starter_lingue_table() . " t INNER JOIN {$wpdb->posts} p ON p.ID = t.translation_id AND p.post_status = 'publish' INNER JOIN {$wpdb->posts} o ON o.ID = t.original_id AND o.post_status = 'publish' WHERE t.lang = %s AND o.post_type = %s", starter_lingue_current(), $type ) // phpcs:ignore WordPress.DB
			);
		}

		$counts          = clone $counts;
		$counts->publish = $cache[ $key ];

		return $counts;
	},
	10,
	2
);

/* ------------------------------------------------------------------ Parti fisse degli indirizzi: /prodotto/, /categoria-prodotto/… */

/* Le parti fisse in uso: "prodotto" => etichetta. */
function starter_lingue_bases() {
	$bases = array();

	foreach ( starter_lingue_content_types() as $type ) {
		$object = get_post_type_object( $type );

		if ( $object && is_array( $object->rewrite ) && ! empty( $object->rewrite['slug'] ) ) {
			$bases[ trim( $object->rewrite['slug'], '/' ) ] = $object->labels->name;
		}
	}

	foreach ( starter_lingue_archive_taxonomies() as $taxonomy ) {
		$object = get_taxonomy( $taxonomy );

		if ( is_array( $object->rewrite ) && ! empty( $object->rewrite['slug'] ) ) {
			$bases[ trim( $object->rewrite['slug'], '/' ) ] = $object->labels->name;
		}
	}

	return array_filter(
		$bases,
		static function ( $base ) {
			return preg_match( '#^[a-z0-9_-]+$#', $base );
		},
		ARRAY_FILTER_USE_KEY
	);
}

/* Traduzioni già pronte delle parti più comuni. Per le lingue che mancano resta l'originale, finché non la si scrive in Testi tradotti. */
function starter_lingue_base_ready( $base, $lang ) {
	$ready = array(
		'en' => array( 'prodotto' => 'product', 'categoria-prodotto' => 'product-category', 'tag-prodotto' => 'product-tag', 'marchio' => 'brand', 'immobili' => 'properties', 'categoria' => 'category' ),
		'de' => array( 'prodotto' => 'produkt', 'categoria-prodotto' => 'produkt-kategorie', 'tag-prodotto' => 'produkt-schlagwort', 'marchio' => 'marke', 'immobili' => 'immobilien', 'category' => 'kategorie', 'categoria' => 'kategorie' ),
		'fr' => array( 'prodotto' => 'produit', 'categoria-prodotto' => 'categorie-produit', 'tag-prodotto' => 'etiquette-produit', 'marchio' => 'marque', 'immobili' => 'biens', 'category' => 'categorie', 'categoria' => 'categorie' ),
		'es' => array( 'prodotto' => 'producto', 'categoria-prodotto' => 'categoria-producto', 'tag-prodotto' => 'etiqueta-producto', 'marchio' => 'marca', 'immobili' => 'inmuebles', 'category' => 'categoria' ),
	);

	return isset( $ready[ $lang ][ $base ] ) ? $ready[ $lang ][ $base ] : '';
}

/* /immobili/ e la pagina "Immobili" vanno insieme: se la pagina è tradotta vale il suo indirizzo. */
function starter_lingue_base_default( $base, $lang ) {
	$page = get_page_by_path( $base );
	$row  = $page ? starter_lingue_row( $page->ID, $lang ) : null;

	return $row ? $row->slug : starter_lingue_base_ready( $base, $lang );
}

function starter_lingue_base_slug( $base, $lang = null ) {
	static $cache = array();

	$lang = $lang ? $lang : starter_lingue_current();
	$key  = $lang . ' ' . $base;

	if ( starter_lingue_default() === $lang || '' === $base ) {
		return $base;
	}

	if ( ! isset( $cache[ $key ] ) ) {
		$texts         = starter_lingue_texts( $lang );
		$own           = isset( $texts[ 'base_' . $base ] ) ? sanitize_title( $texts[ 'base_' . $base ][1] ) : '';
		$own           = '' !== $own ? $own : starter_lingue_base_default( $base, $lang );
		$cache[ $key ] = '' !== $own ? $own : $base;
	}

	return $cache[ $key ];
}

/* Cambia la parte fissa in un indirizzo già nella lingua corrente. */
function starter_lingue_swap_base( $url, $object ) {
	$base = $object && is_array( $object->rewrite ) && ! empty( $object->rewrite['slug'] ) ? trim( $object->rewrite['slug'], '/' ) : '';
	$root = starter_lingue_base() . '/' . starter_lingue_current() . '/';

	return '' === $base ? $url : preg_replace( '#' . preg_quote( $root . $base, '#' ) . '/#', $root . starter_lingue_base_slug( $base ) . '/', $url, 1 );
}

/* ------------------------------------------------------------------ Indirizzi dei termini */

/* Slug di un termine in una lingua. */
function starter_lingue_term_slug( $term_id, $slug, $lang = null ) {
	$lang = $lang ? $lang : starter_lingue_current();
	$own  = starter_lingue_default() === $lang ? '' : (string) get_term_meta( $term_id, starter_lingue_term_slug_key( $lang ), true );

	return '' !== $own ? $own : $slug;
}

add_filter(
	'term_link',
	static function ( $url, $term, $taxonomy ) {
		if ( ! starter_lingue_is_foreign() || ! in_array( $taxonomy, starter_lingue_archive_taxonomies(), true ) ) {
			return $url;
		}

		// Nessun contenuto tradotto: in questa lingua la pagina non esiste.
		if ( ! starter_lingue_term_count( $term->term_id, $taxonomy, null, true ) ) {
			return starter_lingue_with(
				starter_lingue_default(),
				static function () use ( $term, $taxonomy ) {
					return get_term_link( (int) $term->term_id, $taxonomy );
				}
			);
		}

		$object = get_taxonomy( $taxonomy );
		$from   = array( $term->slug );
		$to     = array( starter_lingue_term_slug( $term->term_id, $term->slug ) );

		if ( ! empty( $object->rewrite['hierarchical'] ) ) {
			foreach ( get_ancestors( $term->term_id, $taxonomy, 'taxonomy' ) as $id ) {
				$parent = get_term( $id, $taxonomy );
				array_unshift( $from, $parent->slug );
				array_unshift( $to, starter_lingue_term_slug( $id, $parent->slug ) );
			}
		}

		$url = preg_replace( '#/' . preg_quote( implode( '/', $from ), '#' ) . '(/?)$#', '/' . implode( '/', $to ) . '$1', $url );

		return starter_lingue_swap_base( $url, $object );
	},
	5,
	3
);

/* Indirizzo di un termine in una lingua ('' se lì non ha contenuti). */
function starter_lingue_term_url( $term_id, $taxonomy, $lang ) {
	if ( starter_lingue_default() !== $lang && ! starter_lingue_term_count( $term_id, $taxonomy, $lang, true ) ) {
		return '';
	}

	$url = starter_lingue_with(
		$lang,
		static function () use ( $term_id, $taxonomy ) {
			return get_term_link( (int) $term_id, $taxonomy );
		}
	);

	return is_wp_error( $url ) ? '' : (string) $url;
}

/* In entrata: termine che in questa lingua ha l'indirizzo $path. Restituisce il percorso originale, '' se non c'è. */
function starter_lingue_find_term( $path, $lang ) {
	global $wpdb;

	$taxonomies = starter_lingue_archive_taxonomies();

	if ( ! $taxonomies || false === strpos( $path, '/' ) ) {
		return '';
	}

	$in   = "'" . implode( "','", array_map( 'esc_sql', $taxonomies ) ) . "'";
	$slug = sanitize_title( basename( $path ) );
	$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB
		$wpdb->prepare(
			"SELECT DISTINCT t.term_id, tt.taxonomy FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id LEFT JOIN {$wpdb->termmeta} m ON m.term_id = t.term_id AND m.meta_key = %s WHERE tt.taxonomy IN ($in) AND ( t.slug = %s OR m.meta_value = %s )", // phpcs:ignore WordPress.DB
			starter_lingue_term_slug_key( $lang ),
			$slug,
			$slug
		)
	);

	foreach ( $rows as $row ) {
		$url = starter_lingue_term_url( $row->term_id, $row->taxonomy, $lang );

		if ( '' !== $url && trim( rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ), '/' ) === trim( starter_lingue_base() . '/' . $lang . '/' . $path, '/' ) ) {
			$original = starter_lingue_term_url( $row->term_id, $row->taxonomy, starter_lingue_default() );

			return trim( substr( (string) wp_parse_url( $original, PHP_URL_PATH ), strlen( starter_lingue_base() ) ), '/' );
		}
	}

	return '';
}

/* Link interno a una categoria scritto nella lingua principale (es. /category/notizie/) → indirizzo nella lingua $lang ('' se non è una categoria). */
function starter_lingue_term_url_from( $path, $lang ) {
	foreach ( starter_lingue_archive_taxonomies() as $taxonomy ) {
		$object = get_taxonomy( $taxonomy );
		$base   = is_array( $object->rewrite ) ? trim( $object->rewrite['slug'], '/' ) : '';

		if ( '' !== $base && 0 === strpos( $path, $base . '/' ) ) {
			$term = get_term_by( 'slug', basename( $path ), $taxonomy );

			return $term ? starter_lingue_term_url( $term->term_id, $taxonomy, $lang ) : '';
		}
	}

	return '';
}

/* Termine della pagina che si sta guardando, oppure null. */
function starter_lingue_current_term() {
	$term = is_category() || is_tag() || is_tax() ? get_queried_object() : null;

	return $term instanceof WP_Term && in_array( $term->taxonomy, starter_lingue_archive_taxonomies(), true ) ? $term : null;
}

/* Categoria senza contenuti in questa lingua → versione principale. Indirizzo originale con /en/ davanti → indirizzo tradotto. */
add_action(
	'template_redirect',
	static function () {
		$term = starter_lingue_is_foreign() ? starter_lingue_current_term() : null;

		if ( ! $term ) {
			return;
		}

		$url = starter_lingue_term_url( $term->term_id, $term->taxonomy, starter_lingue_current() );

		if ( '' === $url ) {
			wp_safe_redirect( starter_lingue_term_url( $term->term_id, $term->taxonomy, starter_lingue_default() ), 302 );
			exit;
		}

		if ( empty( $GLOBALS['starter_lingue_matched'] ) && ! is_feed() ) {
			wp_safe_redirect( $url, 301 );
			exit;
		}
	},
	2
);

/* ------------------------------------------------------------------ Scrittura */

/* Slug libero e salvato; quello di prima continua a portare alla pagina. */
function starter_lingue_set_term_slug( $term_id, $taxonomy, $lang, $slug ) {
	global $wpdb;

	$key  = starter_lingue_term_slug_key( $lang );
	$old  = (string) get_term_meta( $term_id, $key, true );
	$slug = sanitize_title( $slug );

	if ( '' === $slug || $slug === $old || ! in_array( $taxonomy, starter_lingue_archive_taxonomies(), true ) ) {
		return;
	}

	$base = $slug;
	$n    = 2;

	while ( $wpdb->get_var( $wpdb->prepare( "SELECT m.term_id FROM {$wpdb->termmeta} m INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = m.term_id WHERE m.meta_key = %s AND m.meta_value = %s AND tt.taxonomy = %s AND m.term_id <> %d LIMIT 1", $key, $slug, $taxonomy, $term_id ) ) ) { // phpcs:ignore WordPress.DB
		$slug = $base . '-' . $n++;
	}

	if ( '' !== $old ) {
		add_term_meta( $term_id, '_starter_old_slug_' . $lang, $old );
	}

	delete_term_meta( $term_id, '_starter_old_slug_' . $lang, $slug );
	update_term_meta( $term_id, $key, $slug );
}

/* Alla prima traduzione del nome nasce anche l'indirizzo; poi si cambia solo a mano, dalla schermata del termine. */
add_action(
	'starter_lingue_texts_saved',
	static function ( $lang, $names ) {
		foreach ( $names as $name ) {
			if ( ! preg_match( '/^term_(\d+)_name$/', $name, $m ) ) {
				continue;
			}

			$term  = get_term( (int) $m[1] );
			$texts = starter_lingue_texts( $lang );

			if ( $term instanceof WP_Term && isset( $texts[ $name ] ) && '' === (string) get_term_meta( $term->term_id, starter_lingue_term_slug_key( $lang ), true ) ) {
				starter_lingue_set_term_slug( $term->term_id, $term->taxonomy, $lang, $texts[ $name ][1] );
			}
		}
	},
	10,
	2
);

/* Vecchi indirizzi: una parte fissa cambiata o lo slug di prima portano a quello di oggi. */
function starter_lingue_old_term_url( $slug, $lang ) {
	global $wpdb;

	$row = $wpdb->get_row( $wpdb->prepare( "SELECT tt.term_id, tt.taxonomy FROM {$wpdb->termmeta} m INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = m.term_id WHERE m.meta_value = %s AND m.meta_key IN ( %s, %s ) LIMIT 1", $slug, '_starter_old_slug_' . $lang, starter_lingue_term_slug_key( $lang ) ) ); // phpcs:ignore WordPress.DB

	if ( ! $row ) {
		return '';
	}

	$url = starter_lingue_term_url( $row->term_id, $row->taxonomy, $lang );

	return '' !== $url ? $url : starter_lingue_term_url( $row->term_id, $row->taxonomy, starter_lingue_default() ); // Rimasta senza contenuti in questa lingua.
}

/* ------------------------------------------------------------------ Elenco in Testi tradotti */

add_filter(
	'starter_lingue_text_groups',
	static function ( $groups, $lang ) {
		$ready = array_column( starter_lingue_fixed_list( $lang ), 'default', 'source' );
		$list  = array();

		foreach ( starter_lingue_taxonomies() as $taxonomy ) {
			$label = get_taxonomy( $taxonomy )->labels->singular_name;
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
				)
			);

			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				foreach ( starter_lingue_term_fields( $taxonomy ) as $field => $field_label ) {
					$source = starter_lingue_term_source( $term, $field );

					if ( ! preg_match( '/\p{L}/u', preg_replace( '/%%[^%]*%%/', '', $source ) ) ) {
						continue;
					}

					$list[ 'term_' . $term->term_id . '_' . $field ] = array(
						'label'   => 'name' === $field ? $label : $label . ' «' . $term->name . '»: ' . $field_label,
						'source'  => $source,
						'default' => isset( $ready[ $source ] ) ? $ready[ $source ] : '',
					);
				}
			}
		}

		$groups['categorie'] = array( __( 'Categorie e filtri', 'starter-lingue' ), $list );

		$bases = array();

		foreach ( starter_lingue_bases() as $base => $label ) {
			$default                  = starter_lingue_base_default( $base, $lang );
			$bases[ 'base_' . $base ] = array(
				'label'   => $label,
				'source'  => $base,
				'default' => '' !== $default ? $default : $base,
			);
		}

		$groups['indirizzi'] = array( __( 'Indirizzi (parte fissa)', 'starter-lingue' ), $bases );

		return $groups;
	},
	12,
	2
);

/* ------------------------------------------------------------------ Schermata del termine */

add_action(
	'admin_init',
	static function () {
		foreach ( starter_lingue_taxonomies() as $taxonomy ) {
			add_action( $taxonomy . '_edit_form_fields', 'starter_lingue_term_form', 30, 2 );
			add_action( 'edited_' . $taxonomy, 'starter_lingue_term_save' );
		}
	}
);

function starter_lingue_term_form( $term, $taxonomy ) {
	$viewable = in_array( $taxonomy, starter_lingue_archive_taxonomies(), true );

	wp_enqueue_style( 'starter-lingue', STARTER_LINGUE_URL . 'assets/admin.css', array( 'dashicons' ), (string) filemtime( STARTER_LINGUE_DIR . 'assets/admin.css' ) );
	wp_nonce_field( 'starter_lingue_term', 'starter_lingue_term_nonce' );

	foreach ( starter_lingue_others() as $lang ) {
		echo '<tr class="form-field starter-tr-term"><th scope="row">' . starter_lingue_flag( $lang ) . ' ' . esc_html( starter_lingue_name( $lang ) ) . '</th><td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		foreach ( starter_lingue_term_fields( $taxonomy ) as $field => $label ) {
			$source = starter_lingue_term_source( $term, $field );

			if ( '' === $source && 0 !== strpos( $field, 'seo_' ) ) {
				continue; // Nell'originale è vuoto.
			}

			$value = '' !== $source ? (string) starter_lingue_text( "term_{$term->term_id}_{$field}", $source, $lang ) : (string) ( starter_lingue_texts( $lang )[ "term_{$term->term_id}_{$field}" ][1] ?? '' );
			$id    = "starter-term-{$lang}-{$field}";
			$attrs = sprintf( 'id="%1$s" name="starter_lingue_term[%2$s][%3$s]" lang="%2$s" placeholder="%4$s"', esc_attr( $id ), esc_attr( $lang ), esc_attr( $field ), esc_attr( wp_trim_words( $source, 20 ) ) );

			printf(
				'<p><label for="%1$s">%2$s</label>%3$s</p>',
				esc_attr( $id ),
				esc_html( $label ),
				in_array( $field, array( 'description', 'seo_desc' ), true ) ? '<textarea rows="3" ' . $attrs . '>' . esc_textarea( $value ) . '</textarea>' : '<input type="text" ' . $attrs . ' value="' . esc_attr( $value ) . '">' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			);
		}

		if ( $viewable ) {
			printf(
				'<p><label for="starter-term-%1$s-slug">%2$s</label><input type="text" id="starter-term-%1$s-slug" name="starter_lingue_term[%1$s][slug]" value="%3$s" placeholder="%4$s"></p>',
				esc_attr( $lang ),
				esc_html__( 'Indirizzo della pagina', 'starter-lingue' ),
				esc_attr( get_term_meta( $term->term_id, starter_lingue_term_slug_key( $lang ), true ) ),
				esc_attr__( 'Dal nome, al primo salvataggio', 'starter-lingue' )
			);
		}

		echo '</td></tr>';
	}
}

function starter_lingue_term_save( $term_id ) {
	if ( ! isset( $_POST['starter_lingue_term'], $_POST['starter_lingue_term_nonce'] ) || ! is_array( $_POST['starter_lingue_term'] ) || ! wp_verify_nonce( sanitize_key( $_POST['starter_lingue_term_nonce'] ), 'starter_lingue_term' ) || ! current_user_can( 'edit_term', $term_id ) ) {
		return;
	}

	$term = get_term( $term_id );
	$sent = wp_unslash( $_POST['starter_lingue_term'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- ripulito campo per campo.

	foreach ( starter_lingue_others() as $lang ) {
		if ( ! isset( $sent[ $lang ] ) || ! is_array( $sent[ $lang ] ) ) {
			continue;
		}

		$texts = starter_lingue_texts( $lang );
		$names = array();

		foreach ( array_keys( starter_lingue_term_fields( $term->taxonomy ) ) as $field ) {
			if ( ! isset( $sent[ $lang ][ $field ] ) || ! is_string( $sent[ $lang ][ $field ] ) ) {
				continue;
			}

			$name  = "term_{$term_id}_{$field}";
			$value = starter_lingue_text_norm( 'description' === $field ? wp_kses_post( $sent[ $lang ][ $field ] ) : sanitize_text_field( $sent[ $lang ][ $field ] ) );

			if ( '' === $value ) {
				unset( $texts[ $name ] );
			} else {
				$texts[ $name ] = array( starter_lingue_term_source( $term, $field ), $value );
				$names[]        = $name;
			}
		}

		starter_lingue_texts( $lang, $texts );

		if ( ! empty( $sent[ $lang ]['slug'] ) && is_string( $sent[ $lang ]['slug'] ) ) {
			starter_lingue_set_term_slug( $term_id, $term->taxonomy, $lang, $sent[ $lang ]['slug'] );
		}

		do_action( 'starter_lingue_texts_saved', $lang, $names );
	}

	do_action( 'litespeed_purge_all' );
}

/* Eliminando un termine si eliminano i suoi testi. */
add_action(
	'delete_term',
	static function ( $term_id ) {
		foreach ( starter_lingue_others() as $lang ) {
			$texts = starter_lingue_texts( $lang );
			$left  = array_filter(
				$texts,
				static function ( $name ) use ( $term_id ) {
					return 0 !== strpos( $name, 'term_' . $term_id . '_' );
				},
				ARRAY_FILTER_USE_KEY
			);

			if ( count( $left ) !== count( $texts ) ) {
				starter_lingue_texts( $lang, $left );
			}
		}
	}
);
