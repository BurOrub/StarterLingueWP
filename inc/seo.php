<?php
/**
 * Motori di ricerca: titolo, descrizione e dati social di Yoast presi dalla traduzione, briciole di pane e sitemap con tutte le lingue.
 * Senza Yoast la parte della sitemap vale per quella di WordPress.
 *
 * @package Starter_Lingue
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ------------------------------------------------------------------ Yoast sul sito */

/* Visitando una pagina in un'altra lingua Yoast non deve salvare nulla nei suoi indici: ci finirebbero indirizzi e titoli tradotti al posto degli originali. */
add_filter(
	'Yoast\WP\SEO\should_index_indexables',
	static function ( $should ) {
		return $should && ! starter_lingue_is_foreign();
	}
);

/* Campi di Yoast: colonna del suo indice => campo della traduzione. Se la traduzione non ha il suo, quello italiano non si usa: vale il modello generale. */
function starter_lingue_yoast_fields() {
	return array(
		'title'                  => 'title',
		'description'            => 'metadesc',
		'open_graph_title'       => 'opengraph-title',
		'open_graph_description' => 'opengraph-description',
		'twitter_title'          => 'twitter-title',
		'twitter_description'    => 'twitter-description',
		'breadcrumb_title'       => 'bctitle',
		'primary_focus_keyword'  => 'focuskw',
	);
}

/* La pagina come la vede Yoast, con i dati della traduzione. Si fa una volta sola, prima che calcoli titolo, descrizione e schema. */
add_filter(
	'wpseo_frontend_presentation',
	static function ( $presentation, $context = null ) {
		if ( ! starter_lingue_is_foreign() || empty( $presentation->model ) || ! empty( $presentation->model->starter_lingue_done ) || ! in_array( $presentation->model->object_type, array( 'post', 'term' ), true ) ) {
			return $presentation;
		}

		if ( 'term' === $presentation->model->object_type ) {
			$presentation->model = starter_lingue_yoast_term( $presentation->model );

			return $presentation;
		}

		$id          = (int) $presentation->model->object_id;
		$translation = starter_lingue_post( $id );

		if ( ! $translation ) {
			return $presentation;
		}

		$model = clone $presentation->model;

		foreach ( starter_lingue_yoast_fields() as $column => $key ) {
			$value          = (string) get_post_meta( $translation->ID, '_yoast_wpseo_' . $key, true );
			$model->$column = '' === $value ? null : $value;
		}

		if ( null === $model->breadcrumb_title ) {
			$model->breadcrumb_title = $translation->post_title;
		}

		// Immagini social: quelle della traduzione se ci sono, altrimenti restano le originali.
		foreach ( array( 'open_graph' => 'opengraph', 'twitter' => 'twitter' ) as $column => $key ) {
			$image = (string) get_post_meta( $translation->ID, "_yoast_wpseo_{$key}-image", true );

			if ( '' !== $image ) {
				$model->{"{$column}_image"}        = $image;
				$model->{"{$column}_image_id"}     = (string) get_post_meta( $translation->ID, "_yoast_wpseo_{$key}-image-id", true );
				$model->{"{$column}_image_source"} = 'set-by-user';
				$model->{"{$column}_image_meta"}   = null;
			}
		}

		if ( '1' === get_post_meta( $translation->ID, '_yoast_wpseo_meta-robots-noindex', true ) ) {
			$model->is_robots_noindex = true;
		}

		$model->permalink               = get_permalink( $id );
		$model->canonical               = (string) get_post_meta( $translation->ID, '_yoast_wpseo_canonical', true );
		$model->object_last_modified    = $translation->post_modified_gmt;
		$model->object_published_at     = $translation->post_date_gmt && '0000-00-00 00:00:00' !== $translation->post_date_gmt ? $translation->post_date_gmt : $model->object_published_at;
		$model->starter_lingue_done     = true;
		$presentation->model            = $model;
		$source                         = clone get_post( $id );
		$source->post_modified_gmt      = $translation->post_modified_gmt;
		$presentation->source           = starter_lingue_apply( $source );

		if ( $context ) {
			$context->post = $presentation->source; // Da qui i dati strutturati prendono titolo e data di modifica.
		}

		return $presentation;
	},
	5,
	2
);

/* Pagina di una categoria: nome, titolo e descrizione tradotti. Se titolo e descrizione SEO non ci sono vale il modello generale. */
function starter_lingue_yoast_term( $model ) {
	$term = get_term( (int) $model->object_id );

	if ( ! $term instanceof WP_Term || ! in_array( $term->taxonomy, starter_lingue_archive_taxonomies(), true ) ) {
		return $model;
	}

	$model = clone $model;
	$texts = starter_lingue_texts( starter_lingue_current() );

	foreach ( array( 'title' => 'seo_title', 'description' => 'seo_desc' ) as $column => $field ) {
		$model->$column = isset( $texts[ "term_{$term->term_id}_{$field}" ] ) ? $texts[ "term_{$term->term_id}_{$field}" ][1] : null;
	}

	foreach ( array( 'open_graph_title', 'open_graph_description', 'twitter_title', 'twitter_description' ) as $column ) {
		$model->$column = null;
	}

	$model->breadcrumb_title    = wp_specialchars_decode( $term->name, ENT_QUOTES );
	$model->permalink           = get_term_link( $term );
	$model->canonical           = '';
	$model->starter_lingue_done = true;

	return $model;
}

/* Briciole di Yoast (anche nei dati strutturati): nomi e indirizzi nella lingua corrente; una pagina madre non tradotta esce dal percorso. */
add_filter(
	'wpseo_breadcrumb_links',
	static function ( $links ) {
		if ( ! starter_lingue_is_foreign() ) {
			return $links;
		}

		$out = array();

		foreach ( (array) $links as $link ) {
			$id = isset( $link['id'] ) ? (int) $link['id'] : 0;

			if ( $id && in_array( get_post_type( $id ), starter_lingue_content_types(), true ) ) {
				$translation = starter_lingue_post( $id );

				if ( ! $translation ) {
					continue;
				}

				$own          = (string) get_post_meta( $translation->ID, '_yoast_wpseo_bctitle', true );
				$link['text'] = '' !== $own ? $own : $translation->post_title;
				$link['url']  = get_permalink( $id );
			} elseif ( ! empty( $link['term_id'] ) && in_array( $link['taxonomy'] ?? '', starter_lingue_archive_taxonomies(), true ) ) {
				$term = get_term( (int) $link['term_id'] );
				$url  = starter_lingue_term_url( (int) $link['term_id'], $link['taxonomy'], starter_lingue_current() );

				if ( '' === $url ) {
					continue;
				}

				$link['text'] = wp_specialchars_decode( $term->name, ENT_QUOTES );
				$link['url']  = $url;
			} elseif ( ! empty( $link['url'] ) ) {
				$link['url'] = starter_lingue_localize_url( $link['url'] );
			}

			$out[] = $link;
		}

		return $out;
	}
);

/* ------------------------------------------------------------------ Riquadro di Yoast sulle traduzioni */

add_filter(
	'wpseo_accessible_post_types',
	static function ( $types ) {
		// L'editor salva dall'API di WordPress, ma quando Yoast registra i suoi campi REST_REQUEST non c'è ancora: si guarda l'indirizzo.
		if ( is_admin() || 0 === strpos( starter_lingue_request_path(), '/' . rest_get_url_prefix() . '/' ) || isset( $_GET['rest_route'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$types['starter_tr'] = 'starter_tr';
		}

		return $types;
	}
);

/* Indirizzo di una traduzione (anteprima di Google nel riquadro, "Visualizza pagina"). */
add_filter(
	'post_type_link',
	static function ( $url, $post ) {
		if ( 'starter_tr' !== $post->post_type ) {
			return $url;
		}

		$row  = starter_lingue_row_of( $post->ID );
		$real = $row ? starter_lingue_permalink( (int) $row->original_id, $row->lang ) : '';

		return '' !== $real ? $real : $url;
	},
	10,
	2
);

add_filter( 'wpseo_enable_editor_features_starter_tr', '__return_true' );

/*
 * Yoast analizza il testo nella lingua del sito: per una traduzione deve usare la sua (parole da ignorare, leggibilità). Carica le regole
 * della lingua mentre registra i suoi script (admin_init, priorità 10): solo in quel momento gli si dice che il sito è in quella lingua.
 */
add_action(
	'admin_init',
	static function () {
		global $pagenow;

		$row = defined( 'WPSEO_VERSION' ) && 'post.php' === $pagenow && isset( $_GET['post'] ) ? starter_lingue_row_of( absint( $_GET['post'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification

		if ( ! $row ) {
			return;
		}

		$locale = static function () use ( $row ) {
			return starter_lingue_locale( $row->lang );
		};

		add_filter( 'locale', $locale, 99 );
		add_action(
			'admin_init',
			static function () use ( $locale ) {
				remove_filter( 'locale', $locale, 99 );
			},
			11
		);
		add_action(
			'admin_enqueue_scripts',
			static function () use ( $locale ) {
				wp_add_inline_script( 'yoast-seo-post-edit', 'if(window.wpseoScriptData&&wpseoScriptData.metabox){wpseoScriptData.metabox.contentLocale=' . wp_json_encode( $locale() ) . ';}', 'before' );
			},
			99
		);
	},
	9
);

/* ------------------------------------------------------------------ Sitemap */

/* Indirizzi delle traduzioni online di un contenuto, con la data di modifica; fuori quelle segnate "non mostrare nei motori di ricerca". */
function starter_lingue_sitemap_urls( $post_id ) {
	$urls = array();

	foreach ( starter_lingue_rows( $post_id ) as $lang => $row ) {
		if ( ! in_array( $lang, starter_lingue_others(), true ) || 'publish' !== $row->post_status || '1' === get_post_meta( $row->translation_id, '_yoast_wpseo_meta-robots-noindex', true ) ) {
			continue;
		}

		$urls[] = array(
			'loc' => starter_lingue_permalink( $post_id, $lang ),
			'mod' => get_post_field( 'post_modified_gmt', (int) $row->translation_id, 'raw' ),
		);
	}

	return $urls;
}

/* Yoast: subito dopo ogni pagina, le sue traduzioni. La pagina iniziale e quella del blog si riconoscono dall'indirizzo. */
add_filter(
	'wpseo_sitemap_entry',
	static function ( $url, $type, $object ) {
		if ( is_array( $url ) && 'post' === $type ) {
			$url['starter_lingue'] = (int) $object->ID;
		} elseif ( is_array( $url ) && 'term' === $type ) {
			$url['starter_lingue_term'] = array( (int) $object->term_id, $object->taxonomy );
		}

		return $url;
	},
	10,
	3
);
add_filter(
	'wpseo_sitemap_url',
	static function ( $output, $url ) {
		static $front = null;

		if ( null === $front ) {
			$front = array();

			foreach ( array( 'page_on_front', 'page_for_posts' ) as $option ) {
				$id = (int) get_option( $option );

				if ( $id ) {
					$front[ untrailingslashit( get_permalink( $id ) ) ] = $id;
				}
			}
		}

		$loc = isset( $url['loc'] ) ? untrailingslashit( $url['loc'] ) : '';
		$id  = isset( $url['starter_lingue'] ) ? $url['starter_lingue'] : ( isset( $front[ $loc ] ) ? $front[ $loc ] : 0 );

		foreach ( $id ? starter_lingue_sitemap_urls( $id ) : array() as $entry ) {
			$output .= "\t<url>\n\t\t<loc>" . esc_url( $entry['loc'] ) . "</loc>\n\t\t<lastmod>" . esc_html( str_replace( ' ', 'T', $entry['mod'] ) . '+00:00' ) . "</lastmod>\n\t</url>\n";
		}

		foreach ( isset( $url['starter_lingue_term'] ) ? starter_lingue_others() : array() as $lang ) {
			$loc = starter_lingue_term_url( $url['starter_lingue_term'][0], $url['starter_lingue_term'][1], $lang );

			if ( '' !== $loc ) {
				$output .= "\t<url>\n\t\t<loc>" . esc_url( $loc ) . "</loc>\n" . ( empty( $url['mod'] ) ? '' : "\t\t<lastmod>" . esc_html( gmdate( 'c', strtotime( $url['mod'] . ' UTC' ) ) ) . "</lastmod>\n" ) . "\t</url>\n";
			}
		}

		return $output;
	},
	10,
	2
);

/* Sitemap di WordPress (quando Yoast è spento): un file per lingua. */
add_action(
	'wp_sitemaps_init',
	static function ( $sitemaps ) {
		/* Elenco delle traduzioni online: /wp-sitemap-lingue-en-1.xml. */
		class Starter_Lingue_Sitemap extends WP_Sitemaps_Provider {
			public function __construct() {
				$this->name        = 'lingue';
				$this->object_type = 'lingue';
			}

			public function get_object_subtypes() {
				$types = array();

				foreach ( starter_lingue_others() as $lang ) {
					$types[ $lang ] = (object) array( 'name' => $lang );
				}

				return $types;
			}

			private function urls( $lang ) {
				global $wpdb;

				$list = array_map(
					static function ( $id ) {
						return array( (int) $id, '' );
					},
					$wpdb->get_col( // phpcs:ignore WordPress.DB
						$wpdb->prepare( 'SELECT t.original_id FROM ' . starter_lingue_table() . " t INNER JOIN {$wpdb->posts} p ON p.ID = t.translation_id AND p.post_status = 'publish' INNER JOIN {$wpdb->posts} o ON o.ID = t.original_id AND o.post_status = 'publish' AND o.post_password = '' WHERE t.lang = %s ORDER BY t.original_id", $lang ) // phpcs:ignore WordPress.DB
					)
				);

				foreach ( starter_lingue_archive_taxonomies() as $taxonomy ) {
					foreach ( array_keys( array_filter( starter_lingue_term_counts( $taxonomy, $lang, true ) ) ) as $id ) {
						$list[] = array( $id, $taxonomy );
					}
				}

				return $list;
			}

			public function get_url_list( $page_num, $object_subtype = '' ) {
				$size = wp_sitemaps_get_max_urls( $this->object_type );
				$list = array();

				foreach ( array_slice( $this->urls( $object_subtype ), ( $page_num - 1 ) * $size, $size ) as $item ) {
					$list[] = array( 'loc' => '' === $item[1] ? starter_lingue_permalink( $item[0], $object_subtype ) : starter_lingue_term_url( $item[0], $item[1], $object_subtype ) );
				}

				return $list;
			}

			public function get_max_num_pages( $object_subtype = '' ) {
				return (int) ceil( count( $this->urls( $object_subtype ) ) / wp_sitemaps_get_max_urls( $this->object_type ) );
			}
		}

		$sitemaps->registry->add_provider( 'lingue', new Starter_Lingue_Sitemap() );
	}
);

/* ------------------------------------------------------------------ Modelli di Yoast (Yoast SEO → Impostazioni) */

/* Testi dei modelli che contengono parole, es. "Pagina non trovata %%sep%% %%sitename%%"; quelli di sole variabili vanno bene in ogni lingua. */
function starter_lingue_yoast_templates( $options ) {
	$texts = array();

	foreach ( (array) $options as $key => $value ) {
		if ( is_string( $value ) && preg_match( '/^(title-|metadesc-|social-title-|social-description-|bctitle-|breadcrumbs-(home|prefix|archiveprefix|searchprefix|404crumb)$)/', $key ) && preg_match( '/\p{L}/u', preg_replace( '/%%[^%]*%%/', '', $value ) ) ) {
			$texts[ $key ] = $value;
		}
	}

	return $texts;
}

add_filter(
	'option_wpseo_titles',
	static function ( $options ) {
		if ( ! starter_lingue_is_foreign() || ! is_array( $options ) ) {
			return $options;
		}

		foreach ( starter_lingue_yoast_templates( $options ) as $key => $value ) {
			$options[ $key ] = starter_lingue_text_or( 'yoast_' . md5( starter_lingue_text_norm( $value ) ), $value );
		}

		return $options;
	}
);

add_filter(
	'starter_lingue_text_groups',
	static function ( $groups ) {
		if ( ! defined( 'WPSEO_VERSION' ) ) {
			return $groups;
		}

		$labels = array(
			'title-404-wpseo'          => __( 'Titolo della pagina 404', 'starter-lingue' ),
			'title-search-wpseo'       => __( 'Titolo della ricerca', 'starter-lingue' ),
			'breadcrumbs-home'         => __( 'Briciole: home', 'starter-lingue' ),
			'breadcrumbs-prefix'       => __( 'Briciole: prefisso', 'starter-lingue' ),
			'breadcrumbs-archiveprefix' => __( 'Briciole: archivi', 'starter-lingue' ),
			'breadcrumbs-searchprefix' => __( 'Briciole: ricerca', 'starter-lingue' ),
			'breadcrumbs-404crumb'     => __( 'Briciole: pagina 404', 'starter-lingue' ),
		);
		$list   = array();

		foreach ( starter_lingue_yoast_templates( get_option( 'wpseo_titles' ) ) as $key => $value ) {
			// Solo i tipi di contenuto che esistono ancora: Yoast conserva anche i modelli di quelli spenti.
			if ( preg_match( '/^(?:title|metadesc|social-title|social-description|bctitle)-(?:ptarchive-|tax-)?(.+)$/', $key, $m ) && ! isset( $labels[ $key ] ) && ! preg_match( '/-wpseo$/', $key ) && ! post_type_exists( $m[1] ) && ! taxonomy_exists( $m[1] ) ) {
				continue;
			}

			$source = starter_lingue_text_norm( $value );
			$name   = 'yoast_' . md5( $source ); // Molti modelli sono uguali: si traducono una volta sola.

			$list[ $name ] = isset( $list[ $name ] ) ? $list[ $name ] : array(
				'label'   => isset( $labels[ $key ] ) ? $labels[ $key ] : __( 'Titolo degli elenchi', 'starter-lingue' ),
				'source'  => $source,
				'default' => '',
			);
		}

		$groups['yoast'] = array( __( 'Yoast SEO (modelli)', 'starter-lingue' ), $list );

		return $groups;
	},
	15
);
